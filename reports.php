<?php
require_once __DIR__ . '/includes/auth.php';

$q        = trim((string)($_GET['q'] ?? ''));
$district = trim((string)($_GET['district'] ?? ''));
$severity = trim((string)($_GET['severity'] ?? ''));
$road     = trim((string)($_GET['road'] ?? ''));
$verified = trim((string)($_GET['verified'] ?? ''));
$sort     = trim((string)($_GET['sort'] ?? 'newest'));

if ($severity !== '' && !in_array($severity, SEVERITY_LEVELS, true)) $severity = '';
if ($road !== '' && !in_array($road, ROAD_STATUSES, true)) $road = '';
if ($verified !== '' && !in_array($verified, ['1', '0'], true)) $verified = '';
if (!in_array($sort, ['newest', 'severity', 'depth'], true)) $sort = 'newest';

$reports = [];
$stats = ['critical_count' => 0, 'active_count' => 0, 'total_reports' => 0];
$districtOptions = array_keys(MONITORED_DISTRICTS);
$loadError = '';

try {
    $pdo = get_db();

    // Merge monitored districts with any user-submitted districts in MySQL so all reports are filterable
    $dbDistricts = $pdo->query("SELECT DISTINCT district FROM flood_reports WHERE district <> '' ORDER BY district ASC")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($dbDistricts as $d) {
        $dClean = trim((string)$d);
        if ($dClean === '') continue;
        $exists = false;
        foreach ($districtOptions as $opt) {
            if (strcasecmp($opt, $dClean) === 0) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $districtOptions[] = $dClean;
        }
    }
    natcasesort($districtOptions);

    $where = [];
    $params = [];

    if ($q !== '') {
        $where[] = '(r.title LIKE ? OR r.description LIKE ? OR r.district LIKE ? OR r.state LIKE ? OR r.pps_shelter LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($district !== '') {
        $where[] = 'LOWER(r.district) LIKE LOWER(?)';
        $params[] = '%' . $district . '%';
    }
    if ($severity !== '') {
        $where[] = 'r.severity = ?';
        $params[] = $severity;
    }
    if ($road !== '') {
        $where[] = 'r.road_status = ?';
        $params[] = $road;
    }
    if ($verified !== '') {
        $where[] = 'r.verified = ?';
        $params[] = (int)$verified;
    }

    $orderBy = match ($sort) {
        'depth'    => 'r.water_depth_cm DESC, r.created_at DESC',
        'severity' => "FIELD(r.severity, 'Critical', 'Warning', 'Watch', 'Cleared'), r.water_depth_cm DESC",
        default    => 'r.created_at DESC',
    };

    $sql = 'SELECT r.*, u.full_name AS reporter_name
            FROM flood_reports r
            JOIN users u ON u.id = r.user_id';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $orderBy;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reports = $stmt->fetchAll();

    $statsRow = $pdo->query("
        SELECT
            SUM(CASE WHEN severity = 'Critical' THEN 1 ELSE 0 END) AS critical_count,
            SUM(CASE WHEN severity IN ('Critical','Warning') THEN 1 ELSE 0 END) AS active_count,
            COUNT(*) AS total_reports
        FROM flood_reports
    ")->fetch();
    if (is_array($statsRow)) {
        $stats = $statsRow;
    }
} catch (Throwable $e) {
    $loadError = 'Unable to retrieve community flood reports right now. Please try again shortly.';
}

$pageTitle = 'Community Ground Reports';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5" id="reports-section">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <a href="index.php" class="back-link d-inline-block mb-2"><i class="bi bi-arrow-left me-1"></i>Back to Live Malaysia Map</a>
            <h1 class="h3 fw-bold mb-1">Community Ground Flood Reports</h1>
            <p class="text-muted small mb-0">
                <span id="resultsCounter">Showing <?= count($reports) ?> <?= count($reports) === 1 ? 'report' : 'reports' ?></span>
                &middot; <strong class="text-danger"><?= (int)($stats['critical_count'] ?? 0) ?></strong> critical
                &middot; <strong><?= (int)($stats['active_count'] ?? 0) ?></strong> active
            </p>
        </div>
        <a href="<?= is_logged_in() ? 'report_form.php' : 'login.php?next=report_form.php' ?>" class="btn btn-report-cta btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Submit Ground Report
        </a>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($loadError) ?>
        </div>
    <?php endif; ?>

    <!-- Search, Filter & Severity Tab Strip -->
    <form method="GET" action="reports.php" id="filterForm" class="ops-filter-strip p-3 mb-4">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control border-start-0 shadow-none" id="filterQ" name="q"
                           value="<?= e($q) ?>" placeholder="Search road, town, PPS shelter...">
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <select class="form-select form-select-sm" id="filterDistrict" name="district" aria-label="Filter by district">
                    <option value="">All Districts</option>
                    <?php foreach ($districtOptions as $dist): ?>
                        <option value="<?= e($dist) ?>" <?= strcasecmp($district, $dist) === 0 ? 'selected' : '' ?>><?= e($dist) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <select class="form-select form-select-sm" id="filterRoad" name="road" aria-label="Filter by road status">
                    <option value="">All Roads</option>
                    <?php foreach (ROAD_STATUSES as $rs): ?>
                        <option value="<?= e($rs) ?>" <?= $road === $rs ? 'selected' : '' ?>><?= e($rs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <select class="form-select form-select-sm" id="filterVerified" name="verified" aria-label="Filter by verification status">
                    <option value="">All Status</option>
                    <option value="1" <?= $verified === '1' ? 'selected' : '' ?>>Verified Only</option>
                    <option value="0" <?= $verified === '0' ? 'selected' : '' ?>>Pending Review</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <select class="form-select form-select-sm" id="filterSort" name="sort" aria-label="Sort reports">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                    <option value="severity" <?= $sort === 'severity' ? 'selected' : '' ?>>Severity</option>
                    <option value="depth" <?= $sort === 'depth' ? 'selected' : '' ?>>Depth</option>
                </select>
            </div>
            <div class="col-12 col-lg-auto d-flex gap-1">
                <button type="submit" class="btn btn-civic btn-sm flex-grow-1 px-3">Filter</button>
                <button type="button" class="btn btn-light border btn-sm" id="resetFiltersBtn" title="Reset filters"><i class="bi bi-x-lg"></i></button>
            </div>
        </div>
        <input type="hidden" id="filterSeverity" name="severity" value="<?= e($severity) ?>">

        <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top" id="severityPills">
            <button type="button" class="sev-tab <?= $severity === '' ? 'active' : '' ?>" data-severity="">All Levels</button>
            <?php foreach (SEVERITY_LEVELS as $lvl): ?>
                <button type="button" class="sev-tab <?= $severity === $lvl ? 'active' : '' ?>" data-severity="<?= e($lvl) ?>"><?= e($lvl) ?></button>
            <?php endforeach; ?>
        </div>
    </form>

    <div class="alert alert-warning border-0 shadow-sm mb-3 small" id="reportsErrorAlert" role="alert" hidden></div>

    <!-- Horizontal 2-Column Split-Media Report Cards -->
    <div class="row g-3" id="reportsGrid">
        <?php if (empty($reports)): ?>
            <div class="col-12">
                <div class="empty-state text-center py-5">
                    <h5 class="fw-bold mb-1">No matching flood reports</h5>
                    <p class="text-muted small mb-3">Reset filters to see all Malaysia ground reports.</p>
                    <a href="reports.php" class="btn btn-civic-outline btn-sm">Show All Reports</a>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($reports as $rep):
                $depthPct = min(100, max(6, (int)$rep['water_depth_cm']));
            ?>
            <div class="col-lg-6">
                <article class="split-report-card h-100" data-report-id="<?= (int)$rep['id'] ?>">
                    <a href="report_detail.php?id=<?= (int)$rep['id'] ?>" class="split-media">
                        <img src="<?= e($rep['image_url']) ?>" alt="<?= e($rep['title']) ?>" loading="lazy"
                             onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=800&q=80'">
                        <span class="<?= severity_badge_class($rep['severity']) ?> split-sev"><?= e($rep['severity']) ?></span>
                    </a>
                    <div class="split-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="small fw-semibold text-civic">
                                <?= e($rep['district']) ?>, <?= e($rep['state']) ?>
                                <?php if (!empty($rep['verified'])): ?>
                                    <span class="ms-1 text-success" title="Verified by NGO Coordinator"><i class="bi bi-patch-check-fill"></i></span>
                                <?php else: ?>
                                    <span class="ms-1 text-muted fw-normal" style="font-size:11px;">(Pending)</span>
                                <?php endif; ?>
                            </span>
                            <span class="mono small fw-bold"><?= (int)$rep['water_depth_cm'] ?> cm</span>
                        </div>
                        <h3 class="split-title mb-1">
                            <a href="report_detail.php?id=<?= (int)$rep['id'] ?>"><?= e($rep['title']) ?></a>
                        </h3>
                        <p class="split-desc small text-muted mb-2"><?= e($rep['description']) ?></p>

                        <div class="depth-meter mb-2" title="Estimated water depth: <?= (int)$rep['water_depth_cm'] ?> cm">
                            <div class="depth-fill depth-<?= strtolower(e($rep['severity'])) ?>" style="width: <?= $depthPct ?>%;"></div>
                        </div>

                        <div class="mt-auto d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                            <span class="road-chip"><i class="bi bi-signpost-split me-1"></i><?= e($rep['road_status']) ?></span>
                            <a href="report_detail.php?id=<?= (int)$rep['id'] ?>" class="split-link">
                                Details &amp; Relief <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </article>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
