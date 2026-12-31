<?php
require_once __DIR__ . '/includes/auth.php';

$q = trim((string)($_GET['q'] ?? ''));
$district = trim((string)($_GET['district'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'name'));
$sorts = ['name' => 'name ASC', 'capacity' => 'capacity DESC', 'newest' => 'created_at DESC, id DESC'];
$badge = ['Open' => 'success', 'Full' => 'warning', 'Closed' => 'secondary'];
if ($status !== '' && !isset($badge[$status])) {
    $status = '';
}
if (!isset($sorts[$sort])) {
    $sort = 'name';
}

$shelters = [];
$districts = [];
$loadError = '';

try {
    $pdo = get_db();
    ensure_pps_shelters_table($pdo);

    $sql = 'SELECT * FROM pps_shelters WHERE 1=1';
    $params = [];
    if ($q !== '') { $sql .= ' AND name LIKE ?'; $params[] = "%$q%"; }
    if ($district !== '') { $sql .= ' AND district = ?'; $params[] = $district; }
    if ($status !== '') { $sql .= ' AND status = ?'; $params[] = $status; }
    $sql .= ' ORDER BY ' . $sorts[$sort]; // whitelist only

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $shelters = $stmt->fetchAll();
    $districts = $pdo->query('SELECT DISTINCT district FROM pps_shelters ORDER BY district')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    error_log('[BanjirWatch Shelters] ' . $e->getMessage());
    $loadError = 'Unable to load PPS evacuation centres right now. Please try again shortly.';
}

// Open-Meteo API: one request for all shelters on screen (no API key needed)
$weather = [];
$weatherError = false;
if ($shelters) {
    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude'  => implode(',', array_column($shelters, 'latitude')),
        'longitude' => implode(',', array_column($shelters, 'longitude')),
        'current'   => 'temperature_2m,precipitation',
        'timezone'  => 'Asia/Kuala_Lumpur',
    ]);
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'BanjirWatchMY/1.0',
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res !== false && $code >= 200 && $code < 300) {
            $raw = $res;
        }
    }
    if ($raw === false) {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
    }
    $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (is_array($data) && empty($data['error'])) {
        // One location returns an object, several return a list
        foreach (isset($data['current']) ? [$data] : $data as $i => $row) {
            if (isset($row['current'], $shelters[$i])) {
                $weather[$shelters[$i]['id']] = $row['current'];
            }
        }
    }
    $weatherError = !$weather;
}

$pageTitle = 'PPS Shelters';
require_once __DIR__ . '/includes/header.php';
?>
<section class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 fw-bold mb-0">Evacuation Centres (PPS)</h1>
        <?php if (is_admin()): ?><a href="shelter_form.php" class="btn btn-civic btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Shelter</a><?php endif; ?>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($loadError) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4"><input name="q" class="form-control" placeholder="Search shelter name" value="<?= e($q) ?>"></div>
        <div class="col-md-3"><select name="district" class="form-select">
            <option value="">All Districts</option>
            <?php foreach ($districts as $d): ?><option value="<?= e($d) ?>" <?= $d === $district ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-2"><select name="status" class="form-select">
            <option value="">All Status</option>
            <?php foreach (array_keys($badge) as $s): ?><option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-2"><select name="sort" class="form-select">
            <?php foreach (['name' => 'Name', 'capacity' => 'Capacity', 'newest' => 'Newest'] as $k => $label): ?>
                <option value="<?= e($k) ?>" <?= $k === $sort ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="col-md-1"><button class="btn btn-civic w-100">Go</button></div>
    </form>

    <?php if ($weatherError): ?><div class="alert alert-warning">Live weather is unavailable right now. Shelter list is still shown.</div><?php endif; ?>
    <?php if (!$shelters && $loadError === ''): ?><p class="text-muted">No shelters match your search.</p><?php endif; ?>

    <div class="row g-3">
    <?php foreach ($shelters as $s): $w = $weather[$s['id']] ?? null; ?>
        <div class="col-md-6 col-lg-4"><div class="card h-100"><div class="card-body">
            <span class="badge text-bg-<?= e($badge[$s['status']] ?? 'secondary') ?> mb-2"><?= e($s['status']) ?></span>
            <h2 class="h6 fw-bold"><?= e($s['name']) ?></h2>
            <p class="small mb-1"><?= e($s['district']) ?> &middot; Capacity <?= (int)$s['capacity'] ?></p>
            <p class="small text-muted mb-0"><?= $w ? e($w['temperature_2m'] . ' °C, rain ' . $w['precipitation'] . ' mm') : 'Weather not available' ?></p>
            <?php if (is_admin()): ?>
            <div class="mt-3 d-flex gap-2">
                <a href="shelter_form.php?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#del<?= (int)$s['id'] ?>">Delete</button>
            </div>
            <?php endif; ?>
        </div></div></div>
        <?php if (is_admin()): ?>
        <div class="modal fade" id="del<?= (int)$s['id'] ?>" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
            <div class="modal-body">Delete <strong><?= e($s['name']) ?></strong>? This cannot be undone.</div>
            <form method="POST" action="shelter_delete.php" class="modal-footer">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger">Delete</button>
            </form>
        </div></div></div>
        <?php endif; ?>
    <?php endforeach; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
