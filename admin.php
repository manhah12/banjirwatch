<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid security token.');
        header('Location: admin.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $reqId  = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    $repId  = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);

    if ($action === 'set_aid_status' && $reqId) {
        $newStatus = $_POST['new_status'] ?? '';
        if (in_array($newStatus, ['pending', 'dispatched', 'resolved', 'cancelled'], true)) {
            $pdo->prepare('UPDATE assistance_requests SET status = ? WHERE id = ?')->execute([$newStatus, $reqId]);
            set_flash('success', 'Relief request #' . $reqId . ' marked ' . ucfirst($newStatus) . '.');
        }
        header('Location: admin.php');
        exit;
    }

    if ($action === 'delete_aid' && $reqId) {
        $pdo->prepare('DELETE FROM assistance_requests WHERE id = ?')->execute([$reqId]);
        set_flash('success', 'Relief request #' . $reqId . ' deleted.');
        header('Location: admin.php');
        exit;
    }

    if ($action === 'toggle_verify' && $repId) {
        $pdo->prepare('UPDATE flood_reports SET verified = IF(verified = 1, 0, 1) WHERE id = ?')->execute([$repId]);
        set_flash('success', 'Updated verification status for report #' . $repId . '.');
        header('Location: admin.php');
        exit;
    }
}

$aidRequests = $pdo->query(
    'SELECT a.*, r.title AS report_title, r.district, u.full_name AS requester_name
     FROM assistance_requests a
     JOIN flood_reports r ON r.id = a.report_id
     JOIN users u ON u.id = a.requester_id
     ORDER BY FIELD(a.status, "pending", "dispatched", "resolved", "cancelled"), a.created_at DESC'
)->fetchAll();

$reports = $pdo->query(
    'SELECT r.*, u.full_name AS reporter_name
     FROM flood_reports r
     JOIN users u ON u.id = r.user_id
     ORDER BY FIELD(r.severity, "Critical", "Warning", "Watch", "Cleared"), r.created_at DESC'
)->fetchAll();

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">NGO Coordinator Dashboard</h1>
            <p class="text-muted small mb-0">Dispatch relief aid, verify ground flood reports, and monitor live Java Servlet risk scoring.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="<?= e(app_config('servlet_url', 'http://localhost:8080/banjirwatch-servlet/flood')) ?>" target="_blank" rel="noopener" class="servlet-badge text-decoration-none" id="servletStatusBadge" title="Open Java Servlet">
                <span class="dot-idle"></span> Checking Java Servlet...
            </a>
            <a href="report_form.php" class="btn btn-civic btn-sm px-3"><i class="bi bi-plus-lg me-1"></i>New Report</a>
        </div>
    </div>

    <!-- Live KPI Summary Row (powered by Java Servlet Bridge) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Total Reports</div>
                <div class="kpi-num"><?= count($reports) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Critical Alerts</div>
                <div class="kpi-num text-danger" id="kpiCritical">—</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Pending Aid</div>
                <div class="kpi-num text-warning-emphasis" id="kpiPendingAid">—</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card p-3">
                <div class="small text-muted">Overall Risk Tier</div>
                <div class="kpi-num text-civic" id="kpiRiskTier">—</div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills activity-tabs mb-4" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#admin-aid" type="button">
                Relief Requests <span class="tab-count ms-1"><?= count($aidRequests) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#admin-reports" type="button">
                All Flood Reports <span class="tab-count ms-1"><?= count($reports) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Relief Requests -->
        <div class="tab-pane fade show active" id="admin-aid">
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
                                <tr><td colspan="5" class="text-center py-4 text-muted small">No relief requests yet.</td></tr>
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
                                            <form method="POST" action="admin.php" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="set_aid_status">
                                                <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                                <input type="hidden" name="new_status" value="dispatched">
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Dispatch</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($a['status'], ['pending', 'dispatched'], true)): ?>
                                            <form method="POST" action="admin.php" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="set_aid_status">
                                                <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                                <input type="hidden" name="new_status" value="resolved">
                                                <button type="submit" class="btn btn-sm btn-civic">Resolved</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" action="admin.php" class="d-inline" data-confirm-delete="Delete relief request #<?= (int)$a['id'] ?>?">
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
        <div class="tab-pane fade" id="admin-reports">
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
                            <?php foreach ($reports as $r): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= e($r['image_url']) ?>" alt="" class="table-thumb">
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
                                    <form method="POST" action="admin.php" class="d-inline">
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
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
