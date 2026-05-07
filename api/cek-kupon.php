<?php
/**
 * ENDPOINT: POST /api/cek-kupon.php
 *
 * Validasi kupon kode + return diskon + harga setelah diskon.
 *
 * INPUT (POST):
 *   - kode  (string, wajib)
 *   - paket ('REGULER' | 'VIP', wajib)
 *
 * OUTPUT (sukses):
 *   { ok:true, valid:true, kupon: {...}, harga_asal, diskon, harga_setelah, message }
 * OUTPUT (gagal):
 *   { ok:false, error: "...", reason_code }
 */

require_once __DIR__ . '/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$kode  = strtoupper(clean($_POST['kode'] ?? ''));
$paket = clean($_POST['paket'] ?? 'REGULER');
if (!in_array($paket, ['REGULER','VIP'], true)) $paket = 'REGULER';

if (!$kode) json_error('Kode kupon wajib diisi', 400);

// Lookup kupon (case-insensitive)
$stmt = db()->prepare("SELECT * FROM kupon WHERE UPPER(kode) = ? LIMIT 1");
$stmt->execute([$kode]);
$k = $stmt->fetch();

if (!$k) json_error('Kupon tidak ditemukan', 404, ['reason_code' => 'NOT_FOUND']);
if (!$k['aktif']) json_error('Kupon sudah dinonaktifkan', 400, ['reason_code' => 'INACTIVE']);

// Cek expiry
$now = date('Y-m-d H:i:s');
if ($k['berlaku_dari'] && $k['berlaku_dari'] > $now) {
    json_error('Kupon belum berlaku (mulai ' . date('d M Y H:i', strtotime($k['berlaku_dari'])) . ')', 400, ['reason_code' => 'NOT_YET']);
}
if ($k['berlaku_sampai'] && $k['berlaku_sampai'] < $now) {
    json_error('Kupon sudah expired (' . date('d M Y H:i', strtotime($k['berlaku_sampai'])) . ')', 400, ['reason_code' => 'EXPIRED']);
}

// Cek limit pakai
if ((int)$k['limit_pakai'] > 0 && (int)$k['total_dipakai'] >= (int)$k['limit_pakai']) {
    json_error('Kupon sudah mencapai limit penggunaan', 400, ['reason_code' => 'LIMIT_REACHED']);
}

// Cek paket eligibility
if ($k['paket_eligible'] !== 'BOTH' && $k['paket_eligible'] !== $paket) {
    json_error('Kupon ini hanya berlaku untuk paket ' . $k['paket_eligible'], 400, ['reason_code' => 'PAKET_MISMATCH']);
}

// Get harga
$harga = (int) get_setting(
    $paket === 'VIP' ? 'harga_vip' : 'harga_reguler',
    $paket === 'VIP' ? 590000 : 97000
);

// Cek min pembelian
if ((int)$k['min_pembelian'] > 0 && $harga < (int)$k['min_pembelian']) {
    json_error('Min pembelian Rp ' . number_format($k['min_pembelian'], 0, ',', '.') . ' belum tercapai untuk kupon ini', 400, ['reason_code' => 'MIN_NOT_MET']);
}

// Hitung diskon
$diskon = $k['jenis'] === 'PERSEN'
    ? (int) round(($harga * (int)$k['nilai']) / 100)
    : (int) $k['nilai'];

// Cap dengan max_diskon (untuk PERSEN)
if ((int)$k['max_diskon'] > 0 && $diskon > (int)$k['max_diskon']) {
    $diskon = (int) $k['max_diskon'];
}

// Cap dgn harga (diskon nggak lebih besar dari harga)
if ($diskon > $harga) $diskon = $harga;

$harga_setelah = $harga - $diskon;

json_ok([
    'valid' => true,
    'kupon' => [
        'id'             => (int) $k['id'],
        'kode'           => $k['kode'],
        'jenis'          => $k['jenis'],
        'nilai'          => (int) $k['nilai'],
        'paket_eligible' => $k['paket_eligible'],
        'deskripsi'      => $k['deskripsi'],
    ],
    'harga_asal'        => $harga,
    'harga_asal_fmt'    => 'Rp ' . number_format($harga, 0, ',', '.'),
    'diskon'            => $diskon,
    'diskon_fmt'        => 'Rp ' . number_format($diskon, 0, ',', '.'),
    'harga_setelah'     => $harga_setelah,
    'harga_setelah_fmt' => 'Rp ' . number_format($harga_setelah, 0, ',', '.'),
    'message' => '✓ Kupon ' . $k['kode'] . ' berhasil dipakai! Diskon Rp ' . number_format($diskon, 0, ',', '.'),
]);
