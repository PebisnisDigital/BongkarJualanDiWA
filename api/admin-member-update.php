<?php
/**
 * ENDPOINT: POST /api/admin-member-update.php
 *
 * Admin update data member — termasuk field marketing (TTL, IG, dll).
 * Field di tabel `pendaftar` (sumber data utama) di-update.
 *
 * INPUT (POST):
 *   - member_id (wajib)
 *   - nama, no_wa, email, kota
 *   - tempat_lahir, tanggal_lahir (YYYY-MM-DD), jenis_kelamin (L|P|OTHER)
 *   - alamat, pekerjaan, instagram, tiktok, catatan_marketing
 *   - paket (untuk admin override REGULER ↔ VIP)
 *   - aktif (1|0 — nonaktifkan member tanpa hapus)
 *
 * OUTPUT: { ok, member_id }
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$admin = require_admin();
$mid = (int) ($_POST['member_id'] ?? 0);
if ($mid <= 0) json_error('member_id wajib', 400);

// Get current member
$stmt = db()->prepare("SELECT m.*, p.id AS pid FROM member m JOIN pendaftar p ON p.id = m.pendaftar_id WHERE m.id = ? LIMIT 1");
$stmt->execute([$mid]);
$cur = $stmt->fetch();
if (!$cur) json_error('Member tidak ditemukan', 404);

// Validasi & normalisasi input
$nama   = clean($_POST['nama']   ?? '');
$no_wa  = clean($_POST['no_wa']  ?? '');
$email  = clean($_POST['email']  ?? '');
$kota   = clean($_POST['kota']   ?? '');
$tempat = clean($_POST['tempat_lahir'] ?? '');
$tgl    = clean($_POST['tanggal_lahir'] ?? '');
$jk     = clean($_POST['jenis_kelamin'] ?? '');
$alamat = clean($_POST['alamat'] ?? '');
$pek    = clean($_POST['pekerjaan'] ?? '');
$ig     = clean($_POST['instagram'] ?? '');
$tt     = clean($_POST['tiktok'] ?? '');
$catmk  = clean($_POST['catatan_marketing'] ?? '');
$paket  = clean($_POST['paket'] ?? '');
$aktif  = isset($_POST['aktif']) ? (int)((bool)$_POST['aktif']) : 1;

$errors = [];
if (mb_strlen($nama) < 2)        $errors['nama'] = 'Nama wajib (min 2 char)';
if (!valid_wa($no_wa))            $errors['no_wa'] = 'Format WA tidak valid';
if (!valid_email($email))         $errors['email'] = 'Email tidak valid';
if ($jk && !in_array($jk, ['L','P','OTHER'], true)) $errors['jenis_kelamin'] = 'Harus L / P / OTHER';
if ($tgl && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $errors['tanggal_lahir'] = 'Format YYYY-MM-DD';
if ($paket && !in_array($paket, ['REGULER','VIP'], true)) $errors['paket'] = 'Harus REGULER atau VIP';

if (!empty($errors)) json_error('Validasi gagal', 400, ['fields' => $errors]);

$wa_norm = normalize_wa($no_wa);

try {
    db()->beginTransaction();

    // Update pendaftar (sumber utama untuk data identitas + marketing)
    db()->prepare(
        "UPDATE pendaftar SET
            nama = ?, no_wa = ?, email = ?, kota = ?,
            tempat_lahir = ?, tanggal_lahir = ?, jenis_kelamin = ?,
            alamat = ?, pekerjaan = ?, instagram = ?, tiktok = ?,
            catatan_marketing = ?, updated_at = NOW()
         WHERE id = ?"
    )->execute([
        $nama, $wa_norm, $email, $kota ?: '-',
        $tempat ?: null, $tgl ?: null, $jk ?: null,
        $alamat ?: null, $pek ?: null, $ig ?: null, $tt ?: null,
        $catmk ?: null,
        (int) $cur['pid']
    ]);

    // Update member (paket + aktif)
    if ($paket && $paket !== $cur['paket']) {
        db()->prepare("UPDATE member SET paket = ? WHERE id = ?")->execute([$paket, $mid]);
        // Sync ke pendaftar.paket juga
        db()->prepare("UPDATE pendaftar SET paket = ? WHERE id = ?")->execute([$paket, (int) $cur['pid']]);
    }
    if ((int) $cur['aktif'] !== $aktif) {
        db()->prepare("UPDATE member SET aktif = ? WHERE id = ?")->execute([$aktif, $mid]);
    }

    db()->commit();

    log_activity($admin['id'], 'UPDATE_MEMBER', $mid,
        sprintf('Nama: %s | WA: %s | Email: %s | Paket: %s | Aktif: %d',
            $nama, $wa_norm, $email, $paket ?: $cur['paket'], $aktif));

    json_ok(['member_id' => $mid]);

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[ADMIN MEMBER UPDATE] ' . $e->getMessage());
    json_error('Gagal update member', 500);
}
