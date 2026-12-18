<?php
/**
 * ENDPOINT: POST /api/admin-login.php
 *
 * Validate username + password, set session.
 *
 * INPUT (POST): username, password
 * OUTPUT: JSON { ok, redirect } atau { ok: false, error }
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

check_origin();
check_login_rate_limit();

$username = clean($_POST['username'] ?? '');
$password = (string) ($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    json_error('Username & password wajib diisi', 400);
}

// Lookup admin
$stmt = db()->prepare('SELECT id, username, password_hash, nama, role, aktif FROM admin_users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$admin = $stmt->fetch();

if (!$admin || !$admin['aktif']) {
    log_activity(null, 'LOGIN_GAGAL', null, "Username tidak ditemukan / nonaktif: $username");
    json_error('Username atau password salah', 401);
}

// Verify password
if (!password_verify($password, $admin['password_hash'])) {
    log_activity((int) $admin['id'], 'LOGIN_GAGAL', null, "Password salah untuk: $username");
    json_error('Username atau password salah', 401);
}

// Login sukses
set_admin_session($admin);

// Update last_login
$stmt = db()->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = ?');
$stmt->execute([$admin['id']]);

// Clear catatan LOGIN_GAGAL dari IP ini (reset rate limit setelah login bener)
clear_login_failures_for_current_ip();

log_activity((int) $admin['id'], 'LOGIN_SUKSES', null, "Login admin: $username");

// Cek apakah masih pakai password default
$using_default = false; // Initial password is generated, not a public default.

json_ok([
    'redirect'              => '/admin/index.html',
    'must_change_password' => $using_default,
    'admin' => [
        'username' => $admin['username'],
        'nama'     => $admin['nama'],
        'role'     => $admin['role'],
    ],
]);
