<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    set_flash('warning', 'Flood report not found.');
    header('Location: index.php');
    exit;
}

try {
    $stmt = $pdo->prepare(
        'SELECT r.*, u.full_name AS reporter_name
         FROM flood_reports r
         JOIN users u ON u.id = r.user_id
         WHERE r.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $report = $stmt->fetch();
} catch (Throwable $e) {
    set_flash('danger', 'Unable to retrieve this flood report right now. Please try again.');
    header('Location: reports.php');
    exit;
}

if (!$report) {
    set_flash('warning', 'That flood report no longer exists.');
    header('Location: index.php');
    exit;
}

$user = current_user();
$canManage = $user && (is_admin() || (int)$report['user_id'] === (int)$user['id']);

$aidErrors = [];
$oldAid = [
    'aid_type'      => 'Food & Drinking Water',
    'people_count'  => '2',
    'contact_phone' => '',
    'notes'         => '',
];

// Handle Relief / Evacuation Aid Request (Create operation + validation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_aid') {
    require_login();

    foreach (array_keys($oldAid) as $k) {
        $oldAid[$k] = trim((string)($_POST[$k] ?? $oldAid[$k]));
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $aidErrors['form'] = 'Session token expired. Please submit again.';
    }
    if (!in_array($oldAid['aid_type'], AID_TYPES, true)) {
        $aidErrors['aid_type'] = 'Select a valid relief type.';
    }
    $ppl = filter_var($oldAid['people_count'], FILTER_VALIDATE_INT);
    if ($ppl === false || $ppl < 1 || $ppl > 200) {
        $aidErrors['people_count'] = 'Enter between 1 and 200 affected people.';
    }
    if (!is_valid_phone($oldAid['contact_phone'])) {
        $aidErrors['contact_phone'] = 'Enter a valid contact phone number (7–15 digits, e.g. 013-8845120).';
    }
    if (mb_strlen($oldAid['notes']) > 300) {
        $aidErrors['notes'] = 'Notes must be under 300 characters.';
    }

    // Duplicate active request check & insert with database error handling
    if (empty($aidErrors)) {
        try {
            $dup = $pdo->prepare(
                "SELECT id FROM assistance_requests WHERE report_id = ? AND requester_id = ? AND status IN ('pending', 'dispatched') LIMIT 1"
            );
            $dup->execute([$id, (int)$user['id']]);
            if ($dup->fetch()) {
                $aidErrors['form'] = 'You already have an active relief request for this area. View it in My Activity.';
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO assistance_requests (report_id, requester_id, aid_type, people_count, contact_phone, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $id, (int)$user['id'], $oldAid['aid_type'], $ppl,
                    $oldAid['contact_phone'], $oldAid['notes'] !== '' ? $oldAid['notes'] : null, 'pending'
                ]);
                set_flash('success', 'Relief request submitted! Our NGO coordinators will review and dispatch aid.');
                header('Location: my_activity.php');
                exit;
            }
        } catch (Throwable $e) {
            $aidErrors['form'] = 'Unable to save your relief request right now. Please try again.';
        }
    }
}

