<?php
/**
 * KONEKSI DATABASE (PDO) — PEBISNIS.DIGITAL LMS
 *
 * Pakai pattern singleton: koneksi cuma dibuat sekali per request,
 * meskipun fungsi db() dipanggil berkali-kali di file lain.
 */

require_once __DIR__ . '/config.php';

function db(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );

            $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ]);
        } catch (PDOException $e) {
            // Log error ke file, JANGAN tampilkan detail ke user (security)
            error_log('[DB CONNECT ERROR] code=' . $e->getCode());

            // Return generic error
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'Server sedang ada masalah. Coba lagi beberapa saat.',
            ]);
            exit;
        }
    }

    return $pdo;
}
