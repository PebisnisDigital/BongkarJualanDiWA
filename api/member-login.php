<?php
/**
 * ENDPOINT: POST /api/member-login.php
 *
 * Login member pakai 3 data dari registrasi: Nama + Email + No WA.
 * Tidak ada password — verifikasi cocok-tidaknya 3 field tsb dengan record di DB.
 *
 * Hanya member dengan status LUNAS yang bisa login.
 *
 * INPUT (POST):
 *   - nama  (string)
 *   - email (string)
 *   - no_wa (string)
 *
 * OUTPUT: { ok, member: {...} } atau { ok: false, error, fields? }
 */

require_once __DIR__ . '/member-auth.php';
if (getenv('BONGKARWA_LEGACY_MEMBER_LOGIN') !== '1') {
    json_error('Gunakan Magic Link pribadi yang diberikan admin untuk masuk.', 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

check_origin();

// Rate-limit: max 10 percobaan gagal per IP per 15 menit (anti brute force)
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if ($ip) {
    try {
        $stmt = db()->prepare(
            "SELECT COUNT(*) AS cnt FROM log_aktivitas
             WHERE aksi = 'MEMBER_LOGIN_GAGAL'
               AND ip_address = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $stmt->execute([$ip]);
        if ((int) $stmt->fetch()['cnt'] >= 10) {
            json_error('Terlalu banyak percobaan login gagal. Coba lagi 15 menit.', 429);
        }
    } catch (PDOException $e) {
        error_log('[MEMBER RATE LIMIT] ' . $e->getMessage());
    }
}

// Ambil & validasi input
$nama  = clean($_POST['nama']  ?? '');
$email = clean($_POST['email'] ?? '');
$no_wa = clean($_POST['no_wa'] ?? '');

$errors = [];
if (mb_strlen($nama) < 2)        $errors['nama']  = 'Nama wajib diisi';
if (!valid_email($email))        $errors['email'] = 'Email tidak valid';
if (!valid_wa($no_wa))            $errors['no_wa'] = 'Nomor WA tidak valid';

if (!empty($errors)) {
    json_error('Lengkapi semua data dengan benar', 400, ['fields' => $errors]);
}

// Cari member
$member = get_member_by_login_data($nama, $email, $no_wa);

if (!$member) {
    log_activity(null, 'MEMBER_LOGIN_GAGAL', null, "Nama: $nama | Email: $email | WA: " . normalize_wa($no_wa));
    json_error(
        'Data tidak cocok atau pembayaran kamu belum dikonfirmasi. Pastikan nama, email, dan WA sama persis dengan yang kamu daftarkan. Kalau yakin sudah benar, hubungi admin.',
        401
    );
}

// Login sukses → set session
set_member_session((int) $member['member_id']);
touch_member_login((int) $member['member_id']);

// Clear rate limit
if ($ip) {
    try {
        $stmt = db()->prepare(
            "DELETE FROM log_aktivitas
             WHERE aksi = 'MEMBER_LOGIN_GAGAL'
               AND ip_address = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        $stmt->execute([$ip]);
    } catch (PDOException $e) { /* ignore */ }
}

log_activity(null, 'MEMBER_LOGIN_SUKSES', (int) $member['member_id'],
    "Member: {$member['nama']} ({$member['member_paket']})");

json_ok([
    'member' => [
        'nama'           => $member['nama'],
        'paket'          => $member['member_paket'],
        'affiliate_kode' => $member['affiliate_kode'],
    ],
    'redirect' => '/member/',
]);
