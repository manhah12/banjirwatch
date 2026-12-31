<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$user = current_user();
$reqId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$returnTo = ($_GET['return_to'] ?? $_POST['return_to'] ?? '') === 'admin' && is_admin() ? 'admin.php?tab=aid' : 'my_activity.php?tab=aid';

if (!$reqId) {
    set_flash('warning', 'Invalid relief request ID.');
    header('Location: ' . $returnTo);
    exit;
}

$existing = null;
try {
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT a.*, r.title AS report_title, r.district, r.state, u.full_name AS requester_name
         FROM assistance_requests a
         JOIN flood_reports r ON r.id = a.report_id
         JOIN users u ON u.id = a.requester_id
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->execute([$reqId]);
    $existing = $stmt->fetch();
} catch (Throwable $e) {
    set_flash('danger', 'Unable to load relief request details right now. Please try again.');
    header('Location: ' . $returnTo);
    exit;
}

if (!$existing) {
    set_flash('warning', 'Relief request not found.');
    header('Location: ' . $returnTo);
    exit;
}

$isOwner = (int)$existing['requester_id'] === (int)$user['id'];
if (!is_admin() && !$isOwner) {
    set_flash('danger', 'Access denied. You can only edit your own relief requests.');
    header('Location: my_activity.php');
    exit;
}
if (!is_admin() && $existing['status'] !== 'pending') {
    set_flash('warning', 'Only pending relief requests can be edited.');
    header('Location: my_activity.php');
    exit;
}

$allowedStatuses = ['pending', 'dispatched', 'resolved', 'cancelled'];
$errors = [];
$old = [
    'aid_type'      => (string)$existing['aid_type'],
    'people_count'  => (string)$existing['people_count'],
    'contact_phone' => (string)$existing['contact_phone'],
    'notes'         => (string)($existing['notes'] ?? ''),
    'status'        => (string)$existing['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['aid_type', 'people_count', 'contact_phone', 'notes'] as $k) {
        $old[$k] = trim((string)($_POST[$k] ?? $old[$k]));
    }
    if (is_admin()) {
        $old['status'] = trim((string)($_POST['status'] ?? $old['status']));
    }

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors['form'] = 'Session token expired. Please submit again.';
    }
    if (!in_array($old['aid_type'], AID_TYPES, true)) {
        $errors['aid_type'] = 'Select a valid relief type.';
    }
    $ppl = filter_var($old['people_count'], FILTER_VALIDATE_INT);
    if ($ppl === false || $ppl < 1 || $ppl > 200) {
        $errors['people_count'] = 'Enter between 1 and 200 affected people.';
    }
    if (!is_valid_phone($old['contact_phone'])) {
        $errors['contact_phone'] = 'Enter a valid contact phone number (7–15 digits, e.g. 013-8845120).';
    }
    if (mb_strlen($old['notes']) > 300) {
        $errors['notes'] = 'Notes must be 300 characters or fewer.';
    }
    if (is_admin() && !in_array($old['status'], $allowedStatuses, true)) {
        $errors['status'] = 'Select a valid dispatch status.';
    }

    if (empty($errors)) {
        try {
            if (is_admin()) {
                $upd = $pdo->prepare(
                    'UPDATE assistance_requests
                     SET aid_type = ?, people_count = ?, contact_phone = ?, notes = ?, status = ?
                     WHERE id = ?'
                );
                $upd->execute([
                    $old['aid_type'],
                    $ppl,
                    $old['contact_phone'],
                    $old['notes'] !== '' ? $old['notes'] : null,
                    $old['status'],
                    $reqId,
                ]);
            } else {
                $upd = $pdo->prepare(
                    "UPDATE assistance_requests
                     SET aid_type = ?, people_count = ?, contact_phone = ?, notes = ?
                     WHERE id = ? AND requester_id = ? AND status = 'pending'"
                );
                $upd->execute([
                    $old['aid_type'],
                    $ppl,
                    $old['contact_phone'],
                    $old['notes'] !== '' ? $old['notes'] : null,
                    $reqId,
                    (int)$user['id'],
                ]);
            }
            set_flash('success', 'Relief request #' . $reqId . ' updated.');
            header('Location: ' . $returnTo);
            exit;
        } catch (Throwable $e) {
            $errors['form'] = 'Failed to save changes to your relief request. Please try again.';
        }
    }
}

