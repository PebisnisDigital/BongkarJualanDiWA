<?php
/**
 * ENDPOINT: POST /api/admin-ganti-password.php
 *
 * Ganti password admin yang sedang login.
 *
 * INPUT (POST):
 *   - password_lama  (string, wajib): password sekarang (verifikasi)
 *   - password_baru  (string, wajib): password baru (min 8 karakter)
 *   - password_konf  (string, wajib): konfirmasi password baru
 *
 * OUTPUT: { ok, message } atau { ok: false, error, fields? }
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

$admin = require_admin();

$pw_lama = (string) ($_POST['password_lama'] ?? '');
$pw_baru = (string) ($_POST['password_baru'] ?? '');
$pw_konf = (string) ($_POST['password_konf'] ?? '');

$errors = [];
if ($pw_lama === '')                              $errors['password_lama'] = 'Password lama wajib diisi';
if (strlen($pw_baru) < 8)                          $errors['password_baru'] = 'Password baru minimal 8 karakter';
if ($pw_baru !== $pw_konf)                         $errors['password_konf'] = 'Konfirmasi tidak sama dengan password baru';
if ($pw_lama !== '' && $pw_lama === $pw_baru)      $errors['password_baru'] = 'Password baru tidak boleh sama dengan yang lama';

if (!empty($errors)) {
    json_error('Validasi gagal', 400, ['fields' => $errors]);
}

// Verifikasi password lama
$stmt = db()->prepare('SELECT password_hash FROM admin_users WHERE id = ? LIMIT 1');
$stmt->execute([$admin['id']]);
$row = $stmt->fetch();

if (!$row || !password_verify($pw_lama, $row['password_hash'])) {
    log_activity($admin['id'], 'GANTI_PASSWORD_GAGAL', null, 'Password lama tidak cocok');
    json_error('Password lama salah', 401, ['fields' => ['password_lama' => 'Password lama salah']]);
}

// Update password baru
$new_hash = password_hash($pw_baru, PASSWORD_DEFAULT);
$stmt = db()->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?');
$stmt->execute([$new_hash, $admin['id']]);

log_activity($admin['id'], 'GANTI_PASSWORD_SUKSES', null, "Admin {$admin['username']} ganti password");

json_ok([
    'message' => 'Password berhasil diganti. Lain kali login, pakai password baru.',
]);
