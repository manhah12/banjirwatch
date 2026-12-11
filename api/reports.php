<?php
/**
 * Live AJAX Search, Filter & Sort API for Flood Reports (Prepared Statements)
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

try {
    $pdo = get_db();

    $q        = trim((string)($_GET['q'] ?? ''));
    $district = trim((string)($_GET['district'] ?? ''));
    $severity = trim((string)($_GET['severity'] ?? ''));
    $road     = trim((string)($_GET['road'] ?? ''));
    $sort     = trim((string)($_GET['sort'] ?? 'newest'));

    if ($severity !== '' && !in_array($severity, SEVERITY_LEVELS, true)) $severity = '';
    if ($road !== '' && !in_array($road, ROAD_STATUSES, true)) $road = '';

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

    $orderBy = match ($sort) {
        'depth'    => 'r.water_depth_cm DESC, r.created_at DESC',
        'severity' => "FIELD(r.severity, 'Critical', 'Warning', 'Watch', 'Cleared'), r.water_depth_cm DESC",
        default    => 'r.created_at DESC',
    };

    $sql = 'SELECT r.id, r.title, r.district, r.state, r.severity, r.water_depth_cm, r.road_status,
                   r.pps_shelter, r.description, r.image_url, r.verified, u.full_name AS reporter_name
            FROM flood_reports r
            JOIN users u ON u.id = r.user_id';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $orderBy;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    echo json_encode([
        'ok'      => true,
        'count'   => count($rows),
        'reports' => $rows,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not load flood reports.']);
}
