<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$me = current_user();
$myId = (int)$me['id'];

$allowedTabs = ['aid', 'reports', 'users'];
$activeTab = (string)($_GET['tab'] ?? $_POST['tab'] ?? 'aid');
if (!in_array($activeTab, $allowedTabs, true)) $activeTab = 'aid';

$allowedAidStatuses = ['pending', 'dispatched', 'resolved', 'cancelled'];
$allowedRoles = ['user', 'admin'];

// Filter params — Tab 1: Relief Requests
$aidQ      = trim((string)($_GET['aid_q'] ?? ''));
$aidStatus = trim((string)($_GET['aid_status'] ?? ''));
$aidType   = trim((string)($_GET['aid_type'] ?? ''));
$aidSort   = trim((string)($_GET['aid_sort'] ?? 'priority'));
if ($aidStatus !== '' && !in_array($aidStatus, $allowedAidStatuses, true)) $aidStatus = '';
if ($aidType !== '' && !in_array($aidType, AID_TYPES, true)) $aidType = '';
if (!in_array($aidSort, ['priority', 'newest', 'people'], true)) $aidSort = 'priority';

// Filter params — Tab 2: Flood Reports
$repQ        = trim((string)($_GET['rep_q'] ?? ''));
$repSev      = trim((string)($_GET['rep_severity'] ?? ''));
$repVerified = trim((string)($_GET['rep_verified'] ?? ''));
$repSort     = trim((string)($_GET['rep_sort'] ?? 'severity'));
if ($repSev !== '' && !in_array($repSev, SEVERITY_LEVELS, true)) $repSev = '';
if ($repVerified !== '' && !in_array($repVerified, ['1', '0'], true)) $repVerified = '';
if (!in_array($repSort, ['severity', 'newest', 'depth'], true)) $repSort = 'severity';

// Filter params — Tab 3: Users
$userQ    = trim((string)($_GET['user_q'] ?? ''));
$userRole = trim((string)($_GET['user_role'] ?? ''));
$userSort = trim((string)($_GET['user_sort'] ?? 'newest'));
if ($userRole !== '' && !in_array($userRole, $allowedRoles, true)) $userRole = '';
if (!in_array($userSort, ['newest', 'name', 'role'], true)) $userSort = 'newest';

$userCreateErrors = [];
$userCreateOld = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'district'  => 'Kuantan',
    'role'      => 'user',
];
$showCreateUserForm = false;

