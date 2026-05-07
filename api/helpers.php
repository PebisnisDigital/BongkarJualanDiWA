<?php
/**
 * HELPER FUNCTIONS — PEBISNIS.DIGITAL LMS
 *
 * Kumpulan fungsi utilitas yang dipakai di banyak endpoint:
 * - Validasi input (WA, email, nama)
 * - Generate kode unik
 * - Ambil setting dari DB
 * - JSON response wrapper
 * - Logging audit trail
 */

require_once __DIR__ . '/db.php';

// =====================================================
// SANITIZATION
// =====================================================

/**
 * Bersihkan input string: trim whitespace, hapus tag HTML.
 */
function clean(?string $val): string {
    return trim(strip_tags((string)$val));
}

// =====================================================
// VALIDATION
// =====================================================

/**
 * Cek format nomor WA Indonesia.
 * Valid: 08xxxxxxxxx, 628xxxxxxxxx, +628xxxxxxxxx
 * Panjang total: 10–15 digit
 */
function valid_wa(string $wa): bool {
    $wa = preg_replace('/\D/', '', $wa);
    return (bool) preg_match('/^(08\d{8,12}|628\d{8,12})$/', $wa);
}

/**
 * Normalisasi WA ke format 628xxx (tanpa + atau 0 di depan).
 */
function normalize_wa(string $wa): string {
    $wa = preg_replace('/\D/', '', $wa);
    if (str_starts_with($wa, '08')) return '62' . substr($wa, 1);
    if (str_starts_with($wa, '8'))  return '62' . $wa;
    return $wa;
}

/**
 * Validasi email standar.
 */
function valid_email(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// =====================================================
// KODE UNIK GENERATOR
// =====================================================

/**
 * Generate kode unik pendaftar.
 * Format: PD + YYYYMMDD + 4 hex random
 * Contoh: PD202605021A2B
 */
function generate_kode_unik(): string {
    return 'PD' . date('Ymd') . strtoupper(bin2hex(random_bytes(2)));
}

/**
 * Generate token member (akses ke halaman member).
 * 64 hex chars = 256 bit entropy = aman dari brute force.
 */
function generate_token(): string {
    return bin2hex(random_bytes(32));
}

/**
 * Generate kode affiliate dari nama member + ID.
 * Contoh: "Vini Anggraini" + ID 5 → "VINI005"
 */
function generate_affiliate_kode(string $nama, int $id): string {
    $first = strtoupper(preg_replace('/[^A-Za-z]/', '', explode(' ', $nama)[0]));
    $first = substr($first, 0, 6);
    if (strlen($first) < 3) $first = str_pad($first, 3, 'X');
    return $first . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
}

// =====================================================
// NOMINAL DENGAN KODE UNIK
// =====================================================

/**
 * Tambahkan 3 digit terakhir ID pendaftar ke harga, biar kita bisa
 * verifikasi pembayaran dengan mudah.
 * Contoh: harga 297000 + ID 43 → 297043
 */
function nominal_with_kode(int $base_price, int $pendaftar_id): int {
    return $base_price + ($pendaftar_id % 1000);
}

// =====================================================
// SETTING (dari tabel `setting`)
// =====================================================

/**
 * Ambil 1 nilai setting berdasarkan key.
 */
function get_setting(string $key, $default = null) {
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];

    $stmt = db()->prepare('SELECT nilai FROM setting WHERE kunci = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    $cache[$key] = $row ? $row['nilai'] : $default;
    return $cache[$key];
}

// =====================================================
// JSON RESPONSE
// =====================================================

function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = []): void {
    json_response(array_merge(['ok' => true], $data));
}

function json_error(string $message, int $code = 400, array $extra = []): void {
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $code);
}

// =====================================================
// AUDIT LOG
// =====================================================

/**
 * Catat aksi penting ke tabel log_aktivitas.
 */
function log_activity(?int $admin_id, string $aksi, ?int $target_id = null, string $detail = ''): void {
    try {
        $stmt = db()->prepare(
            'INSERT INTO log_aktivitas (admin_id, aksi, target_id, detail, ip_address)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $admin_id,
            $aksi,
            $target_id,
            $detail,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (PDOException $e) {
        // Log gagal dicatat — tapi jangan fail request hanya karena ini
        error_log('[LOG ACTIVITY ERROR] ' . $e->getMessage());
    }
}

// =====================================================
// ORIGIN CHECK (anti CSRF sederhana)
// =====================================================

/**
 * Cek apakah request datang dari domain kita sendiri.
 * Kalau dari domain lain, tolak.
 */
function check_origin(): void {
    $origin  = parse_url($_SERVER['HTTP_ORIGIN']  ?? '', PHP_URL_HOST);
    $referer = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
    $host    = $origin ?: $referer;

    if (!$host) return; // Beberapa browser nggak kirim header ini — skip

    if (!in_array($host, ALLOWED_ORIGINS, true)) {
        json_error('Origin tidak diizinkan', 403);
    }
}
