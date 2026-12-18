<?php
/**
 * KONFIGURASI DATABASE & SISTEM — PEBISNIS.DIGITAL LMS
 * =====================================================
 *
 * PENTING:
 * 1. Ganti DB_PASSWORD di bawah dengan password database asli kamu
 *    (yang kamu generate saat bikin database di Hostinger).
 * 2. JANGAN PERNAH commit file ini ke Git / share publik.
 * 3. Setelah deploy, file ini hanya boleh dibaca oleh server (PHP),
 *    tidak boleh diakses langsung dari browser. Sudah diproteksi via .htaccess.
 */

// =====================================================
// DATABASE
// =====================================================
define('DB_HOST', getenv('DB_HOST') ?: '');
define('DB_PORT', (int) (getenv('DB_PORT') ?: 3306));
define('DB_NAME', getenv('DB_NAME') ?: '');
define('DB_USER', getenv('DB_USER') ?: '');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: '');

// =====================================================
// BRAND & URL
// =====================================================
define('SITE_NAME',    'PEBISNIS.DIGITAL');
define('SITE_TAGLINE', 'Rahasia Menjadi Pebisnis Digital Dibantu AI');
$publicHost = strtolower(getenv('RAILWAY_PUBLIC_DOMAIN') ?: '');
if (!preg_match('/^[a-z0-9-]+\.up\.railway\.app$/D', $publicHost)) $publicHost = 'bongkarwa.invalid';
define('SITE_URL', 'https://' . $publicHost);

// =====================================================
// PATH
// =====================================================
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', SITE_URL . '/uploads/');

// =====================================================
// SECURITY
// =====================================================
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/jpg', 'image/webp']);
define('MAX_UPLOAD_SIZE',     5 * 1024 * 1024); // 5 MB

// Daftar domain yang boleh submit form (CORS / origin check)
define('ALLOWED_ORIGINS', [
    $publicHost,
]);

// =====================================================
// TIMEZONE
// =====================================================
date_default_timezone_set('Asia/Jakarta');

// =====================================================
// ERROR REPORTING
// =====================================================
// Saat development: tampilkan error
// Saat production: log ke file, jangan tampilkan ke user
define('IS_PRODUCTION', true); // Ganti ke false kalau lagi debug

if (IS_PRODUCTION) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}