$userEditErrors = [];
$userEditOld = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid security token.');
        header('Location: admin.php?tab=' . $activeTab);
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    $reqId  = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    $repId  = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
    $uid    = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    try {
        $pdo = get_db();

        if ($action === 'set_aid_status' && $reqId) {
            $newStatus = (string)($_POST['new_status'] ?? '');
            if (in_array($newStatus, $allowedAidStatuses, true)) {
                $upd = $pdo->prepare('UPDATE assistance_requests SET status = ? WHERE id = ?');
                $upd->execute([$newStatus, $reqId]);
                set_flash('success', 'Relief request #' . $reqId . ' marked ' . ucfirst($newStatus) . '.');
            } else {
                set_flash('danger', 'Invalid relief dispatch status.');
            }
            header('Location: admin.php?tab=aid');
            exit;
        }

        if ($action === 'delete_aid' && $reqId) {
            $del = $pdo->prepare('DELETE FROM assistance_requests WHERE id = ?');
            $del->execute([$reqId]);
            set_flash($del->rowCount() > 0 ? 'success' : 'warning', $del->rowCount() > 0 ? 'Relief request #' . $reqId . ' deleted.' : 'Relief request not found.');
            header('Location: admin.php?tab=aid');
            exit;
        }

        if ($action === 'toggle_verify' && $repId) {
            $upd = $pdo->prepare('UPDATE flood_reports SET verified = IF(verified = 1, 0, 1) WHERE id = ?');
            $upd->execute([$repId]);
            set_flash($upd->rowCount() > 0 ? 'success' : 'warning', $upd->rowCount() > 0 ? 'Updated verification status for report #' . $repId . '.' : 'Flood report not found.');
            header('Location: admin.php?tab=reports');
            exit;
        }

        if ($action === 'create_user') {
            $activeTab = 'users';
            $showCreateUserForm = true;
            $userCreateOld['full_name'] = trim((string)($_POST['full_name'] ?? ''));
            $userCreateOld['email']     = trim((string)($_POST['email'] ?? ''));
            $userCreateOld['phone']     = trim((string)($_POST['phone'] ?? ''));
            $userCreateOld['district']  = trim((string)($_POST['district'] ?? 'Kuantan'));
            $userCreateOld['role']      = trim((string)($_POST['role'] ?? 'user'));
            $newPass = (string)($_POST['password'] ?? '');

            if (mb_strlen($userCreateOld['full_name']) < 2 || mb_strlen($userCreateOld['full_name']) > 100) {
                $userCreateErrors['full_name'] = 'Name must be 2 to 100 characters.';
            }
            if ($userCreateOld['email'] === '' || mb_strlen($userCreateOld['email']) > 150 || !filter_var($userCreateOld['email'], FILTER_VALIDATE_EMAIL)) {
                $userCreateErrors['email'] = 'Enter a valid email address (max 150 chars).';
            }
            if ($userCreateOld['phone'] !== '' && !is_valid_phone($userCreateOld['phone'])) {
                $userCreateErrors['phone'] = 'Invalid phone format (7–15 digits, e.g. 013-8845120).';
            }
            if ($userCreateOld['district'] === '' || mb_strlen($userCreateOld['district']) > 80) {
                $userCreateErrors['district'] = 'Enter a valid district or town.';
            }
            if (!in_array($userCreateOld['role'], $allowedRoles, true)) {
                $userCreateErrors['role'] = 'Select a valid user role.';
            }
            if (strlen($newPass) < 6) {
                $userCreateErrors['password'] = 'Password must be at least 6 characters.';
            }

            if (empty($userCreateErrors)) {
                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $dup->execute([$userCreateOld['email']]);
                if ($dup->fetch()) {
                    $userCreateErrors['email'] = 'An account with this email already exists.';
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO users (full_name, email, password_hash, role, phone, district) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $userCreateOld['full_name'],
                        $userCreateOld['email'],
                        password_hash($newPass, PASSWORD_DEFAULT),
                        $userCreateOld['role'],
                        $userCreateOld['phone'] !== '' ? $userCreateOld['phone'] : null,
                        $userCreateOld['district'],
                    ]);
                    set_flash('success', 'Created user account for ' . $userCreateOld['full_name'] . ' (' . $userCreateOld['role'] . ').');
                    header('Location: admin.php?tab=users');
                    exit;
                }
            }
        }

        if ($action === 'update_user' && $uid) {
            $activeTab = 'users';
            $userEditOld = [
                'id'        => $uid,
                'full_name' => trim((string)($_POST['full_name'] ?? '')),
                'email'     => trim((string)($_POST['email'] ?? '')),
                'phone'     => trim((string)($_POST['phone'] ?? '')),
                'district'  => trim((string)($_POST['district'] ?? '')),
                'role'      => trim((string)($_POST['role'] ?? 'user')),
            ];

            if (mb_strlen($userEditOld['full_name']) < 2 || mb_strlen($userEditOld['full_name']) > 100) {
                $userEditErrors['full_name'] = 'Name must be 2 to 100 characters.';
            }
            if ($userEditOld['email'] === '' || mb_strlen($userEditOld['email']) > 150 || !filter_var($userEditOld['email'], FILTER_VALIDATE_EMAIL)) {
                $userEditErrors['email'] = 'Enter a valid email address (max 150 chars).';
            }
            if ($userEditOld['phone'] !== '' && !is_valid_phone($userEditOld['phone'])) {
                $userEditErrors['phone'] = 'Invalid phone format (7–15 digits).';
            }
            if ($userEditOld['district'] === '' || mb_strlen($userEditOld['district']) > 80) {
                $userEditErrors['district'] = 'Enter a valid district.';
            }
            if (!in_array($userEditOld['role'], $allowedRoles, true)) {
                $userEditErrors['role'] = 'Select a valid role.';
            }

            if (empty($userEditErrors) && $uid === $myId && $userEditOld['role'] !== 'admin') {
                $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    $userEditErrors['role'] = 'Cannot demote the only administrator account.';
                }
            }

            if (empty($userEditErrors)) {
                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $dup->execute([$userEditOld['email'], $uid]);
                if ($dup->fetch()) {
                    $userEditErrors['email'] = 'Another account already uses this email.';
                } else {
                    $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, district = ?, role = ? WHERE id = ?');
                    $upd->execute([
                        $userEditOld['full_name'],
                        $userEditOld['email'],
                        $userEditOld['phone'] !== '' ? $userEditOld['phone'] : null,
                        $userEditOld['district'],
                        $userEditOld['role'],
                        $uid,
                    ]);
                    if ($uid === $myId) {
                        login_user([
                            'id'        => $myId,
                            'full_name' => $userEditOld['full_name'],
                            'email'     => $userEditOld['email'],
                            'role'      => $userEditOld['role'],
                            'district'  => $userEditOld['district'],
                        ]);
                    }
                    set_flash('success', 'Updated user account #' . $uid . ' (' . $userEditOld['full_name'] . ').');
                    $dest = ($uid === $myId && $userEditOld['role'] !== 'admin') ? 'index.php' : 'admin.php?tab=users';
                    header('Location: ' . $dest);
                    exit;
                }
            }
        }

        if ($action === 'delete_user' && $uid) {
            if ($uid === $myId) {
                set_flash('danger', 'You cannot delete your own currently signed-in account from here.');
            } else {
                $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
                $del->execute([$uid]);
                set_flash($del->rowCount() > 0 ? 'success' : 'warning', $del->rowCount() > 0 ? 'User account #' . $uid . ' deleted.' : 'User not found.');
            }
            header('Location: admin.php?tab=users');
            exit;
        }
    } catch (Throwable $e) {
        set_flash('danger', 'A database error occurred while processing that action. Please try again.');
        header('Location: admin.php?tab=' . $activeTab);
        exit;
    }
}

