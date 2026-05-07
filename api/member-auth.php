<?php
/**
 * MEMBER AUTH HELPER
 *
 * Auth member ada 2 cara:
 *   1. SESSION (primary): user login via /member/login.html dengan WA + email,
 *      lalu PHP session menyimpan member_id selama 30 hari.
 *   2. TOKEN URL (backward compat): /member/?t=TOKEN — token dari admin verify LUNAS.
 *      Saat dibuka, otomatis create session.
 *
 * Dipakai di endpoint member-* untuk gate access.
 */

require_once __DIR__ . '/helpers.php';

// =====================================================
// SESSION SETUP (SHARED dgn admin — cookie name sama)
// =====================================================
// Pakai cookie name PEBISNIS_SES (sama dengan admin-auth.php).
// Member pakai $_SESSION['member_*'], admin pakai $_SESSION['admin_*'].
// Bisa coexist: 1 user login admin + member di tab beda.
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

/**
 * Ambil token dari request (URL / POST / header).
 */
function get_member_token(): string {
    $t = $_GET['t'] ?? $_POST['t'] ?? '';
    if (!$t) {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) $t = $m[1];
    }
    return clean((string) $t);
}

/**
 * Lookup member berdasarkan ID.
 */
function get_member_by_id(int $id): ?array {
    $stmt = db()->prepare(
        "SELECT
            m.id              AS member_id,
            m.token,
            m.affiliate_kode,
            m.paket           AS member_paket,
            m.aktif,
            m.last_login,
            m.created_at      AS member_created,
            p.id              AS pendaftar_id,
            p.nama,
            p.no_wa,
            p.email,
            p.kota,
            p.kode_unik
         FROM member m
         JOIN pendaftar p ON p.id = m.pendaftar_id
         WHERE m.id = ? AND m.aktif = 1
         LIMIT 1"
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Lookup member berdasarkan token URL.
 */
function get_member_by_token(string $token): ?array {
    if (strlen($token) < 32) return null;

    $stmt = db()->prepare(
        "SELECT
            m.id              AS member_id,
            m.token,
            m.affiliate_kode,
            m.paket           AS member_paket,
            m.aktif,
            m.last_login,
            m.created_at      AS member_created,
            p.id              AS pendaftar_id,
            p.nama,
            p.no_wa,
            p.email,
            p.kota,
            p.kode_unik
         FROM member m
         JOIN pendaftar p ON p.id = m.pendaftar_id
         WHERE m.token = ? AND m.aktif = 1
         LIMIT 1"
    );
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}

/**
 * Normalize nama untuk perbandingan login (lowercase, single-space, trim).
 * Biar typo case ("VINI" vs "vini") atau extra spaces nggak block login.
 */
function normalize_nama(string $nama): string {
    $n = strtolower(trim($nama));
    $n = preg_replace('/\s+/', ' ', $n);
    return $n;
}

/**
 * Lookup member berdasarkan nama + email + no WA (3-field login).
 * Semua harus match (case-insensitive untuk nama & email).
 * Member harus aktif & pendaftar status LUNAS.
 */
function get_member_by_login_data(string $nama, string $email, string $no_wa): ?array {
    $nama_norm  = normalize_nama($nama);
    $email_norm = strtolower(trim($email));
    $wa_norm    = normalize_wa($no_wa);

    $stmt = db()->prepare(
        "SELECT
            m.id              AS member_id,
            m.token,
            m.affiliate_kode,
            m.paket           AS member_paket,
            m.aktif,
            m.last_login,
            m.created_at      AS member_created,
            p.id              AS pendaftar_id,
            p.nama,
            p.no_wa,
            p.email,
            p.kota,
            p.kode_unik
         FROM member m
         JOIN pendaftar p ON p.id = m.pendaftar_id
         WHERE p.no_wa = ?
           AND LOWER(p.email) = ?
           AND LOWER(TRIM(p.nama)) = ?
           AND m.aktif = 1
           AND p.status = 'LUNAS'
         LIMIT 1"
    );
    $stmt->execute([$wa_norm, $email_norm, $nama_norm]);
    return $stmt->fetch() ?: null;
}

/**
 * Set session member.
 */
function set_member_session(int $member_id): void {
    session_regenerate_id(true);
    $_SESSION['member_id']          = $member_id;
    $_SESSION['member_last_active'] = time();
}

/**
 * Get member dari session, atau null.
 */
function get_member_from_session(): ?array {
    if (empty($_SESSION['member_id'])) return null;
    return get_member_by_id((int) $_SESSION['member_id']);
}

/**
 * Logout member: hapus key member_* dari session.
 * Admin session tetap aktif (kalau ada).
 */
function member_logout(): void {
    foreach (array_keys($_SESSION) as $k) {
        if (strpos($k, 'member_') === 0) unset($_SESSION[$k]);
    }
    if (empty($_SESSION['admin_id'])) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}

/**
 * Update last_login untuk member.
 */
function touch_member_login(int $member_id): void {
    try {
        $stmt = db()->prepare('UPDATE member SET last_login = NOW() WHERE id = ?');
        $stmt->execute([$member_id]);
    } catch (PDOException $e) {
        error_log('[MEMBER LOGIN ERROR] ' . $e->getMessage());
    }
}

/**
 * Resolve member dari berbagai sumber auth.
 * Order: member session → token URL → admin session (preview mode).
 * Return member array atau null.
 */
function resolve_member(): ?array {
    // 1. Member session
    $m = get_member_from_session();
    if ($m) return $m;

    // 2. Token URL (one-click magic link)
    $token = get_member_token();
    if ($token) {
        $m = get_member_by_token($token);
        if ($m) {
            set_member_session((int) $m['member_id']);
            touch_member_login((int) $m['member_id']);
            return $m;
        }
    }

    // 3. Admin session — admin preview mode
    if (!empty($_SESSION['admin_id'])) {
        return [
            'member_id'        => 0,
            'pendaftar_id'     => 0,
            'nama'             => $_SESSION['admin_nama'] ?: $_SESSION['admin_username'],
            'no_wa'            => '',
            'email'            => '',
            'kota'             => '',
            'kode_unik'        => 'ADMIN-PREVIEW',
            'token'            => '',
            'affiliate_kode'   => 'ADMIN_PREVIEW',
            'member_paket'     => 'VIP', // admin preview lihat semua VIP features
            'aktif'            => 1,
            'last_login'       => date('Y-m-d H:i:s'),
            'member_created'   => date('Y-m-d H:i:s'),
            'is_admin_preview' => true,
            'admin_id'         => (int) $_SESSION['admin_id'],
            'admin_username'   => $_SESSION['admin_username'] ?? '',
            'admin_role'       => $_SESSION['admin_role'] ?? 'SUPER',
        ];
    }

    return null;
}

/**
 * Guard: pastikan request authenticated.
 * Return member array atau exit dengan 401.
 */
function require_member(): array {
    $member = resolve_member();
    if (!$member) {
        json_error('Belum login atau session habis', 401, ['redirect' => '/member/login.html']);
    }
    return $member;
}
