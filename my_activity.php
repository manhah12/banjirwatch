<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$userId = (int)current_user()['id'];
$activeTab = ($_GET['tab'] ?? $_POST['tab'] ?? 'aid') === 'reports' ? 'reports' : 'aid';

// Search, Filter & Sort params for Relief Requests
$aidQ      = trim((string)($_GET['aid_q'] ?? ''));
$aidStatus = trim((string)($_GET['aid_status'] ?? ''));
$aidType   = trim((string)($_GET['aid_type'] ?? ''));
$aidSort   = trim((string)($_GET['aid_sort'] ?? 'newest'));

$allowedAidStatuses = ['pending', 'dispatched', 'resolved', 'cancelled'];
if ($aidStatus !== '' && !in_array($aidStatus, $allowedAidStatuses, true)) $aidStatus = '';
if ($aidType !== '' && !in_array($aidType, AID_TYPES, true)) $aidType = '';
if (!in_array($aidSort, ['newest', 'status', 'people'], true)) $aidSort = 'newest';

// Search, Filter & Sort params for My Flood Reports
$repQ    = trim((string)($_GET['rep_q'] ?? ''));
$repSev  = trim((string)($_GET['rep_severity'] ?? ''));
$repSort = trim((string)($_GET['rep_sort'] ?? 'newest'));
if ($repSev !== '' && !in_array($repSev, SEVERITY_LEVELS, true)) $repSev = '';
if (!in_array($repSort, ['newest', 'severity', 'depth'], true)) $repSort = 'newest';

$noteErrors = [];
$noteOld = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Session token expired.');
        header('Location: my_activity.php?tab=' . $activeTab);
        exit;
    }
    $action = $_POST['action'] ?? '';
    $reqId  = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);

    if ($action === 'update_note' && $reqId) {
        $notes = trim((string)($_POST['notes'] ?? ''));
        if (mb_strlen($notes) > 300) {
            $noteErrors[$reqId] = 'Note must be 300 characters or fewer.';
            $noteOld[$reqId] = $notes;
            $activeTab = 'aid';
        } else {
            try {
                $pdo = get_db();
                $chk = $pdo->prepare('SELECT status FROM assistance_requests WHERE id = ? AND requester_id = ? LIMIT 1');
                $chk->execute([$reqId, $userId]);
                $rowStatus = $chk->fetchColumn();
                if ($rowStatus === false) {
                    set_flash('warning', 'Relief request not found.');
                } elseif ($rowStatus !== 'pending') {
                    set_flash('warning', 'Only pending relief requests can be edited.');
                } else {
                    $upd = $pdo->prepare("UPDATE assistance_requests SET notes = ? WHERE id = ? AND requester_id = ? AND status = 'pending'");
                    $upd->execute([$notes !== '' ? $notes : null, $reqId, $userId]);
                    set_flash('success', 'Relief request note updated.');
                }
            } catch (Throwable $e) {
                set_flash('danger', 'Could not update note right now. Please try again.');
            }
            header('Location: my_activity.php?tab=aid');
            exit;
        }
    }

    if ($action === 'delete_aid' && $reqId) {
        try {
            $pdo = get_db();
            $del = $pdo->prepare('DELETE FROM assistance_requests WHERE id = ? AND requester_id = ?');
            $del->execute([$reqId, $userId]);
            set_flash($del->rowCount() > 0 ? 'success' : 'warning', $del->rowCount() > 0 ? 'Relief request removed.' : 'Request not found.');
        } catch (Throwable $e) {
            set_flash('danger', 'Failed to cancel relief request. Please try again.');
        }
        header('Location: my_activity.php?tab=aid');
        exit;
    }
}

$myAid = [];
$myReports = [];
$totalAidCount = 0;
$totalRepCount = 0;
$loadError = '';