$pageTitle = 'Edit Relief Request';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="mb-3">
                <a href="<?= e($returnTo) ?>" class="back-link">
                    <i class="bi bi-arrow-left me-1"></i>Back
                </a>
            </div>

            <div class="surface-card p-4 p-md-5 reveal-up">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h1 class="h3 fw-bold mb-1">Edit Relief Request #<?= (int)$existing['id'] ?></h1>
                        <p class="text-muted small mb-0">
                            Area: <strong><?= e($existing['report_title']) ?></strong> (<?= e($existing['district']) ?>, <?= e($existing['state']) ?>)
                        </p>
                    </div>
                    <span class="<?= aid_status_class($existing['status']) ?>"><?= e(ucfirst($existing['status'])) ?></span>
                </div>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="POST" action="aid_edit.php?id=<?= (int)$existing['id'] ?>" class="needs-validation" data-validate="aid" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= (int)$existing['id'] ?>">
                    <?php if (str_starts_with($returnTo, 'admin.php')): ?>
                        <input type="hidden" name="return_to" value="admin">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="aid_type" class="form-label small fw-semibold">Type of Assistance</label>
                        <select class="form-select <?= isset($errors['aid_type']) ? 'is-invalid' : '' ?>" id="aid_type" name="aid_type" required>
                            <?php foreach (AID_TYPES as $at): ?>
                                <option value="<?= e($at) ?>" <?= $old['aid_type'] === $at ? 'selected' : '' ?>><?= e($at) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= e($errors['aid_type'] ?? 'Select a valid assistance type.') ?></div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-4">
                            <label for="people_count" class="form-label small fw-semibold">People Affected</label>
                            <input type="number" class="form-control <?= isset($errors['people_count']) ? 'is-invalid' : '' ?>"
                                   id="people_count" name="people_count" min="1" max="200"
                                   value="<?= e($old['people_count']) ?>" required>
                            <div class="invalid-feedback"><?= e($errors['people_count'] ?? 'Enter 1–200 people.') ?></div>
                        </div>
                        <div class="col-sm-8">
                            <label for="contact_phone" class="form-label small fw-semibold">Contact Phone</label>
                            <input type="text" class="form-control <?= isset($errors['contact_phone']) ? 'is-invalid' : '' ?>"
                                   id="contact_phone" name="contact_phone" maxlength="20"
                                   value="<?= e($old['contact_phone']) ?>" placeholder="013-8845120" required>
                            <div class="invalid-feedback"><?= e($errors['contact_phone'] ?? 'Enter a valid phone number.') ?></div>
                        </div>
                    </div>

                    <?php if (is_admin()): ?>
                    <div class="mb-3">
                        <label for="status" class="form-label small fw-semibold">Coordinator Dispatch Status</label>
                        <select class="form-select <?= isset($errors['status']) ? 'is-invalid' : '' ?>" id="status" name="status" required>
                            <?php foreach ($allowedStatuses as $st): ?>
                                <option value="<?= e($st) ?>" <?= $old['status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= e($errors['status'] ?? 'Choose a valid status.') ?></div>
                    </div>
                    <?php endif; ?>

                    <div class="mb-4">
                        <label for="notes" class="form-label small fw-semibold">Exact Address / Notes</label>
                        <textarea class="form-control <?= isset($errors['notes']) ? 'is-invalid' : '' ?>"
                                  id="notes" name="notes" rows="3" maxlength="300"
                                  placeholder="e.g. No. 14 Lorong 6, elderly resident upstairs."><?= e($old['notes']) ?></textarea>
                        <div class="invalid-feedback"><?= e($errors['notes'] ?? 'Max 300 characters.') ?></div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                        <a href="<?= e($returnTo) ?>" class="btn btn-light border px-4">Cancel</a>
                        <button type="submit" class="btn btn-civic px-4 fw-semibold">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