$aidRequests = [];
$reports = [];
$usersList = [];
$counts = ['aid' => 0, 'reports' => 0, 'users' => 0, 'critical' => 0, 'pending_aid' => 0, 'risk_tier' => 'WATCH'];
$loadError = '';

try {
    $pdo = get_db();

    $counts['aid']     = (int)$pdo->query('SELECT COUNT(*) FROM assistance_requests')->fetchColumn();
    $counts['reports'] = (int)$pdo->query('SELECT COUNT(*) FROM flood_reports')->fetchColumn();
    $counts['users']   = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    $kpiRow = $pdo->query("
        SELECT
            SUM(CASE WHEN severity = 'Critical' THEN 1 ELSE 0 END) AS critical_reports,
            COALESCE(MAX(water_depth_cm), 0) AS max_depth_cm
        FROM flood_reports
    ")->fetch();
    $counts['critical']    = (int)($kpiRow['critical_reports'] ?? 0);
    $maxDepth              = (int)($kpiRow['max_depth_cm'] ?? 0);
    $counts['pending_aid'] = (int)$pdo->query("SELECT COUNT(*) FROM assistance_requests WHERE status = 'pending'")->fetchColumn();
    $counts['risk_tier']   = ($maxDepth >= 70 || $counts['critical'] >= 2) ? 'HIGH ALERT' : ($maxDepth >= 30 ? 'WARNING' : 'WATCH');

    // Tab 1: Relief Requests (Search + Filter + Sort)
    $aidWhere = [];
    $aidParams = [];
    if ($aidQ !== '') {
        $aidWhere[] = '(r.title LIKE ? OR r.district LIKE ? OR u.full_name LIKE ? OR a.contact_phone LIKE ? OR a.notes LIKE ?)';
        $like = '%' . $aidQ . '%';
        array_push($aidParams, $like, $like, $like, $like, $like);
    }
    if ($aidStatus !== '') {
        $aidWhere[] = 'a.status = ?';
        $aidParams[] = $aidStatus;
    }
    if ($aidType !== '') {
        $aidWhere[] = 'a.aid_type = ?';
        $aidParams[] = $aidType;
    }
    $aidOrder = match ($aidSort) {
        'newest' => 'a.created_at DESC',
        'people' => 'a.people_count DESC, a.created_at DESC',
        default  => "FIELD(a.status, 'pending', 'dispatched', 'resolved', 'cancelled'), a.created_at DESC",
    };
    $aidSql = 'SELECT a.*, r.title AS report_title, r.district, u.full_name AS requester_name
               FROM assistance_requests a
               JOIN flood_reports r ON r.id = a.report_id
               JOIN users u ON u.id = a.requester_id';
    if ($aidWhere) $aidSql .= ' WHERE ' . implode(' AND ', $aidWhere);
    $aidSql .= ' ORDER BY ' . $aidOrder;
    $aidStmt = $pdo->prepare($aidSql);
    $aidStmt->execute($aidParams);
    $aidRequests = $aidStmt->fetchAll();

    // Tab 2: Flood Reports (Search + Filter + Sort)
    $repWhere = [];
    $repParams = [];
    if ($repQ !== '') {
        $repWhere[] = '(r.title LIKE ? OR r.district LIKE ? OR r.state LIKE ? OR u.full_name LIKE ?)';
        $like = '%' . $repQ . '%';
        array_push($repParams, $like, $like, $like, $like);
    }
    if ($repSev !== '') {
        $repWhere[] = 'r.severity = ?';
        $repParams[] = $repSev;
    }
    if ($repVerified !== '') {
        $repWhere[] = 'r.verified = ?';
        $repParams[] = (int)$repVerified;
    }
    $repOrder = match ($repSort) {
        'newest' => 'r.created_at DESC',
        'depth'  => 'r.water_depth_cm DESC, r.created_at DESC',
        default  => "FIELD(r.severity, 'Critical', 'Warning', 'Watch', 'Cleared'), r.created_at DESC",
    };
    $repSql = 'SELECT r.*, u.full_name AS reporter_name
               FROM flood_reports r
               JOIN users u ON u.id = r.user_id';
    if ($repWhere) $repSql .= ' WHERE ' . implode(' AND ', $repWhere);
    $repSql .= ' ORDER BY ' . $repOrder;
    $repStmt = $pdo->prepare($repSql);
    $repStmt->execute($repParams);
    $reports = $repStmt->fetchAll();

    // Tab 3: Users (Search + Filter + Sort)
    $uWhere = [];
    $uParams = [];
    if ($userQ !== '') {
        $uWhere[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.district LIKE ? OR u.phone LIKE ?)';
        $like = '%' . $userQ . '%';
        array_push($uParams, $like, $like, $like, $like);
    }
    if ($userRole !== '') {
        $uWhere[] = 'u.role = ?';
        $uParams[] = $userRole;
    }
    $uOrder = match ($userSort) {
        'name' => 'u.full_name ASC',
        'role' => "FIELD(u.role, 'admin', 'user'), u.full_name ASC",
        default => 'u.created_at DESC',
    };
    $uSql = 'SELECT u.id, u.full_name, u.email, u.role, u.phone, u.district, u.created_at,
                    (SELECT COUNT(*) FROM flood_reports fr WHERE fr.user_id = u.id) AS report_count,
                    (SELECT COUNT(*) FROM assistance_requests ar WHERE ar.requester_id = u.id) AS aid_count
             FROM users u';
    if ($uWhere) $uSql .= ' WHERE ' . implode(' AND ', $uWhere);
    $uSql .= ' ORDER BY ' . $uOrder;
    $uStmt = $pdo->prepare($uSql);
    $uStmt->execute($uParams);
    $usersList = $uStmt->fetchAll();
} catch (Throwable $e) {
    $loadError = 'Unable to load dashboard records right now. Please refresh or check database status.';
}

$remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLocalHost = in_array($remoteIp, ['127.0.0.1', '::1', 'localhost'], true);
$servletUrl = app_config('servlet_url', 'http://127.0.0.1:8080/banjirwatch-servlet/flood');
$servletIsLocal = str_contains($servletUrl, '127.0.0.1') || str_contains($servletUrl, 'localhost');
$showServletLink = ($servletUrl !== '') && ($isLocalHost || !$servletIsLocal);

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">NGO Coordinator Dashboard</h1>
            <p class="text-muted small mb-0">Dispatch relief aid, verify ground flood reports, manage users, and monitor live flood risk scoring.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($showServletLink): ?>
                <a href="<?= e($servletUrl) ?>" target="_blank" rel="noopener" class="servlet-badge text-decoration-none" id="servletStatusBadge" data-local="1" title="Open Java Servlet">
                    <span class="dot-idle"></span> Checking Java Servlet...
                </a>
            <?php else: ?>
                <span class="servlet-badge" id="servletStatusBadge" data-local="0">
                    <span class="dot-live"></span> Risk Engine: Checking...
                </span>
            <?php endif; ?>
            <a href="report_form.php" class="btn btn-civic btn-sm px-3"><i class="bi bi-plus-lg me-1"></i>New Report</a>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($loadError) ?>
        </div>
    <?php endif; ?>

    <!-- Live KPI Summary Row -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Total Reports</div>
                <div class="kpi-num"><?= $counts['reports'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Critical Alerts</div>
                <div class="kpi-num text-danger" id="kpiCritical"><?= $counts['critical'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Pending Aid</div>
                <div class="kpi-num text-warning-emphasis" id="kpiPendingAid"><?= $counts['pending_aid'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Overall Risk Tier</div>
                <div class="kpi-num text-civic" id="kpiRiskTier"><?= e($counts['risk_tier']) ?></div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills activity-tabs mb-4" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'aid' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#admin-aid" type="button">
                Relief Requests <span class="tab-count ms-1"><?= $counts['aid'] ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'reports' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#admin-reports" type="button">
                All Flood Reports <span class="tab-count ms-1"><?= $counts['reports'] ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'users' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#admin-users" type="button">
                Users <span class="tab-count ms-1"><?= $counts['users'] ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Relief Requests -->
        <div class="tab-pane fade <?= $activeTab === 'aid' ? 'show active' : '' ?>" id="admin-aid">
            <form method="GET" action="admin.php" class="ops-filter-strip p-3 mb-3">
                <input type="hidden" name="tab" value="aid">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 shadow-none" name="aid_q"
                                   value="<?= e($aidQ) ?>" placeholder="Search requester, report, phone, notes...">
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="aid_status" aria-label="Filter by request status">
                            <option value="">All Statuses</option>
                            <?php foreach ($allowedAidStatuses as $st): ?>
                                <option value="<?= e($st) ?>" <?= $aidStatus === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="aid_type" aria-label="Filter by aid type">
                            <option value="">All Aid Types</option>
                            <?php foreach (AID_TYPES as $at): ?>
                                <option value="<?= e($at) ?>" <?= $aidType === $at ? 'selected' : '' ?>><?= e($at) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="aid_sort" aria-label="Sort relief requests">
                            <option value="priority" <?= $aidSort === 'priority' ? 'selected' : '' ?>>Priority</option>
                            <option value="newest" <?= $aidSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            <option value="people" <?= $aidSort === 'people' ? 'selected' : '' ?>>Most People</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-civic btn-sm flex-grow-1">Filter</button>
                        <?php if ($aidQ !== '' || $aidStatus !== '' || $aidType !== '' || $aidSort !== 'priority'): ?>
                            <a href="admin.php?tab=aid" class="btn btn-light border btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <div class="surface-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Area / Report</th>
                                <th>Requester</th>
                                <th>Aid Needed</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aidRequests)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted small">No relief requests match your filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($aidRequests as $a): ?>
                                <tr>
                                    <td>
                                        <a href="report_detail.php?id=<?= (int)$a['report_id'] ?>" class="fw-semibold text-dark text-decoration-none">
                                            <?= e($a['report_title']) ?>
                                        </a>
                                        <div class="small text-muted"><?= e($a['district']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold"><?= e($a['requester_name']) ?> · <?= e($a['contact_phone']) ?></div>
                                        <?php if (!empty($a['notes'])): ?>
                                            <div class="text-muted" style="font-size:12px;">"<?= e($a['notes']) ?>"</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><strong><?= e($a['aid_type']) ?></strong><br><?= (int)$a['people_count'] ?> people</td>
                                    <td><span class="<?= aid_status_class($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
                                    <td class="text-end text-nowrap">
                                        <?php if ($a['status'] === 'pending'): ?>
                                            <form method="POST" action="admin.php?tab=aid" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="set_aid_status">
                                                <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                                <input type="hidden" name="new_status" value="dispatched">
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Dispatch</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($a['status'], ['pending', 'dispatched'], true)): ?>
                                            <form method="POST" action="admin.php?tab=aid" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="set_aid_status">
                                                <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                                <input type="hidden" name="new_status" value="resolved">
                                                <button type="submit" class="btn btn-sm btn-civic">Resolved</button>
                                            </form>
                                        <?php endif; ?>
                                        <a href="aid_edit.php?id=<?= (int)$a['id'] ?>&amp;return_to=admin" class="btn btn-sm btn-outline-secondary">Edit</a>
                                        <form method="POST" action="admin.php?tab=aid" class="d-inline" data-confirm-delete="Delete relief request #<?= (int)$a['id'] ?>?">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_aid">
                                            <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 2: All Flood Reports -->
        <div class="tab-pane fade <?= $activeTab === 'reports' ? 'show active' : '' ?>" id="admin-reports">
            <form method="GET" action="admin.php" class="ops-filter-strip p-3 mb-3">
                <input type="hidden" name="tab" value="reports">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 shadow-none" name="rep_q"
                                   value="<?= e($repQ) ?>" placeholder="Search headline, district, state, reporter...">
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="rep_severity" aria-label="Filter by severity">
                            <option value="">All Severities</option>
                            <?php foreach (SEVERITY_LEVELS as $lvl): ?>
                                <option value="<?= e($lvl) ?>" <?= $repSev === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="rep_verified" aria-label="Filter by verification">
                            <option value="">All Verification</option>
                            <option value="1" <?= $repVerified === '1' ? 'selected' : '' ?>>Verified</option>
                            <option value="0" <?= $repVerified === '0' ? 'selected' : '' ?>>Pending</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="rep_sort" aria-label="Sort flood reports">
                            <option value="severity" <?= $repSort === 'severity' ? 'selected' : '' ?>>Most Severe</option>
                            <option value="newest" <?= $repSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            <option value="depth" <?= $repSort === 'depth' ? 'selected' : '' ?>>Deepest Water</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-civic btn-sm flex-grow-1">Filter</button>
                        <?php if ($repQ !== '' || $repSev !== '' || $repVerified !== '' || $repSort !== 'severity'): ?>
                            <a href="admin.php?tab=reports" class="btn btn-light border btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <div class="surface-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Flood Report</th>
                                <th>District</th>
                                <th>Depth</th>
                                <th>Severity</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reports)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted small">No flood reports match your filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reports as $r): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?= e($r['image_url']) ?>" alt="" class="table-thumb"
                                                 onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=300&q=80'">
                                            <div>
                                                <a href="report_detail.php?id=<?= (int)$r['id'] ?>" class="fw-semibold text-dark text-decoration-none">
                                                    <?= e($r['title']) ?>
                                                </a>
                                                <div class="small text-muted">by <?= e($r['reporter_name']) ?> · <?= e($r['road_status']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="small"><?= e($r['district']) ?>, <?= e($r['state']) ?></td>
                                    <td class="small fw-semibold"><?= (int)$r['water_depth_cm'] ?> cm</td>
                                    <td><span class="<?= severity_badge_class($r['severity']) ?>"><?= e($r['severity']) ?></span></td>
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="admin.php?tab=reports" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="toggle_verify">
                                            <input type="hidden" name="report_id" value="<?= (int)$r['id'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $r['verified'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>">
                                                <?= $r['verified'] ? 'Verified' : 'Verify' ?>
                                            </button>
                                        </form>
                                        <a href="report_form.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                        <form method="POST" action="report_delete.php" class="d-inline" data-confirm-delete="Delete report '<?= e($r['title']) ?>'?">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                            <input type="hidden" name="return_to" value="admin">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 3: User Management CRUD -->
        <div class="tab-pane fade <?= $activeTab === 'users' ? 'show active' : '' ?>" id="admin-users">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <form method="GET" action="admin.php" class="ops-filter-strip p-3 flex-grow-1">
                    <input type="hidden" name="tab" value="users">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control border-start-0 shadow-none" name="user_q"
                                       value="<?= e($userQ) ?>" placeholder="Search name, email, district, phone...">
                            </div>
                        </div>
                        <div class="col-6 col-md-2">
                            <select class="form-select form-select-sm" name="user_role" aria-label="Filter by role">
                                <option value="">All Roles</option>
                                <option value="admin" <?= $userRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                                <option value="user" <?= $userRole === 'user' ? 'selected' : '' ?>>User</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <select class="form-select form-select-sm" name="user_sort" aria-label="Sort users">
                                <option value="newest" <?= $userSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                                <option value="name" <?= $userSort === 'name' ? 'selected' : '' ?>>Name A–Z</option>
                                <option value="role" <?= $userSort === 'role' ? 'selected' : '' ?>>Role</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3 d-flex gap-1">
                            <button type="submit" class="btn btn-civic btn-sm flex-grow-1">Filter</button>
                            <?php if ($userQ !== '' || $userRole !== '' || $userSort !== 'newest'): ?>
                                <a href="admin.php?tab=users" class="btn btn-light border btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-civic-outline btn-sm" data-bs-toggle="collapse" data-bs-target="#createUserCollapse">
                                <i class="bi bi-person-plus me-1"></i>Add User
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Collapsible Create User Form -->
            <div class="collapse <?= $showCreateUserForm ? 'show' : '' ?> mb-3" id="createUserCollapse">
                <div class="surface-card p-4">
                    <h2 class="h6 fw-bold mb-3"><i class="bi bi-person-plus text-civic me-1"></i>Add New User Account</h2>
                    <form method="POST" action="admin.php?tab=users" class="needs-validation" data-validate="admin-user" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="create_user">
                        <input type="hidden" name="tab" value="users">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="cu_full_name" class="form-label small fw-semibold">Full Name</label>
                                <input type="text" class="form-control form-control-sm <?= isset($userCreateErrors['full_name']) ? 'is-invalid' : '' ?>"
                                       id="cu_full_name" name="full_name" value="<?= e($userCreateOld['full_name']) ?>" minlength="2" maxlength="100" required>
                                <div class="invalid-feedback"><?= e($userCreateErrors['full_name'] ?? 'Enter 2–100 chars.') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label for="cu_email" class="form-label small fw-semibold">Email Address</label>
                                <input type="email" class="form-control form-control-sm <?= isset($userCreateErrors['email']) ? 'is-invalid' : '' ?>"
                                       id="cu_email" name="email" value="<?= e($userCreateOld['email']) ?>" maxlength="150" required>
                                <div class="invalid-feedback"><?= e($userCreateErrors['email'] ?? 'Enter a valid email.') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label for="cu_password" class="form-label small fw-semibold">Password</label>
                                <input type="password" class="form-control form-control-sm <?= isset($userCreateErrors['password']) ? 'is-invalid' : '' ?>"
                                       id="cu_password" name="password" minlength="6" placeholder="Min 6 characters" required>
                                <div class="invalid-feedback"><?= e($userCreateErrors['password'] ?? 'Min 6 characters.') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label for="cu_phone" class="form-label small fw-semibold">Phone <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="text" class="form-control form-control-sm <?= isset($userCreateErrors['phone']) ? 'is-invalid' : '' ?>"
                                       id="cu_phone" name="phone" value="<?= e($userCreateOld['phone']) ?>" maxlength="20" placeholder="013-8845120">
                                <div class="invalid-feedback"><?= e($userCreateErrors['phone'] ?? 'Invalid phone format.') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label for="cu_district" class="form-label small fw-semibold">District</label>
                                <input type="text" class="form-control form-control-sm <?= isset($userCreateErrors['district']) ? 'is-invalid' : '' ?>"
                                       id="cu_district" name="district" value="<?= e($userCreateOld['district']) ?>" maxlength="80" required>
                                <div class="invalid-feedback"><?= e($userCreateErrors['district'] ?? 'Enter district.') ?></div>
                            </div>
                            <div class="col-md-4">
                                <label for="cu_role" class="form-label small fw-semibold">Role</label>
                                <select class="form-select form-select-sm <?= isset($userCreateErrors['role']) ? 'is-invalid' : '' ?>" id="cu_role" name="role" required>
                                    <option value="user" <?= $userCreateOld['role'] === 'user' ? 'selected' : '' ?>>User</option>
                                    <option value="admin" <?= $userCreateOld['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                                <div class="invalid-feedback"><?= e($userCreateErrors['role'] ?? 'Select role.') ?></div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-light border btn-sm" data-bs-toggle="collapse" data-bs-target="#createUserCollapse">Cancel</button>
                            <button type="submit" class="btn btn-civic btn-sm px-3">Create User</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="surface-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>District / Phone</th>
                                <th>Role</th>
                                <th>Activity</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($usersList)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted small">No users match your filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($usersList as $u): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold small"><?= e($u['full_name']) ?><?php if ((int)$u['id'] === $myId): ?> <span class="text-muted fw-normal">(You)</span><?php endif; ?></div>
                                        <div class="text-muted" style="font-size:12px;"><?= e($u['email']) ?></div>
                                    </td>
                                    <td class="small">
                                        <div><?= e($u['district'] ?: '—') ?></div>
                                        <div class="text-muted" style="font-size:12px;"><?= e($u['phone'] ?: 'No phone') ?></div>
                                    </td>
                                    <td>
                                        <span class="status-pill <?= $u['role'] === 'admin' ? 'status-watch' : 'status-cleared' ?>">
                                            <?= e(ucfirst($u['role'])) ?>
                                        </span>
                                    </td>
                                    <td class="small text-muted">
                                        <?= (int)$u['report_count'] ?> reports · <?= (int)$u['aid_count'] ?> aid
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-secondary edit-user-btn"
                                                data-bs-toggle="modal" data-bs-target="#editUserModal"
                                                data-id="<?= (int)$u['id'] ?>"
                                                data-name="<?= e($u['full_name']) ?>"
                                                data-email="<?= e($u['email']) ?>"
                                                data-phone="<?= e($u['phone'] ?? '') ?>"
                                                data-district="<?= e($u['district'] ?? '') ?>"
                                                data-role="<?= e($u['role']) ?>">
                                            Edit
                                        </button>
                                        <?php if ((int)$u['id'] !== $myId): ?>
                                            <form method="POST" action="admin.php?tab=users" class="d-inline"
                                                  data-confirm-delete="Delete user '<?= e($u['full_name']) ?>'? Their reports and relief requests will also be removed.">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Edit User Modal (Admin CRUD Update) -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true" data-reopen="<?= $userEditOld ? '1' : '0' ?>">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">Edit User Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="admin.php?tab=users" class="needs-validation" data-validate="admin-user-edit" novalidate>
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="tab" value="users">
                    <input type="hidden" name="user_id" id="eu_id" value="<?= (int)($userEditOld['id'] ?? 0) ?>">

                    <div class="mb-3">
                        <label for="eu_full_name" class="form-label small fw-semibold">Full Name</label>
                        <input type="text" class="form-control form-control-sm <?= isset($userEditErrors['full_name']) ? 'is-invalid' : '' ?>"
                               id="eu_full_name" name="full_name" value="<?= e($userEditOld['full_name'] ?? '') ?>" minlength="2" maxlength="100" required>
                        <div class="invalid-feedback"><?= e($userEditErrors['full_name'] ?? 'Enter 2–100 chars.') ?></div>
                    </div>
                    <div class="mb-3">
                        <label for="eu_email" class="form-label small fw-semibold">Email Address</label>
                        <input type="email" class="form-control form-control-sm <?= isset($userEditErrors['email']) ? 'is-invalid' : '' ?>"
                               id="eu_email" name="email" value="<?= e($userEditOld['email'] ?? '') ?>" maxlength="150" required>
                        <div class="invalid-feedback"><?= e($userEditErrors['email'] ?? 'Enter a valid email.') ?></div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="eu_phone" class="form-label small fw-semibold">Phone</label>
                            <input type="text" class="form-control form-control-sm <?= isset($userEditErrors['phone']) ? 'is-invalid' : '' ?>"
                                   id="eu_phone" name="phone" value="<?= e($userEditOld['phone'] ?? '') ?>" maxlength="20" placeholder="013-8845120">
                            <div class="invalid-feedback"><?= e($userEditErrors['phone'] ?? 'Invalid phone format.') ?></div>
                        </div>
                        <div class="col-6">
                            <label for="eu_district" class="form-label small fw-semibold">District</label>
                            <input type="text" class="form-control form-control-sm <?= isset($userEditErrors['district']) ? 'is-invalid' : '' ?>"
                                   id="eu_district" name="district" value="<?= e($userEditOld['district'] ?? '') ?>" maxlength="80" required>
                            <div class="invalid-feedback"><?= e($userEditErrors['district'] ?? 'Enter district.') ?></div>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label for="eu_role" class="form-label small fw-semibold">Role</label>
                        <select class="form-select form-select-sm <?= isset($userEditErrors['role']) ? 'is-invalid' : '' ?>" id="eu_role" name="role" required>
                            <option value="user" <?= ($userEditOld['role'] ?? '') === 'user' ? 'selected' : '' ?>>User</option>
                            <option value="admin" <?= ($userEditOld['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                        <div class="invalid-feedback"><?= e($userEditErrors['role'] ?? 'Select a valid role.') ?></div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-civic btn-sm px-3">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