try {
    $pdo = get_db();

    $cAid = $pdo->prepare('SELECT COUNT(*) FROM assistance_requests WHERE requester_id = ?');
    $cAid->execute([$userId]);
    $totalAidCount = (int)$cAid->fetchColumn();

    $cRep = $pdo->prepare('SELECT COUNT(*) FROM flood_reports WHERE user_id = ?');
    $cRep->execute([$userId]);
    $totalRepCount = (int)$cRep->fetchColumn();

    // Filtered Relief Requests
    $aidWhere = ['a.requester_id = ?'];
    $aidParams = [$userId];
    if ($aidQ !== '') {
        $aidWhere[] = '(r.title LIKE ? OR r.district LIKE ? OR a.notes LIKE ? OR a.contact_phone LIKE ?)';
        $like = '%' . $aidQ . '%';
        array_push($aidParams, $like, $like, $like, $like);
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
        'people' => 'a.people_count DESC, a.created_at DESC',
        'status' => "FIELD(a.status, 'pending', 'dispatched', 'resolved', 'cancelled'), a.created_at DESC",
        default  => 'a.created_at DESC',
    };
    $aidStmt = $pdo->prepare(
        'SELECT a.*, r.title AS report_title, r.district, r.image_url
         FROM assistance_requests a
         JOIN flood_reports r ON r.id = a.report_id
         WHERE ' . implode(' AND ', $aidWhere) . '
         ORDER BY ' . $aidOrder
    );
    $aidStmt->execute($aidParams);
    $myAid = $aidStmt->fetchAll();

    // Filtered My Flood Reports
    $repWhere = ['user_id = ?'];
    $repParams = [$userId];
    if ($repQ !== '') {
        $repWhere[] = '(title LIKE ? OR district LIKE ? OR state LIKE ? OR description LIKE ?)';
        $like = '%' . $repQ . '%';
        array_push($repParams, $like, $like, $like, $like);
    }
    if ($repSev !== '') {
        $repWhere[] = 'severity = ?';
        $repParams[] = $repSev;
    }
    $repOrder = match ($repSort) {
        'depth'    => 'water_depth_cm DESC, created_at DESC',
        'severity' => "FIELD(severity, 'Critical', 'Warning', 'Watch', 'Cleared'), created_at DESC",
        default    => 'created_at DESC',
    };
    $repStmt = $pdo->prepare(
        'SELECT * FROM flood_reports WHERE ' . implode(' AND ', $repWhere) . ' ORDER BY ' . $repOrder
    );
    $repStmt->execute($repParams);
    $myReports = $repStmt->fetchAll();
} catch (Throwable $e) {
    $loadError = 'Unable to load your activity records right now. Please try again.';
}

$hasAidFilter = ($aidQ !== '' || $aidStatus !== '' || $aidType !== '');
$hasRepFilter = ($repQ !== '' || $repSev !== '');

