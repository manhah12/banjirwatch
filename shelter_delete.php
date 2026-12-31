<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? '') || !$id) {
    set_flash('danger', 'Invalid delete request.');
} else {
    try {
        $pdo = get_db();
        ensure_pps_shelters_table($pdo);
        $stmt = $pdo->prepare('DELETE FROM pps_shelters WHERE id = ?');
        $stmt->execute([$id]);
        set_flash($stmt->rowCount() ? 'success' : 'warning', $stmt->rowCount() ? 'Shelter deleted.' : 'Shelter already removed.');
    } catch (Throwable $ex) {
        set_flash('danger', 'Failed to delete shelter.');
    }
}
header('Location: shelters.php');
exit;