$pageTitle = $report['title'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="mb-3">
        <a href="reports.php" class="back-link"><i class="bi bi-arrow-left me-1"></i>Back to flood reports</a>
    </div>

    <div class="row g-4 g-lg-5">
        <div class="col-lg-7 reveal-up">
            <div class="detail-photo-wrap mb-4">
                <img src="<?= e($report['image_url']) ?>" alt="<?= e($report['title']) ?>" class="detail-photo"
                     onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=1000&q=80'">
            </div>

            <div class="surface-card p-4 mb-4">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="<?= severity_badge_class($report['severity']) ?>"><?= e($report['severity']) ?></span>
                    <span class="badge rounded-pill text-bg-light border"><?= e($report['district']) ?>, <?= e($report['state']) ?></span>
                    <?php if (!empty($report['verified'])): ?>
                        <span class="small text-success fw-semibold"><i class="bi bi-patch-check-fill me-1"></i>Verified</span>
                    <?php endif; ?>
                </div>

                <h1 class="h2 fw-bold mb-3"><?= e($report['title']) ?></h1>
                <p class="text-secondary lh-lg mb-4"><?= nl2br(e($report['description'])) ?></p>

                <div class="row g-3 pt-3 border-top">
                    <div class="col-sm-4">
                        <div class="small text-muted">Water Depth</div>
                        <div class="fw-bold fs-5"><?= (int)$report['water_depth_cm'] ?> cm</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="small text-muted">Road Condition</div>
                        <div class="fw-semibold"><?= e($report['road_status']) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="small text-muted">Nearest PPS Shelter</div>
                        <div class="fw-semibold"><?= e($report['pps_shelter'] ?: 'Check with coordinator') ?></div>
                    </div>
                </div>
            </div>

            <!-- Live Weather & River Discharge strip for this district -->
            <div class="surface-card p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-semibold small"><i class="bi bi-broadcast text-civic me-1"></i>Live Telemetry · <?= e($report['district']) ?></span>
                <span class="small text-muted" data-single-intel="<?= e($report['district']) ?>">Checking rain &amp; river discharge...</span>
            </div>
        </div>

        <div class="col-lg-5 reveal-up" style="--delay: 0.08s;">
            <div class="surface-card p-4 sticky-lg-top" style="top: 90px;">
                <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom">
                    <span class="avatar-dot avatar-lg"><?= e(utf8_initial($report['reporter_name'], 'U')) ?></span>
                    <div>
                        <div class="small text-muted">Reported by</div>
                        <div class="fw-semibold"><?= e($report['reporter_name']) ?></div>
                    </div>
                </div>

                <?php if ($canManage): ?>
                    <div class="mb-3 p-3 rounded-3 sub-panel">
                        <div class="small fw-semibold mb-2">Manage Report</div>
                        <div class="d-flex gap-2">
                            <a href="report_form.php?id=<?= (int)$report['id'] ?>" class="btn btn-sm btn-civic-outline flex-grow-1">
                                <i class="bi bi-pencil me-1"></i>Edit
                            </a>
                            <form method="POST" action="report_delete.php" class="flex-grow-1" data-confirm-delete="Delete report '<?= e($report['title']) ?>'? Linked relief requests will also be removed.">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="id" value="<?= (int)$report['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                    <i class="bi bi-trash3 me-1"></i>Delete
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <h2 class="h5 fw-bold mb-1">Request Relief / Evacuation Aid</h2>
                <p class="text-muted small mb-3">Need boat rescue, rations, or PPS shelter coordination in this area?</p>

                <?php if (!empty($aidErrors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($aidErrors['form']) ?></div>
                <?php endif; ?>

                <?php if (!is_logged_in()): ?>
                    <div class="p-3 rounded-3 sub-panel text-center">
                        <p class="small text-muted mb-3">Sign in to submit a verified relief request.</p>
                        <a href="login.php?next=<?= urlencode('report_detail.php?id=' . (int)$report['id']) ?>" class="btn btn-civic btn-sm px-4">Sign In</a>
                    </div>
                <?php else: ?>
                    <form method="POST" action="report_detail.php?id=<?= (int)$report['id'] ?>" class="needs-validation" data-validate="aid" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="request_aid">

                        <div class="mb-3">
                            <label for="aid_type" class="form-label small fw-semibold">Type of Assistance</label>
                            <select class="form-select <?= isset($aidErrors['aid_type']) ? 'is-invalid' : '' ?>" id="aid_type" name="aid_type" required>
                                <?php foreach (AID_TYPES as $at): ?>
                                    <option value="<?= e($at) ?>" <?= $oldAid['aid_type'] === $at ? 'selected' : '' ?>><?= e($at) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"><?= e($aidErrors['aid_type'] ?? 'Choose an aid type.') ?></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-5">
                                <label for="people_count" class="form-label small fw-semibold">People</label>
                                <input type="number" class="form-control <?= isset($aidErrors['people_count']) ? 'is-invalid' : '' ?>"
                                       id="people_count" name="people_count" min="1" max="200"
                                       value="<?= e($oldAid['people_count']) ?>" required>
                                <div class="invalid-feedback"><?= e($aidErrors['people_count'] ?? '1–200 people.') ?></div>
                            </div>
                            <div class="col-7">
                                <label for="contact_phone" class="form-label small fw-semibold">Contact Phone</label>
                                <input type="text" class="form-control <?= isset($aidErrors['contact_phone']) ? 'is-invalid' : '' ?>"
                                       id="contact_phone" name="contact_phone" maxlength="20"
                                       value="<?= e($oldAid['contact_phone']) ?>" placeholder="013-8845120" required>
                                <div class="invalid-feedback"><?= e($aidErrors['contact_phone'] ?? 'Enter phone number.') ?></div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="notes" class="form-label small fw-semibold">Exact Address / Notes</label>
                            <textarea class="form-control <?= isset($aidErrors['notes']) ? 'is-invalid' : '' ?>"
                                      id="notes" name="notes" rows="3" maxlength="300"
                                      placeholder="e.g. No. 14 Lorong 6, elderly resident upstairs."><?= e($oldAid['notes']) ?></textarea>
                            <div class="invalid-feedback"><?= e($aidErrors['notes'] ?? 'Max 300 characters.') ?></div>
                        </div>

                        <button type="submit" class="btn btn-civic w-100 py-2 fw-semibold">
                            <i class="bi bi-send-check me-1"></i>Send Relief Request
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
