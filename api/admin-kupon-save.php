<?php
/**
 * POST /api/admin-kupon-save.php
 * Create or update kupon. Kalau id ada → update, kalau tidak → create.
 *
 * INPUT (POST):
 *   - id (optional, untuk update)
 *   - kode (wajib, akan di-uppercase)
 *   - jenis (PERSEN | NOMINAL)
 *   - nilai (int)
 *   - paket_eligible (REGULER | VIP | BOTH)
 *   - min_pembelian (int, optional)
 *   - max_diskon (int, optional — cap untuk PERSEN)
 *   - berlaku_dari (datetime, optional, format Y-m-d H:i)
 *   - berlaku_sampai (datetime, optional)
 *   - limit_pakai (int, 0 = unlimited)
 *   - aktif (1|0)
 *   - deskripsi (string, optional)
 */
require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);
$admin = require_admin();

$id     = (int) ($_POST['id'] ?? 0);
$kode   = strtoupper(clean($_POST['kode'] ?? ''));
$jenis  = clean($_POST['jenis'] ?? 'NOMINAL');
$nilai  = (int) ($_POST['nilai'] ?? 0);
$paket  = clean($_POST['paket_eligible'] ?? 'BOTH');
$minp   = (int) ($_POST['min_pembelian'] ?? 0);
$maxd   = (int) ($_POST['max_diskon'] ?? 0);
$bd     = clean($_POST['berlaku_dari']   ?? '');
$bs     = clean($_POST['berlaku_sampai'] ?? '');
$limit  = (int) ($_POST['limit_pakai'] ?? 0);
$aktif  = isset($_POST['aktif']) ? (int)((bool)$_POST['aktif']) : 1;
$desk   = clean($_POST['deskripsi'] ?? '');

$errors = [];
if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $kode)) $errors['kode'] = 'Kode minimal 3 char (huruf kapital, angka, _, -)';
if (!in_array($jenis, ['PERSEN','NOMINAL'], true)) $errors['jenis'] = 'Harus PERSEN atau NOMINAL';
if ($nilai < 1) $errors['nilai'] = 'Nilai minimal 1';
if ($jenis === 'PERSEN' && $nilai > 100) $errors['nilai'] = 'Maksimal 100 untuk PERSEN';
if (!in_array($paket, ['REGULER','VIP','BOTH'], true)) $errors['paket_eligible'] = 'Invalid';
if ($bd && !strtotime($bd)) $errors['berlaku_dari']   = 'Format tanggal salah';
if ($bs && !strtotime($bs)) $errors['berlaku_sampai'] = 'Format tanggal salah';

if (!empty($errors)) json_error('Validasi gagal', 400, ['fields' => $errors]);

try {
    if ($id > 0) {
        // Update
        $stmt = db()->prepare(
            "UPDATE kupon SET kode=?, jenis=?, nilai=?, paket_eligible=?, min_pembelian=?, max_diskon=?,
              berlaku_dari=?, berlaku_sampai=?, limit_pakai=?, aktif=?, deskripsi=? WHERE id=?"
        );
        $stmt->execute([
            $kode, $jenis, $nilai, $paket, $minp, $maxd,
            $bd ?: null, $bs ?: null, $limit, $aktif, $desk ?: null,
            $id,
        ]);
        log_activity($admin['id'], 'KUPON_UPDATE', $id, "Kode: $kode | $jenis $nilai");
        json_ok(['id' => $id, 'action' => 'updated']);
    } else {
        // Create
        $stmt = db()->prepare(
            "INSERT INTO kupon (kode, jenis, nilai, paket_eligible, min_pembelian, max_diskon,
                berlaku_dari, berlaku_sampai, limit_pakai, aktif, deskripsi)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $kode, $jenis, $nilai, $paket, $minp, $maxd,
            $bd ?: null, $bs ?: null, $limit, $aktif, $desk ?: null,
        ]);
        $newId = (int) db()->lastInsertId();
        log_activity($admin['id'], 'KUPON_CREATE', $newId, "Kode: $kode | $jenis $nilai");
        json_ok(['id' => $newId, 'action' => 'created']);
    }
} catch (PDOException $e) {
    if ($e->getCode() === '23000') json_error('Kode kupon sudah dipakai (duplicate)', 409);
    error_log('[KUPON SAVE] ' . $e->getMessage());
    json_error('Gagal simpan: ' . $e->getMessage(), 500);
}
