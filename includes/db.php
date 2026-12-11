<?php
/**
 * Database Connection Helper (PDO with Prepared Statements)
 */

require_once __DIR__ . '/../config.php';

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = app_config('db_host', '127.0.0.1');
    $port = app_config('db_port', '3306');
    $name = app_config('db_name', 'banjirwatch');
    $user = app_config('db_user', 'root');
    $pass = app_config('db_pass', '');

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'Database connection unavailable. Verify MySQL is running and database/banjirwatch.sql is imported.',
            ]);
            exit;
        }
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:560px;margin:60px auto;padding:28px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;">'
            . '<h2 style="margin-top:0;color:#0B4F6C;">Database Setup Needed</h2>'
            . '<p style="color:#475569;">Start Apache &amp; MySQL in XAMPP and import <code>database/banjirwatch.sql</code> in phpMyAdmin.</p>'
            . '</div>'
        );
    }
}
