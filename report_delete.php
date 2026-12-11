<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('danger', 'Invalid security token.');
    header('Location: index.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$returnTo = ($_POST['return_to'] ?? '') === 'admin' && is_admin() ? 'admin.php' : 'my_activity.php';

if (!$id) {
    set_flash('warning', 'Invalid report ID.');
    header('Location: ' . $returnTo);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT id, user_id, title FROM flood_reports WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$rep = $stmt->fetch();

if (!$rep) {
    set_flash('warning', 'Report already removed.');
    header('Location: ' . $returnTo);
    exit;
}

$user = current_user();
if (!is_admin() && (int)$rep['user_id'] !== (int)$user['id']) {
    set_flash('danger', 'You can only delete your own reports.');
    header('Location: index.php');
    exit;
}

$pdo->prepare('DELETE FROM flood_reports WHERE id = ?')->execute([$id]);
set_flash('success', 'Deleted flood report "' . $rep['title'] . '".');
header('Location: ' . $returnTo);
exit;
