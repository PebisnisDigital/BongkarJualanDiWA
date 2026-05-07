<?php
/**
 * ADMIN AUTH HELPER — PEBISNIS.DIGITAL
 *
 * Wajib di-include di awal SETIAP endpoint admin (kecuali admin-login).
 * Fungsi:
 *  - Mulai session secure
 *  - Cek apakah admin sudah login
 *  - Kalau belum: untuk endpoint API, return 401 JSON. Untuk halaman HTML, redirect ke login.
 */

require_once __DIR__ . '/helpers.php';

// =====================================================
// SESSION SECURITY
// =====================================================
// SHARED session dengan member-auth (cookie name sama: PEBISNIS_SES).
// Tujuannya: 1 user bisa login sebagai admin DAN member bersamaan
// (admin pakai $_SESSION['admin_*'], member pakai $_SESSION['member_*']).
// Ini essential untuk fitur "admin preview member area".
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 30 * 24 * 3600, // 30 hari
        'path'     => '/',
        'domain'   => '',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('PEBISNIS_SES');
    session_start();
}

// =====================================================
// FUNCTIONS
// =====================================================

/**
 * Cek apakah admin login. Return array admin atau null.
 */
function get_admin_session(): ?array {
    if (empty($_SESSION['admin_id'])) return null;

    // Validate session timeout (4 jam idle = logout)
    $now = time();
    $last = $_SESSION['admin_last_active'] ?? 0;
    if ($now - $last > 4 * 3600) {
        admin_logout();
        return null;
    }
    $_SESSION['admin_last_active'] = $now;

    return [
        'id'       => (int) $_SESSION['admin_id'],
        'username' => $_SESSION['admin_username'] ?? '',
        'nama'     => $_SESSION['admin_nama'] ?? '',
        'role'     => $_SESSION['admin_role'] ?? 'SUPER',
    ];
}

/**
 * Set session admin (dipanggil dari admin-login.php setelah validasi password).
 */
function set_admin_session(array $admin): void {
    session_regenerate_id(true); // anti session fixation
    $_SESSION['admin_id']          = (int) $admin['id'];
    $_SESSION['admin_username']    = $admin['username'];
    $_SESSION['admin_nama']        = $admin['nama'] ?? '';
    $_SESSION['admin_role']        = $admin['role'] ?? 'SUPER';
    $_SESSION['admin_last_active'] = time();
}

/**
 * Logout admin: hapus key admin_* aja dari session.
 * Member session tetap aktif (kalau ada).
 */
function admin_logout(): void {
    foreach (array_keys($_SESSION) as $k) {
        if (strpos($k, 'admin_') === 0) unset($_SESSION[$k]);
    }
    // Kalau member juga nggak ada, destroy total
    if (empty($_SESSION['member_id'])) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}

/**
 * Guard: pastikan admin login. Kalau tidak, return 401 JSON & exit.
 * Pakai ini di endpoint API admin.
 */
function require_admin(): array {
    $admin = get_admin_session();
    if (!$admin) {
        json_error('Unauthorized — silakan login ulang', 401, ['redirect' => '/admin/login.html']);
    }
    return $admin;
}

/**
 * Rate-limit login attempts (anti brute force).
 * Cek log_aktivitas: maksimal 10 percobaan gagal dari IP yg sama dalam 15 menit.
 */
function check_login_rate_limit(): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!$ip) return;

    try {
        $stmt = db()->prepare(
            "SELECT COUNT(*) AS cnt FROM log_aktivitas
             WHERE aksi = 'LOGIN_GAGAL'
               AND ip_address = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $stmt->execute([$ip]);
        $cnt = (int) $stmt->fetch()['cnt'];

        if ($cnt >= 10) {
            json_error('Terlalu banyak percobaan login gagal. Coba lagi 15 menit.', 429);
        }
    } catch (PDOException $e) {
        error_log('[RATE LIMIT ERROR] ' . $e->getMessage());
    }
}

/**
 * Bersihkan catatan LOGIN_GAGAL untuk IP saat ini.
 * Dipanggil setelah login sukses — supaya admin yang sehabis salah ketik
 * nggak ke-block setelah login bener.
 */
function clear_login_failures_for_current_ip(): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!$ip) return;

    try {
        $stmt = db()->prepare(
            "DELETE FROM log_aktivitas
             WHERE aksi = 'LOGIN_GAGAL'
               AND ip_address = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        $stmt->execute([$ip]);
    } catch (PDOException $e) {
        error_log('[CLEAR FAIL LOG ERROR] ' . $e->getMessage());
    }
}
