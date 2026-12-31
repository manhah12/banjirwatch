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
        error_log('[BanjirWatch DB] ' . $e->getMessage());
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
            . '<h2 style="margin-top:0;color:#0B4F6C;">Database Connection Unavailable</h2>'
            . '<p style="color:#475569;">Ensure MySQL is running, import <code>database/banjirwatch.sql</code> (or <code>database/banjirwatch_hosting.sql</code> on shared hosting), and check your credentials in <code>config.local.php</code>.</p>'
            . '</div>'
        );
    }
}

/**
 * Ensures the pps_shelters table exists on databases initialized before PR #2.
 * Creates and seeds the table once if missing, preserving existing data otherwise.
 */
function ensure_pps_shelters_table(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $exists = $pdo->query("SHOW TABLES LIKE 'pps_shelters'")->fetchColumn();
    if ($exists !== false) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pps_shelters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(140) NOT NULL UNIQUE,
            district VARCHAR(80) NOT NULL,
            capacity INT NOT NULL,
            status ENUM('Open','Full','Closed') NOT NULL DEFAULT 'Open',
            latitude DECIMAL(9,6) NOT NULL,
            longitude DECIMAL(9,6) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pps_district (district)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        INSERT IGNORE INTO pps_shelters (name, district, capacity, status, latitude, longitude) VALUES
        ('Dewan UMPSA Gambang','Gambang',300,'Open',3.719800,103.120500),
        ('Dewan Tun Razak Temerloh','Temerloh',450,'Open',3.450600,102.417600),
        ('Dewan Konvensyen Sultan Hj Ahmad Shah','Pekan',500,'Closed',3.483600,103.399600),
        ('Dewan Berlian MPK Chukai','Kemaman',350,'Full',4.233300,103.416700)
    ");
}
