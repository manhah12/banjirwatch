<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$pdo = get_db();
$id = (int)($_GET['id'] ?? 0);
$old = ['name' => '', 'district' => '', 'capacity' => '', 'status' => 'Open', 'latitude' => '', 'longitude' => ''];
$statuses = ['Open', 'Full', 'Closed'];
$errors = [];

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM pps_shelters WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('warning', 'Shelter not found.');
        header('Location: shelters.php');
        exit;
    }
    $old = array_intersect_key($row, $old);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $value) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) $errors[] = 'Invalid security token. Please try again.';
    if (strlen($old['name']) < 3 || strlen($old['name']) > 140) $errors[] = 'Name must be 3 to 140 characters.';
    if ($old['district'] === '' || strlen($old['district']) > 80) $errors[] = 'District is required (max 80 characters).';
    if (filter_var($old['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) === false) $errors[] = 'Capacity must be a whole number from 1 to 10000.';
    if (!in_array($old['status'], $statuses, true)) $errors[] = 'Choose a valid status.';
    if (!is_numeric($old['latitude']) || abs((float)$old['latitude']) > 90) $errors[] = 'Latitude must be between -90 and 90.';
    if (!is_numeric($old['longitude']) || abs((float)$old['longitude']) > 180) $errors[] = 'Longitude must be between -180 and 180.';

    if (!$errors) {
        $dup = $pdo->prepare('SELECT id FROM pps_shelters WHERE name = ? AND id <> ?');
        $dup->execute([$old['name'], $id]);
        if ($dup->fetch()) $errors[] = 'A shelter with this name already exists.';
    }

    if (!$errors) {
        $values = [$old['name'], $old['district'], $old['capacity'], $old['status'], $old['latitude'], $old['longitude']];
        try {
            if ($id) {
                $values[] = $id;
                $pdo->prepare('UPDATE pps_shelters SET name=?, district=?, capacity=?, status=?, latitude=?, longitude=? WHERE id=?')->execute($values);
            } else {
                $pdo->prepare('INSERT INTO pps_shelters (name, district, capacity, status, latitude, longitude) VALUES (?,?,?,?,?,?)')->execute($values);
            }
            set_flash('success', $id ? 'Shelter updated.' : 'Shelter added.');
            header('Location: shelters.php');
            exit;
        } catch (PDOException $ex) {
            $errors[] = 'Could not save the shelter. Please try again.';
        }
    }
}

$pageTitle = $id ? 'Edit Shelter' : 'Add Shelter';
require_once __DIR__ . '/includes/header.php';
$fields = [
    'name'      => ['Shelter name', 'text', 'minlength="3" maxlength="140"'],
    'district'  => ['District', 'text', 'maxlength="80"'],
    'capacity'  => ['Capacity (people)', 'number', 'min="1" max="10000" step="1"'],
    'latitude'  => ['Latitude', 'number', 'min="-90" max="90" step="any"'],
    'longitude' => ['Longitude', 'number', 'min="-180" max="180" step="any"'],
];
?>
<section class="container py-4" style="max-width:640px">
    <h1 class="h3 fw-bold mb-3"><?= e($pageTitle) ?></h1>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
    <form method="POST" id="shelterForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php foreach ($fields as $key => [$label, $type, $rules]): ?>
        <div class="mb-3">
            <label class="form-label" for="<?= $key ?>"><?= $label ?></label>
            <input class="form-control" id="<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" <?= $rules ?> required value="<?= e((string)$old[$key]) ?>">
            <div class="invalid-feedback">Please enter a valid <?= strtolower($label) ?>.</div>
        </div>
        <?php endforeach; ?>
        <div class="mb-3">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <?php foreach ($statuses as $s): ?><option <?= $s === $old['status'] ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-civic">Save</button>
        <a href="shelters.php" class="btn btn-light border">Cancel</a>
    </form>
</section>
<script>
// Client-side validation (Bootstrap styles)
document.getElementById('shelterForm').addEventListener('submit', function (event) {
    if (!this.checkValidity()) event.preventDefault();
    this.classList.add('was-validated');
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
