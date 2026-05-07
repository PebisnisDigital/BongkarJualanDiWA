<?php
/**
 * SCRIPT TES KONEKSI DATABASE
 * ============================
 *
 * Tujuan: pastikan config.php sudah benar & koneksi ke MySQL Hostinger berjalan.
 *
 * Cara pakai:
 *   1. Upload semua file di folder /api/ ke Hostinger
 *   2. Edit /api/config.php — ganti DB_PASSWORD dengan password asli
 *   3. Buka di browser: https://pebisnis.digital/api/tes-koneksi.php
 *   4. Lihat hasil — kalau hijau semua = aman, lanjut. Kalau merah = baca pesannya.
 *
 * SETELAH AMAN, HAPUS FILE INI dari Hostinger biar nggak bisa diakses publik.
 */

require_once __DIR__ . '/config.php';

// Tampilkan dengan format HTML rapi
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Tes Koneksi — PEBISNIS.DIGITAL</title>
<style>
  body { font-family: -apple-system, system-ui, sans-serif; max-width: 700px; margin: 40px auto; padding: 20px; background: #f5f5f5; }
  h1 { color: #1a1a1a; }
  .ok    { background: #d4edda; color: #155724; padding: 12px 16px; border-left: 4px solid #28a745; margin: 8px 0; border-radius: 4px; }
  .err   { background: #f8d7da; color: #721c24; padding: 12px 16px; border-left: 4px solid #dc3545; margin: 8px 0; border-radius: 4px; }
  .info  { background: #fff3cd; color: #856404; padding: 12px 16px; border-left: 4px solid #ffc107; margin: 8px 0; border-radius: 4px; }
  code   { background: #1a1a1a; color: #FFE500; padding: 2px 6px; border-radius: 3px; font-size: 0.9em; }
  ul     { line-height: 1.8; }
</style>
</head>
<body>

<h1>🔌 Tes Koneksi Database</h1>
<p>Akan dicek: koneksi ke MySQL, tabel-tabel di database, dan setting awal.</p>

<?php
// =====================================================
// TES 1: Koneksi ke MySQL
// =====================================================
try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo '<div class="ok">✅ <strong>TES 1:</strong> Koneksi ke database berhasil. Server: <code>' . htmlspecialchars(DB_HOST) . '</code>, Database: <code>' . htmlspecialchars(DB_NAME) . '</code></div>';
} catch (PDOException $e) {
    echo '<div class="err">❌ <strong>TES 1: GAGAL</strong> — ' . htmlspecialchars($e->getMessage()) . '</div>';
    echo '<div class="info">⚠️ Cek di config.php: pastikan DB_HOST, DB_NAME, DB_USER, DB_PASSWORD benar. Password yang paling sering salah ketik.</div>';
    exit;
}

// =====================================================
// TES 2: Cek 7 tabel yang seharusnya ada
// =====================================================
$expected_tables = ['admin_users', 'affiliate_komisi', 'log_aktivitas', 'member', 'pembayaran', 'pendaftar', 'setting'];
$stmt = $pdo->query('SHOW TABLES');
$actual_tables = array_column($stmt->fetchAll(PDO::FETCH_NUM), 0);

$missing = array_diff($expected_tables, $actual_tables);
$extra   = array_diff($actual_tables, $expected_tables);

if (empty($missing)) {
    echo '<div class="ok">✅ <strong>TES 2:</strong> Semua 7 tabel ada di database:<br><ul>';
    foreach ($expected_tables as $t) echo '<li><code>' . $t . '</code></li>';
    echo '</ul></div>';
} else {
    echo '<div class="err">❌ <strong>TES 2: GAGAL</strong> — Tabel berikut belum ada:<br><ul>';
    foreach ($missing as $t) echo '<li><code>' . $t . '</code></li>';
    echo '</ul>Pastikan kamu sudah import file <code>02 SCHEMA DATABASE.sql</code> di phpMyAdmin.</div>';
}

if (!empty($extra)) {
    echo '<div class="info">ℹ️ Ada tabel tambahan yang nggak diharapkan: ' . implode(', ', array_map(fn($t) => '<code>' . $t . '</code>', $extra)) . '</div>';
}

// =====================================================
// TES 3: Cek setting default
// =====================================================
try {
    $stmt = $pdo->query("SELECT COUNT(*) AS cnt FROM setting");
    $cnt = (int) $stmt->fetch()['cnt'];

    if ($cnt >= 5) {
        echo '<div class="ok">✅ <strong>TES 3:</strong> Tabel <code>setting</code> sudah ada ' . $cnt . ' baris konfigurasi.</div>';
    } else {
        echo '<div class="info">⚠️ <strong>TES 3:</strong> Tabel setting hanya berisi ' . $cnt . ' baris (seharusnya 10). Coba import schema ulang.</div>';
    }
} catch (Exception $e) {
    echo '<div class="err">❌ <strong>TES 3: GAGAL</strong> — ' . htmlspecialchars($e->getMessage()) . '</div>';
}

// =====================================================
// TES 4: Cek admin user
// =====================================================
try {
    $stmt = $pdo->query("SELECT username, nama, role FROM admin_users WHERE username = 'admin'");
    $admin = $stmt->fetch();

    if ($admin) {
        echo '<div class="ok">✅ <strong>TES 4:</strong> Admin user default sudah ada — username: <code>' . htmlspecialchars($admin['username']) . '</code>, role: <code>' . htmlspecialchars($admin['role']) . '</code>.<br><strong>Password default: admin12345</strong> — wajib ganti setelah login pertama.</div>';
    } else {
        echo '<div class="err">❌ <strong>TES 4:</strong> Admin user belum ada. Schema mungkin belum lengkap di-import.</div>';
    }
} catch (Exception $e) {
    echo '<div class="err">❌ <strong>TES 4: GAGAL</strong> — ' . htmlspecialchars($e->getMessage()) . '</div>';
}

// =====================================================
// TES 5: Folder /uploads/ writable?
// =====================================================
if (!is_dir(UPLOAD_DIR)) {
    echo '<div class="err">❌ <strong>TES 5:</strong> Folder uploads belum ada. Buat folder <code>/uploads/</code> di public_html (sejajar dengan index.html).</div>';
} elseif (!is_writable(UPLOAD_DIR)) {
    echo '<div class="err">❌ <strong>TES 5:</strong> Folder uploads ada tapi tidak writable. Set permission ke 755 atau 775 lewat File Manager Hostinger.</div>';
} else {
    echo '<div class="ok">✅ <strong>TES 5:</strong> Folder <code>/uploads/</code> bisa ditulis (siap nerima bukti transfer).</div>';
}

echo '<hr><div class="info">⚠️ <strong>SETELAH SEMUA OK:</strong> Hapus file <code>tes-koneksi.php</code> ini dari Hostinger biar nggak bisa di-akses publik (kasih informasi internal).</div>';
?>

</body>
</html>
