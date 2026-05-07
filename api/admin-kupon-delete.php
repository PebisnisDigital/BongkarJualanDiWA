<?php
/**
 * POST /api/admin-kupon-delete.php
 * Hapus kupon (hard delete). Pendaftar yang sudah pakai tetap punya kupon_kode tersimpan
 * (kupon_id jadi NULL by FK constraint).
 */
require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);
$admin = require_admin();

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) json_error('ID wajib', 400);

$stmt = db()->prepare("SELECT kode FROM kupon WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) json_error('Kupon tidak ditemukan', 404);

try {
    // Detach kupon dari pendaftar (kupon_id = null, kupon_kode tetap untuk audit)
    db()->prepare("UPDATE pendaftar SET kupon_id = NULL WHERE kupon_id = ?")->execute([$id]);
    db()->prepare("DELETE FROM kupon WHERE id = ?")->execute([$id]);

    log_activity($admin['id'], 'KUPON_DELETE', $id, "Kode: " . $row['kode']);
    json_ok(['deleted_id' => $id]);
} catch (PDOException $e) {
    error_log('[KUPON DELETE] ' . $e->getMessage());
    json_error('Gagal hapus: ' . $e->getMessage(), 500);
}
