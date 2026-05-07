<?php
/**
 * SETUP SCRIPT: Reset admin password
 * ==================================
 *
 * Buka di browser: https://pebisnis.digital/api/setup-admin-password.php
 *
 * Script ini akan:
 *   1. Generate hash password "admin12345" SECARA LANGSUNG di server PHP
 *      (jadi 100% kompatibel dengan password_verify nanti)
 *   2. UPDATE admin_users.password_hash untuk username='admin'
 *
 * SETELAH SUKSES — wajib HAPUS file ini dari Hostinger biar nggak bisa
 * diakses lagi (siapapun bisa pakai untuk reset password admin).
 */

require_once __DIR__ . '/db.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Setup Admin Password</title>
<style>
  body { font-family: -apple-system, system-ui, sans-serif; max-width: 600px; margin: 40px auto; padding: 20px; }
  .ok { background: #d4edda; color: #155724; padding: 12px 16px; border-left: 4px solid #28a745; border-radius: 4px; margin: 8px 0; }
  .err { background: #f8d7da; color: #721c24; padding: 12px 16px; border-left: 4px solid #dc3545; border-radius: 4px; margin: 8px 0; }
  .info { background: #fff3cd; color: #856404; padding: 12px 16px; border-left: 4px solid #ffc107; border-radius: 4px; margin: 8px 0; }
  code { background: #1a1a1a; color: #FFE500; padding: 2px 6px; border-radius: 3px; }
</style>
</head>
<body>
<h1>🔧 Reset Admin Password</h1>
<p>Script ini reset password admin ke <code>admin12345</code>.</p>

<?php
$new_password = 'admin12345';
$hash = password_hash($new_password, PASSWORD_DEFAULT);

echo '<div class="info">Hash baru di-generate: <code>' . htmlspecialchars(substr($hash, 0, 30)) . '...</code></div>';

try {
    $stmt = db()->prepare("UPDATE admin_users SET password_hash = ? WHERE username = 'admin'");
    $stmt->execute([$hash]);
    $rows = $stmt->rowCount();

    if ($rows > 0) {
        echo '<div class="ok">✅ Password admin berhasil di-reset ke <code>admin12345</code></div>';

        // Verify dengan password_verify
        $stmt = db()->query("SELECT password_hash FROM admin_users WHERE username = 'admin' LIMIT 1");
        $row = $stmt->fetch();
        if (password_verify($new_password, $row['password_hash'])) {
            echo '<div class="ok">✅ Hash terverifikasi — password_verify("admin12345") return TRUE</div>';
        } else {
            echo '<div class="err">⚠️ Hash tersimpan tapi verifikasi gagal — ada masalah lain. Cek error_log.</div>';
        }
    } else {
        echo '<div class="err">⚠️ Tidak ada baris yang di-update. User <code>admin</code> mungkin belum ada di tabel <code>admin_users</code>.</div>';
        echo '<div class="info">Kalau begitu, jalanin dulu schema (file <code>02 SCHEMA DATABASE.sql</code>) di phpMyAdmin.</div>';
    }
} catch (PDOException $e) {
    echo '<div class="err">❌ Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>

<hr style="margin:20px 0">
<div class="info">
⚠️ <b>WAJIB HAPUS file ini setelah sukses!</b><br>
Buka File Manager Hostinger → <code>/api/</code> → klik kanan <code>setup-admin-password.php</code> → Delete.<br>
Kalau dibiarkan, siapa pun bisa reset password admin kamu hanya dengan buka URL ini.
</div>

<p>Setelah ini, login di <a href="/admin/login.html">/admin/login.html</a> dengan:</p>
<ul>
  <li>Username: <code>admin</code></li>
  <li>Password: <code>admin12345</code></li>
</ul>
<p>(Lalu segera ganti password via menu Setting saat itu sudah ada.)</p>
</body>
</html>
