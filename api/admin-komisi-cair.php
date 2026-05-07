<?php
/**
 * ENDPOINT: POST /api/admin-komisi-cair.php
 *
 * Admin tandai komisi sebagai CAIR (sudah dibayar) atau DIBATALKAN.
 *
 * INPUT (POST):
 *   - id      (int, wajib): id affiliate_komisi
 *   - aksi    ("cair" | "batalkan"): jenis tindakan
 *   - catatan (string, optional): catatan (mis. "Transfer BCA 2026-05-03 jam 14:00")
 *
 * OUTPUT: { ok, wa_link, wa_message } untuk admin notifikasi affiliate
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

$admin   = require_admin();
$id      = (int) ($_POST['id'] ?? 0);
$aksi    = clean($_POST['aksi'] ?? '');
$catatan = clean($_POST['catatan'] ?? '');

if ($id <= 0) json_error('ID komisi wajib', 400);
if (!in_array($aksi, ['cair', 'batalkan'], true)) {
    json_error('Aksi tidak valid (cair / batalkan)', 400);
}

// Get komisi + referrer info
$stmt = db()->prepare(
    "SELECT k.*, m.affiliate_kode, refp.nama AS referrer_nama, refp.no_wa AS referrer_wa,
            p.nama AS pendaftar_nama, p.paket AS pendaftar_paket
     FROM affiliate_komisi k
     JOIN member m       ON m.id    = k.member_id
     JOIN pendaftar refp ON refp.id = m.pendaftar_id
     JOIN pendaftar p    ON p.id    = k.pendaftar_id
     WHERE k.id = ? LIMIT 1"
);
$stmt->execute([$id]);
$komisi = $stmt->fetch();

if (!$komisi) json_error('Komisi tidak ditemukan', 404);
if ($komisi['status'] !== 'PENDING') {
    json_error("Komisi sudah berstatus {$komisi['status']}, tidak bisa diubah lagi", 409);
}

$new_status = $aksi === 'cair' ? 'CAIR' : 'DIBATALKAN';

try {
    db()->beginTransaction();

    if ($aksi === 'cair') {
        $stmt = db()->prepare(
            "UPDATE affiliate_komisi
             SET status = ?, cair_at = NOW(), catatan = CONCAT(IFNULL(catatan,''), ?, ?)
             WHERE id = ?"
        );
        $extra = "\n[CAIR " . date('Y-m-d H:i') . " by {$admin['username']}] " . ($catatan ?: '');
        $stmt->execute([$new_status, '', $extra, $id]);
    } else {
        $stmt = db()->prepare(
            "UPDATE affiliate_komisi
             SET status = ?, catatan = CONCAT(IFNULL(catatan,''), ?, ?)
             WHERE id = ?"
        );
        $extra = "\n[DIBATALKAN " . date('Y-m-d H:i') . " by {$admin['username']}] " . ($catatan ?: '(tanpa alasan)');
        $stmt->execute([$new_status, '', $extra, $id]);
    }

    db()->commit();

    log_activity($admin['id'], 'KOMISI_' . strtoupper($aksi), $id,
        sprintf('Affiliate: %s | Pendaftar: %s | Nominal: Rp%s | Catatan: %s',
            $komisi['affiliate_kode'], $komisi['pendaftar_nama'],
            number_format($komisi['nominal_komisi'], 0, ',', '.'), $catatan ?: '-'));

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[KOMISI CAIR ERROR] ' . $e->getMessage());
    json_error('Gagal update komisi. Coba lagi.', 500);
}

// Generate WA notif untuk affiliate
$nominal_fmt = 'Rp ' . number_format($komisi['nominal_komisi'], 0, ',', '.');
if ($aksi === 'cair') {
    $wa_msg = "Halo {$komisi['referrer_nama']} 👋\n\n";
    $wa_msg .= "Komisi affiliate kamu sudah CAIR ✅\n\n";
    $wa_msg .= "Detail:\n";
    $wa_msg .= "- Nominal: $nominal_fmt\n";
    $wa_msg .= "- Dari refer: {$komisi['pendaftar_nama']} ({$komisi['pendaftar_paket']})\n";
    $wa_msg .= "- Kode kamu: {$komisi['affiliate_kode']}\n";
    if ($catatan) $wa_msg .= "- Catatan: $catatan\n";
    $wa_msg .= "\nTerima kasih sudah bantu jualan PEBISNIS.DIGITAL! 🚀";
} else {
    $wa_msg = "Halo {$komisi['referrer_nama']},\n\n";
    $wa_msg .= "Mohon maaf, komisi sebesar $nominal_fmt dari refer {$komisi['pendaftar_nama']} dibatalkan.\n\n";
    if ($catatan) $wa_msg .= "Alasan: $catatan\n\n";
    $wa_msg .= "Hubungi admin kalau ada pertanyaan.";
}

$wa_link = 'https://wa.me/' . preg_replace('/\D/', '', $komisi['referrer_wa']) . '?text=' . urlencode($wa_msg);

json_ok([
    'aksi'       => $aksi,
    'new_status' => $new_status,
    'wa_link'    => $wa_link,
    'wa_message' => $wa_msg,
]);
