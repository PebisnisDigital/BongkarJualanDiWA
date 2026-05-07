<?php
/**
 * GET /api/admin-kupon-list.php
 * List semua kupon + status (aktif/expired/limit-reached).
 */
require_once __DIR__ . '/admin-auth.php';
require_admin();

$stmt = db()->query("SELECT * FROM kupon ORDER BY id DESC LIMIT 500");
$rows = $stmt->fetchAll();

$now = date('Y-m-d H:i:s');
foreach ($rows as &$r) {
    $r['nilai_fmt'] = $r['jenis'] === 'PERSEN'
        ? $r['nilai'] . '%'
        : 'Rp ' . number_format($r['nilai'], 0, ',', '.');
    $r['min_pembelian_fmt'] = $r['min_pembelian'] > 0 ? 'Rp ' . number_format($r['min_pembelian'], 0, ',', '.') : '-';
    $r['max_diskon_fmt']    = $r['max_diskon'] > 0 ? 'Rp ' . number_format($r['max_diskon'], 0, ',', '.') : '-';

    $status = 'AKTIF';
    if (!$r['aktif']) $status = 'NONAKTIF';
    elseif ($r['berlaku_dari']   && $r['berlaku_dari']   > $now) $status = 'BELUM_MULAI';
    elseif ($r['berlaku_sampai'] && $r['berlaku_sampai'] < $now) $status = 'EXPIRED';
    elseif ((int)$r['limit_pakai'] > 0 && (int)$r['total_dipakai'] >= (int)$r['limit_pakai']) $status = 'HABIS';
    $r['status_real'] = $status;

    $r['berlaku_dari_fmt']   = $r['berlaku_dari']   ? date('d M Y H:i', strtotime($r['berlaku_dari']))   : '-';
    $r['berlaku_sampai_fmt'] = $r['berlaku_sampai'] ? date('d M Y H:i', strtotime($r['berlaku_sampai'])) : '-';
    $r['limit_pakai_fmt']    = $r['limit_pakai'] > 0 ? ($r['total_dipakai'] . ' / ' . $r['limit_pakai']) : ($r['total_dipakai'] . ' / unlimited');
}
unset($r);

json_ok(['data' => $rows]);
