<?php
/**
 * Session Authentication, Role Guards, CSRF & UI Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    if (!headers_sent()) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

require_once __DIR__ . '/db.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function utf8_initial(?string $name, string $fallback = 'U'): string
{
    $clean = trim((string)$name);
    if ($clean === '') {
        return $fallback;
    }
    return strtoupper(mb_substr($clean, 0, 1));
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    return is_logged_in() && (current_user()['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please sign in to continue.');
        header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php'));
        exit;
    }
}

function require_admin(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please sign in as an administrator.');
        header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'admin.php'));
        exit;
    }
    if (!is_admin()) {
        set_flash('danger', 'Access denied. Administrator role is required.');
        header('Location: index.php');
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function login_user(array $userRow): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'        => (int)$userRow['id'],
        'full_name' => $userRow['full_name'],
        'email'     => $userRow['email'],
        'role'      => $userRow['role'] ?? 'user',
        'district'  => $userRow['district'] ?? 'Kuantan',
    ];
}

function severity_badge_class(string $severity): string
{
    return match ($severity) {
        'Critical' => 'status-pill status-critical',
        'Warning'  => 'status-pill status-warning',
        'Watch'    => 'status-pill status-watch',
        'Cleared'  => 'status-pill status-cleared',
        default    => 'status-pill',
    };
}

function aid_status_class(string $status): string
{
    return match ($status) {
        'pending'    => 'status-pill status-warning',
        'dispatched' => 'status-pill status-watch',
        'resolved'   => 'status-pill status-cleared',
        'cancelled'  => 'status-pill status-critical',
        default      => 'status-pill',
    };
}
