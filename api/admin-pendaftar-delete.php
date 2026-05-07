<?php
/**
 * ENDPOINT: POST /api/admin-pendaftar-delete.php
 *
 * Admin hapus pendaftar (dan cascade: member, komisi).
 *
 * INPUT (POST):
 *   - id            (int, wajib)
 *   - alasan        (string, optional — direkomendasikan untuk audit trail)
 *   - confirm_text  (wajib = 'HAPUS') — anti-fat-finger
 *
 * OUTPUT: { ok, deleted } atau { ok:false, error }
 *
 * EFEK:
 *   - DELETE FROM pendaftar (cascade FK ke member, pembayaran, affiliate_komisi)
 *   - log_aktivitas tetap disimpan (audit trail)
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$admin = require_admin();

$id            = (int) ($_POST['id'] ?? 0);
$alasan        = clean($_POST['alasan'] ?? '');
$confirm_text  = clean($_POST['confirm_text'] ?? '');

if ($id <= 0) json_error('ID wajib', 400);
if ($confirm_text !== 'HAPUS') json_error('Confirm text harus persis "HAPUS" (huruf kapital)', 400);

// Get pendaftar info dulu untuk log
$stmt = db()->prepare("SELECT id, kode_unik, nama, no_wa, status, paket, nominal FROM pendaftar WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$pendaftar = $stmt->fetch();
if (!$pendaftar) json_error('Pendaftar tidak ditemukan', 404);

try {
    db()->beginTransaction();

    // Cascade delete via FK constraint (kalau di-set ON DELETE CASCADE) atau manual
    db()->prepare("DELETE FROM affiliate_komisi WHERE pendaftar_id = ?")->execute([$id]);

    $stmt_m = db()->prepare("SELECT id FROM member WHERE pendaftar_id = ?");
    $stmt_m->execute([$id]);
    $members = $stmt_m->fetchAll();
    foreach ($members as $m) {
        db()->prepare("DELETE FROM affiliate_komisi WHERE member_id = ?")->execute([(int) $m['id']]);
    }
    db()->prepare("DELETE FROM member WHERE pendaftar_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM pembayaran WHERE pendaftar_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM pendaftar WHERE id = ?")->execute([$id]);

    db()->commit();

    log_activity($admin['id'], 'HAPUS_PENDAFTAR', $id,
        sprintf('Nama: %s | WA: %s | Kode: %s | Status: %s | Paket: %s | Alasan: %s',
            $pendaftar['nama'], $pendaftar['no_wa'], $pendaftar['kode_unik'],
            $pendaftar['status'], $pendaftar['paket'], $alasan ?: '(tidak diisi)'));

    json_ok([
        'deleted' => [
            'id'        => $id,
            'kode_unik' => $pendaftar['kode_unik'],
            'nama'      => $pendaftar['nama'],
        ],
    ]);

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[ADMIN DELETE] ' . $e->getMessage());
    json_error('Gagal hapus: ' . $e->getMessage(), 500);
}
