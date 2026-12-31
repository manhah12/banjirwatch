<?php
require_once __DIR__ . '/auth.php';

$pageTitle = isset($pageTitle) ? $pageTitle . ' · ' . APP_NAME : APP_NAME . ' — ' . APP_TAGLINE;
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$user = current_user();
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 Framework -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php if (!empty($includeMap)): ?>
    <!-- MapLibre GL JS (WebGL 3D Tilt & Smooth Satellite Cross-Fade) -->
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
    <?php endif; ?>
    <?php $cssV = static fn(string $p): string => $p . '?v=' . (@filemtime(__DIR__ . '/../' . $p) ?: time()); ?>
    <!-- Modular External Stylesheets -->
    <link rel="stylesheet" href="<?= e($cssV('assets/css/base.css')) ?>">
    <link rel="stylesheet" href="<?= e($cssV('assets/css/header.css')) ?>">
    <link rel="stylesheet" href="<?= e($cssV('assets/css/pages.css')) ?>">
    <?php if (!empty($includeMap)): ?>
    <link rel="stylesheet" href="<?= e($cssV('assets/css/map.css')) ?>">
    <link rel="stylesheet" href="<?= e($cssV('assets/css/powers.css')) ?>">
    <?php endif; ?>
</head>
<body data-page="<?= e($currentPage) ?>" data-logged-in="<?= $user ? '1' : '0' ?>" data-role="<?= e($user['role'] ?? 'guest') ?>" class="<?= !empty($includeMap) ? 'map-page' : '' ?>">

<!-- Masthead Navigation -->
<nav class="navbar navbar-expand-lg sticky-top masthead-nav">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="masthead-mark"><i class="bi bi-water"></i></span>
            <span class="d-flex flex-column lh-1">
                <span class="masthead-title">BanjirWatch</span>
                <span class="masthead-sub">MALAYSIA FLOOD MONITOR</span>
            </span>
        </a>

        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto ms-lg-4 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">Live Map</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">Ground Reports</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'shelters.php' ? 'active' : '' ?>" href="shelters.php">PPS Shelters</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'about.php' ? 'active' : '' ?>" href="about.php">SDG 13</a>
                </li>
                <?php if ($user): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'my_activity.php' ? 'active' : '' ?>" href="my_activity.php">My Activity</a>
                </li>
                <?php endif; ?>
                <?php if (is_admin()): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>" href="admin.php">Admin</a>
                </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                <?php if ($user): ?>
                    <a href="report_form.php" class="btn btn-report-cta btn-sm">
                        <i class="bi bi-megaphone-fill me-1"></i>Report Flood
                    </a>
                    <div class="dropdown">
                        <button class="btn btn-user-menu btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar-dot"><?= e(utf8_initial($user['full_name'] ?? 'U')) ?></span>
                            <span><?= e(explode(' ', trim((string)($user['full_name'] ?? 'User')))[0]) ?></span>
                            <?php if (is_admin()): ?><span class="role-mini">Admin</span><?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border mt-2">
                            <li class="px-3 py-2 border-bottom">
                                <div class="fw-semibold small"><?= e($user['full_name']) ?></div>
                                <div class="text-muted" style="font-size:12px;"><?= e($user['email']) ?></div>
                            </li>
                            <li><a class="dropdown-item py-2" href="my_activity.php"><i class="bi bi-clipboard-check me-2"></i>My Activity</a></li>
                            <li><a class="dropdown-item py-2" href="profile.php"><i class="bi bi-person-gear me-2"></i>My Profile</a></li>
                            <li><a class="dropdown-item py-2" href="report_form.php"><i class="bi bi-megaphone me-2"></i>Report Flood</a></li>
                            <?php if (is_admin()): ?>
                            <li><a class="dropdown-item py-2" href="admin.php"><i class="bi bi-speedometer2 me-2"></i>Admin Dashboard</a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item py-2 text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold">Sign in</a>
                    <a href="register.php" class="btn btn-civic btn-sm px-3">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<?php if ($flash):
    $flashType = in_array($flash['type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
?>
<div class="container mt-3 flash-banner-wrap">
    <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show border-0 shadow-sm mb-0" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i><?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
</div>
<?php endif; ?>

<main class="page-main">
