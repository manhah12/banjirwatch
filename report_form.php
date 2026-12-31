<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$user = current_user();

$editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$isEdit = false;
$existing = null;

if ($editId) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM flood_reports WHERE id = ? LIMIT 1');
        $stmt->execute([$editId]);
        $existing = $stmt->fetch();
    } catch (Throwable $e) {
        set_flash('danger', 'Could not load that flood report. Please try again.');
        header('Location: reports.php');
        exit;
    }

    if (!$existing) {
        set_flash('warning', 'Flood report not found.');
        header('Location: index.php');
        exit;
    }
    if (!is_admin() && (int)$existing['user_id'] !== (int)$user['id']) {
        set_flash('danger', 'You can only edit your own reports.');
        header('Location: index.php');
        exit;
    }
    $isEdit = true;
}

// Defaults (supports JARVIS pre-fill via GET query parameters)
$old = [
    'title'          => $existing['title']          ?? trim((string)($_GET['title'] ?? '')),
    'district'       => $existing['district']       ?? trim((string)($_GET['district'] ?? ($user['district'] ?? 'Kuantan'))),
    'state'          => $existing['state']          ?? trim((string)($_GET['state'] ?? 'Pahang')),
    'severity'       => $existing['severity']       ?? trim((string)($_GET['severity'] ?? 'Warning')),
    'water_depth_cm' => (string)($existing['water_depth_cm'] ?? ($_GET['water_depth_cm'] ?? '40')),
    'road_status'    => $existing['road_status']    ?? trim((string)($_GET['road_status'] ?? 'Heavy Vehicles Only')),
    'pps_shelter'    => $existing['pps_shelter']    ?? trim((string)($_GET['pps_shelter'] ?? '')),
    'description'    => $existing['description']    ?? trim((string)($_GET['description'] ?? '')),
    'image_url'      => $existing['image_url']      ?? FLOOD_PHOTO_PRESETS['Flooded Street'],
];

if (!in_array($old['severity'], SEVERITY_LEVELS, true)) $old['severity'] = 'Warning';
if (!in_array($old['road_status'], ROAD_STATUSES, true)) $old['road_status'] = 'Heavy Vehicles Only';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($old) as $field) {
        $old[$field] = trim((string)($_POST[$field] ?? $old[$field]));
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors['form'] = 'Session token expired. Please try again.';
    }
    if (mb_strlen($old['title']) < 5 || mb_strlen($old['title']) > 150) {
        $errors['title'] = 'Headline must be 5 to 150 characters.';
    }
    if ($old['district'] === '' || mb_strlen($old['district']) > 80) {
        $errors['district'] = 'Enter the affected district or town.';
    }
    if ($old['state'] === '' || mb_strlen($old['state']) > 60) {
        $errors['state'] = 'Enter the Malaysian state.';
    }
    if (!in_array($old['severity'], SEVERITY_LEVELS, true)) {
        $errors['severity'] = 'Select a valid severity level.';
    }
    $depth = filter_var($old['water_depth_cm'], FILTER_VALIDATE_INT);
    if ($depth === false || $depth < 0 || $depth > 500) {
        $errors['water_depth_cm'] = 'Water depth must be between 0 and 500 cm.';
    }
    if (!in_array($old['road_status'], ROAD_STATUSES, true)) {
        $errors['road_status'] = 'Select a valid road condition.';
    }
    if (mb_strlen($old['pps_shelter']) > 140) {
        $errors['pps_shelter'] = 'PPS shelter name must be 140 characters or fewer.';
    }
    if (mb_strlen($old['description']) < 12 || mb_strlen($old['description']) > 1200) {
        $errors['description'] = 'Provide a clear situation update (12–1200 characters).';
    }
    if ($old['image_url'] === '' || mb_strlen($old['image_url']) > 500 || !filter_var($old['image_url'], FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $old['image_url'])) {
        $errors['image_url'] = 'Provide a valid http(s) photo URL (max 500 chars) or choose a preset below.';
    }

    // Duplicate check on both create and edit
    if (empty($errors)) {
        try {
            if ($isEdit) {
                $dup = $pdo->prepare('SELECT id FROM flood_reports WHERE LOWER(title) = LOWER(?) AND LOWER(district) = LOWER(?) AND id <> ? LIMIT 1');
                $dup->execute([$old['title'], $old['district'], $editId]);
            } else {
                $dup = $pdo->prepare('SELECT id FROM flood_reports WHERE LOWER(title) = LOWER(?) AND LOWER(district) = LOWER(?) LIMIT 1');
                $dup->execute([$old['title'], $old['district']]);
            }
            if ($dup->fetch()) {
                $errors['title'] = 'A report with this title already exists for ' . $old['district'] . '.';
            }
        } catch (Throwable $e) {
            $errors['form'] = 'Could not verify duplicate records right now. Please try again.';
        }
    }

    if (empty($errors)) {
        try {
            if ($isEdit) {
                $upd = $pdo->prepare(
                    'UPDATE flood_reports
                     SET title = ?, district = ?, state = ?, severity = ?, water_depth_cm = ?,
                         road_status = ?, pps_shelter = ?, description = ?, image_url = ?
                     WHERE id = ?'
                );
                $upd->execute([
                    $old['title'], $old['district'], $old['state'], $old['severity'], $depth,
                    $old['road_status'], $old['pps_shelter'] !== '' ? $old['pps_shelter'] : null,
                    $old['description'], $old['image_url'], $editId
                ]);
                set_flash('success', 'Flood report updated.');
                header('Location: report_detail.php?id=' . $editId);
                exit;
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO flood_reports (user_id, title, district, state, severity, water_depth_cm, road_status, pps_shelter, description, image_url, verified)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    (int)$user['id'], $old['title'], $old['district'], $old['state'], $old['severity'], $depth,
                    $old['road_status'], $old['pps_shelter'] !== '' ? $old['pps_shelter'] : null,
                    $old['description'], $old['image_url'], is_admin() ? 1 : 0
                ]);
                $newId = (int)$pdo->lastInsertId();
                set_flash('success', 'Flood report published to the live feed.');
                header('Location: report_detail.php?id=' . $newId);
                exit;
            }
        } catch (Throwable $e) {
            $errors['form'] = 'Failed to save flood report. Please verify your input and try again.';
        }
    }
}