$pageTitle = 'My Activity';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">My Activity</h1>
            <p class="text-muted small mb-0">Search, filter, update, and track your relief requests and submitted flood reports.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="profile.php" class="btn btn-light border btn-sm px-3"><i class="bi bi-person-gear me-1"></i>My Profile</a>
            <a href="report_form.php" class="btn btn-civic btn-sm px-3"><i class="bi bi-megaphone me-1"></i>Report Flood</a>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($loadError) ?>
        </div>
    <?php endif; ?>

    <ul class="nav nav-pills activity-tabs mb-4" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'aid' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tab-aid" type="button">
                Relief Requests <span class="tab-count ms-1"><?= $totalAidCount ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'reports' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tab-reports" type="button">
                My Flood Reports <span class="tab-count ms-1"><?= $totalRepCount ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Relief Requests -->
        <div class="tab-pane fade <?= $activeTab === 'aid' ? 'show active' : '' ?>" id="tab-aid">
            <form method="GET" action="my_activity.php" class="ops-filter-strip p-3 mb-3">
                <input type="hidden" name="tab" value="aid">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 shadow-none" name="aid_q"
                                   value="<?= e($aidQ) ?>" placeholder="Search area, notes, phone...">
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="aid_status" aria-label="Filter by status">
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
                            <option value="newest" <?= $aidSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            <option value="status" <?= $aidSort === 'status' ? 'selected' : '' ?>>Priority Status</option>
                            <option value="people" <?= $aidSort === 'people' ? 'selected' : '' ?>>Most People</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-civic btn-sm flex-grow-1">Filter</button>
                        <?php if ($hasAidFilter || $aidSort !== 'newest'): ?>
                            <a href="my_activity.php?tab=aid" class="btn btn-light border btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if (empty($myAid)): ?>
                <div class="surface-card p-5 text-center">
                    <?php if ($hasAidFilter): ?>
                        <h5 class="fw-bold mb-1">No relief requests match your filter</h5>
                        <p class="text-muted small mb-3">Clear your search or filter criteria to view all of your requests.</p>
                        <a href="my_activity.php?tab=aid" class="btn btn-civic-outline btn-sm">Reset Filters</a>
                    <?php else: ?>
                        <h5 class="fw-bold mb-1">No relief requests submitted</h5>
                        <p class="text-muted small mb-3">Open any flood report to request boat rescue, rations, or PPS shelter coordination.</p>
                        <a href="reports.php" class="btn btn-civic-outline btn-sm">View Reports</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($myAid as $a):
                        $aId = (int)$a['id'];
                        $noteVal = $noteOld[$aId] ?? ($a['notes'] ?? '');
                        $hasNoteErr = isset($noteErrors[$aId]);
                    ?>
                    <div class="surface-card p-3 p-md-4 reveal-up">
                        <div class="row g-3 align-items-center">
                            <div class="col-auto">
                                <img src="<?= e($a['image_url']) ?>" alt="" class="mini-thumb"
                                     onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=400&q=80'">
                            </div>
                            <div class="col">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <a href="report_detail.php?id=<?= (int)$a['report_id'] ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($a['report_title']) ?>
                                    </a>
                                    <span class="<?= aid_status_class($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                                </div>
                                <div class="small text-muted">
                                    <strong><?= e($a['aid_type']) ?></strong> · <?= (int)$a['people_count'] ?> people · <?= e($a['district']) ?> · <?= e($a['contact_phone']) ?>
                                </div>
                                <?php if ($a['status'] === 'pending'): ?>
                                    <form method="POST" action="my_activity.php?tab=aid" class="needs-validation mt-2" data-validate="note" style="max-width:480px;" novalidate>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="update_note">
                                        <input type="hidden" name="request_id" value="<?= $aId ?>">
                                        <div class="d-flex gap-2">
                                            <div class="flex-grow-1">
                                                <input type="text" name="notes" class="form-control form-control-sm <?= $hasNoteErr ? 'is-invalid' : '' ?>"
                                                       maxlength="300" value="<?= e($noteVal) ?>" placeholder="Quick update location note...">
                                                <div class="invalid-feedback"><?= e($noteErrors[$aId] ?? 'Note must be 300 characters or fewer.') ?></div>
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary align-self-start">Save Note</button>
                                        </div>
                                    </form>
                                <?php elseif (!empty($a['notes'])): ?>
                                    <div class="small text-secondary mt-1">Note: <?= e($a['notes']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-auto d-flex gap-2">
                                <?php if ($a['status'] === 'pending'): ?>
                                    <a href="aid_edit.php?id=<?= $aId ?>" class="btn btn-sm btn-civic-outline">
                                        <i class="bi bi-pencil me-1"></i>Edit
                                    </a>
                                <?php endif; ?>
                                <form method="POST" action="my_activity.php?tab=aid" data-confirm-delete="Cancel your <?= e($a['aid_type']) ?> request?">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_aid">
                                    <input type="hidden" name="request_id" value="<?= $aId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3 me-1"></i>Cancel</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 2: My Flood Reports -->
        <div class="tab-pane fade <?= $activeTab === 'reports' ? 'show active' : '' ?>" id="tab-reports">
            <form method="GET" action="my_activity.php" class="ops-filter-strip p-3 mb-3">
                <input type="hidden" name="tab" value="reports">
                <div class="row g-2 align-items-center">
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 shadow-none" name="rep_q"
                                   value="<?= e($repQ) ?>" placeholder="Search your report headline, district, state...">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select class="form-select form-select-sm" name="rep_severity" aria-label="Filter by severity">
                            <option value="">All Severities</option>
                            <?php foreach (SEVERITY_LEVELS as $lvl): ?>
                                <option value="<?= e($lvl) ?>" <?= $repSev === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="rep_sort" aria-label="Sort my reports">
                            <option value="newest" <?= $repSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            <option value="severity" <?= $repSort === 'severity' ? 'selected' : '' ?>>Most Severe</option>
                            <option value="depth" <?= $repSort === 'depth' ? 'selected' : '' ?>>Deepest Water</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-civic btn-sm flex-grow-1">Filter</button>
                        <?php if ($hasRepFilter || $repSort !== 'newest'): ?>
                            <a href="my_activity.php?tab=reports" class="btn btn-light border btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if (empty($myReports)): ?>
                <div class="surface-card p-5 text-center">
                    <?php if ($hasRepFilter): ?>
                        <h5 class="fw-bold mb-1">No reports match your filter</h5>
                        <p class="text-muted small mb-3">Reset your filters to view all flood reports you submitted.</p>
                        <a href="my_activity.php?tab=reports" class="btn btn-civic-outline btn-sm">Reset Filters</a>
                    <?php else: ?>
                        <h5 class="fw-bold mb-1">No reports submitted yet</h5>
                        <p class="text-muted small mb-3">Share verified water levels in your area to warn neighbours.</p>
                        <a href="report_form.php" class="btn btn-civic btn-sm">Report Flood</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($myReports as $r): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="report-card h-100">
                            <a href="report_detail.php?id=<?= (int)$r['id'] ?>" class="report-thumb-wrap d-block">
                                <img src="<?= e($r['image_url']) ?>" alt="<?= e($r['title']) ?>" class="report-thumb"
                                     onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=800&q=80'">
                                <span class="<?= severity_badge_class($r['severity']) ?> report-sev-pos"><?= e($r['severity']) ?></span>
                            </a>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h3 class="report-title mb-1"><a href="report_detail.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></h3>
                                <div class="small text-muted mb-3">
                                    <?= e($r['district']) ?> · <?= (int)$r['water_depth_cm'] ?> cm · <?= e($r['road_status']) ?>
                                    <?php if (!empty($r['verified'])): ?>
                                        · <span class="text-success fw-semibold">Verified</span>
                                    <?php endif; ?>
                                </div>
                                <div class="mt-auto d-flex gap-2">
                                    <a href="report_form.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-civic-outline flex-grow-1">Edit</a>
                                    <form method="POST" action="report_delete.php" class="flex-grow-1" data-confirm-delete="Delete report '<?= e($r['title']) ?>'?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="return_to" value="my_reports">
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
