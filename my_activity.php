<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Session token expired.');
        header('Location: my_activity.php');
        exit;
    }
    $action = $_POST['action'] ?? '';
    $reqId  = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);

    if ($action === 'update_note' && $reqId) {
        $notes = trim((string)($_POST['notes'] ?? ''));
        if (mb_strlen($notes) > 300) {
            set_flash('danger', 'Note must be under 300 characters.');
        } else {
            $pdo->prepare('UPDATE assistance_requests SET notes = ? WHERE id = ? AND requester_id = ?')
                ->execute([$notes !== '' ? $notes : null, $reqId, $userId]);
            set_flash('success', 'Relief request note updated.');
        }
        header('Location: my_activity.php');
        exit;
    }

    if ($action === 'delete_aid' && $reqId) {
        $del = $pdo->prepare('DELETE FROM assistance_requests WHERE id = ? AND requester_id = ?');
        $del->execute([$reqId, $userId]);
        set_flash($del->rowCount() > 0 ? 'success' : 'warning', $del->rowCount() > 0 ? 'Relief request removed.' : 'Request not found.');
        header('Location: my_activity.php');
        exit;
    }
}

$aidStmt = $pdo->prepare(
    'SELECT a.*, r.title AS report_title, r.district, r.image_url
     FROM assistance_requests a
     JOIN flood_reports r ON r.id = a.report_id
     WHERE a.requester_id = ?
     ORDER BY a.created_at DESC'
);
$aidStmt->execute([$userId]);
$myAid = $aidStmt->fetchAll();

$repStmt = $pdo->prepare('SELECT * FROM flood_reports WHERE user_id = ? ORDER BY created_at DESC');
$repStmt->execute([$userId]);
$myReports = $repStmt->fetchAll();

$pageTitle = 'My Activity';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">My Activity</h1>
            <p class="text-muted small mb-0">Track your relief requests and manage flood reports you submitted.</p>
        </div>
        <a href="report_form.php" class="btn btn-civic btn-sm px-3"><i class="bi bi-megaphone me-1"></i>Report Flood</a>
    </div>

    <ul class="nav nav-pills activity-tabs mb-4" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-aid" type="button">
                Relief Requests <span class="tab-count ms-1"><?= count($myAid) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-reports" type="button">
                My Flood Reports <span class="tab-count ms-1"><?= count($myReports) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-aid">
            <?php if (empty($myAid)): ?>
                <div class="surface-card p-5 text-center">
                    <h5 class="fw-bold mb-1">No relief requests submitted</h5>
                    <p class="text-muted small mb-3">Open any flood report to request boat rescue, rations, or PPS shelter coordination.</p>
                    <a href="reports.php" class="btn btn-civic-outline btn-sm">View Reports</a>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($myAid as $a): ?>
                    <div class="surface-card p-3 p-md-4 reveal-up">
                        <div class="row g-3 align-items-center">
                            <div class="col-auto">
                                <img src="<?= e($a['image_url']) ?>" alt="" class="mini-thumb">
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
                                    <form method="POST" action="my_activity.php" class="d-flex gap-2 mt-2" style="max-width:460px;">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="update_note">
                                        <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                        <input type="text" name="notes" class="form-control form-control-sm" maxlength="300"
                                               value="<?= e($a['notes'] ?? '') ?>" placeholder="Update location note...">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                    </form>
                                <?php elseif (!empty($a['notes'])): ?>
                                    <div class="small text-secondary mt-1">Note: <?= e($a['notes']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-auto">
                                <form method="POST" action="my_activity.php" data-confirm-delete="Cancel your <?= e($a['aid_type']) ?> request?">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_aid">
                                    <input type="hidden" name="request_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3 me-1"></i>Cancel</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="tab-reports">
            <?php if (empty($myReports)): ?>
                <div class="surface-card p-5 text-center">
                    <h5 class="fw-bold mb-1">No reports submitted yet</h5>
                    <p class="text-muted small mb-3">Share verified water levels in your area to warn neighbours.</p>
                    <a href="report_form.php" class="btn btn-civic btn-sm">Report Flood</a>
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($myReports as $r): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="report-card h-100">
                            <a href="report_detail.php?id=<?= (int)$r['id'] ?>" class="report-thumb-wrap d-block">
                                <img src="<?= e($r['image_url']) ?>" alt="<?= e($r['title']) ?>" class="report-thumb">
                                <span class="<?= severity_badge_class($r['severity']) ?> report-sev-pos"><?= e($r['severity']) ?></span>
                            </a>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h3 class="report-title mb-1"><a href="report_detail.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></h3>
                                <div class="small text-muted mb-3"><?= e($r['district']) ?> · <?= (int)$r['water_depth_cm'] ?> cm · <?= e($r['road_status']) ?></div>
                                <div class="mt-auto d-flex gap-2">
                                    <a href="report_form.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-civic-outline flex-grow-1">Edit</a>
                                    <form method="POST" action="report_delete.php" class="flex-grow-1" data-confirm-delete="Delete report '<?= e($r['title']) ?>'?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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