$pageTitle = $isEdit ? 'Edit Flood Report' : 'Report Flood';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="mb-3">
                <a href="<?= $isEdit ? 'report_detail.php?id=' . (int)$editId : 'index.php' ?>" class="back-link">
                    <i class="bi bi-arrow-left me-1"></i>Back
                </a>
            </div>

            <div class="surface-card p-4 p-md-5 reveal-up">
                <h1 class="h3 fw-bold mb-1"><?= $isEdit ? 'Update Flood Report' : 'Submit a Ground Flood Report' ?></h1>
                <p class="text-muted small mb-4">Share accurate water depth and road passability to warn nearby drivers and residents.</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="POST" action="report_form.php<?= $isEdit ? '?id=' . (int)$editId : '' ?>" class="needs-validation" data-validate="report" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                    <?php endif; ?>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="title" class="form-label small fw-semibold">Location / Incident Headline</label>
                            <input type="text" class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>"
                                   id="title" name="title" value="<?= e($old['title']) ?>"
                                   minlength="5" maxlength="150" placeholder="e.g. Jalan Gambang KM 25 Flash Flood" required>
                            <div class="invalid-feedback"><?= e($errors['title'] ?? 'Enter a clear headline (min 5 chars).') ?></div>
                        </div>

                        <div class="col-sm-6">
                            <label for="district" class="form-label small fw-semibold">District / Town</label>
                            <input type="text" class="form-control <?= isset($errors['district']) ? 'is-invalid' : '' ?>"
                                   id="district" name="district" value="<?= e($old['district']) ?>" maxlength="80" list="distOpts" required>
                            <datalist id="distOpts">
                                <?php foreach (array_keys(MONITORED_DISTRICTS) as $d): ?>
                                    <option value="<?= e($d) ?>">
                                <?php endforeach; ?>
                            </datalist>
                            <div class="invalid-feedback"><?= e($errors['district'] ?? 'Enter district.') ?></div>
                        </div>

                        <div class="col-sm-6">
                            <label for="state" class="form-label small fw-semibold">State</label>
                            <input type="text" class="form-control <?= isset($errors['state']) ? 'is-invalid' : '' ?>"
                                   id="state" name="state" value="<?= e($old['state']) ?>" maxlength="60" placeholder="e.g. Pahang" required>
                            <div class="invalid-feedback"><?= e($errors['state'] ?? 'Enter state.') ?></div>
                        </div>

                        <div class="col-sm-4">
                            <label for="severity" class="form-label small fw-semibold">Severity Level</label>
                            <select class="form-select <?= isset($errors['severity']) ? 'is-invalid' : '' ?>" id="severity" name="severity" required>
                                <?php foreach (SEVERITY_LEVELS as $lvl): ?>
                                    <option value="<?= e($lvl) ?>" <?= $old['severity'] === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"><?= e($errors['severity'] ?? 'Select a valid severity level.') ?></div>
                        </div>

                        <div class="col-sm-4">
                            <label for="water_depth_cm" class="form-label small fw-semibold">Est. Water Depth (cm)</label>
                            <input type="number" class="form-control <?= isset($errors['water_depth_cm']) ? 'is-invalid' : '' ?>"
                                   id="water_depth_cm" name="water_depth_cm" min="0" max="500"
                                   value="<?= e($old['water_depth_cm']) ?>" required>
                            <div class="invalid-feedback"><?= e($errors['water_depth_cm'] ?? '0–500 cm.') ?></div>
                        </div>

                        <div class="col-sm-4">
                            <label for="road_status" class="form-label small fw-semibold">Road Status</label>
                            <select class="form-select <?= isset($errors['road_status']) ? 'is-invalid' : '' ?>" id="road_status" name="road_status" required>
                                <?php foreach (ROAD_STATUSES as $rs): ?>
                                    <option value="<?= e($rs) ?>" <?= $old['road_status'] === $rs ? 'selected' : '' ?>><?= e($rs) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"><?= e($errors['road_status'] ?? 'Select a valid road condition.') ?></div>
                        </div>

                        <div class="col-12">
                            <label for="pps_shelter" class="form-label small fw-semibold">Nearest PPS Shelter <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" class="form-control <?= isset($errors['pps_shelter']) ? 'is-invalid' : '' ?>" id="pps_shelter" name="pps_shelter"
                                   maxlength="140" value="<?= e($old['pps_shelter']) ?>" placeholder="e.g. Dewan Sukpa / SK Sungai Isap">
                            <div class="invalid-feedback"><?= e($errors['pps_shelter'] ?? 'Max 140 characters.') ?></div>
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label small fw-semibold">Situation Update</label>
                            <textarea class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                                      id="description" name="description" rows="3" minlength="12" maxlength="1200"
                                      placeholder="Describe current water trend, alternative routes, or rescue activity..." required><?= e($old['description']) ?></textarea>
                            <div class="invalid-feedback"><?= e($errors['description'] ?? 'Provide at least 12 characters.') ?></div>
                        </div>

                        <div class="col-12">
                            <label for="image_url" class="form-label small fw-semibold">Photo URL <span class="text-muted fw-normal">(or pick a scene below)</span></label>
                            <input type="url" class="form-control <?= isset($errors['image_url']) ? 'is-invalid' : '' ?>"
                                   id="image_url" name="image_url" maxlength="500" value="<?= e($old['image_url']) ?>" required>
                            <div class="invalid-feedback"><?= e($errors['image_url'] ?? 'Enter a valid image URL.') ?></div>

                            <div class="photo-preset-grid mt-2">
                                <?php foreach (FLOOD_PHOTO_PRESETS as $label => $url): ?>
                                    <button type="button" class="photo-preset-btn <?= $old['image_url'] === $url ? 'selected' : '' ?>"
                                            data-url="<?= e($url) ?>" title="<?= e($label) ?>">
                                        <img src="<?= e($url) ?>" alt="<?= e($label) ?>" loading="lazy">
                                        <span><?= e($label) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= $isEdit ? 'report_detail.php?id=' . (int)$editId : 'index.php' ?>" class="btn btn-light border px-4">Cancel</a>
                        <button type="submit" class="btn btn-civic px-4 fw-semibold">
                            <?= $isEdit ? 'Save Changes' : 'Publish Report' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
