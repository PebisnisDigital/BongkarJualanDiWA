<?php
/**
 * ENDPOINT: GET /api/admin-komisi-list.php
 *
 * List affiliate_komisi dengan info referrer & pendaftar.
 *
 * INPUT (GET):
 *   - status: PENDING | CAIR | DIBATALKAN | ALL (default: ALL)
 *   - search: cari nama referrer / kode affiliate
 *
 * OUTPUT: { ok, data, summary: {pending_count, pending_total, cair_total} }
 */

require_once __DIR__ . '/admin-auth.php';

require_admin();

$status = clean($_GET['status'] ?? 'ALL');
$search = clean($_GET['search'] ?? '');

$where  = ['1=1'];
$params = [];

if ($status !== 'ALL' && in_array($status, ['PENDING', 'CAIR', 'DIBATALKAN'], true)) {
    $where[]  = 'k.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[]  = '(refp.nama LIKE ? OR m.affiliate_kode LIKE ? OR p.nama LIKE ?)';
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$where_sql = implode(' AND ', $where);

$sql = "
    SELECT
        k.id, k.member_id, k.pendaftar_id, k.nominal_komisi, k.status,
        k.cair_at, k.catatan, k.created_at,
        m.affiliate_kode, m.paket AS referrer_paket,
        refp.nama AS referrer_nama, refp.no_wa AS referrer_wa,
        p.nama AS pendaftar_nama, p.kode_unik AS pendaftar_kode,
        p.paket AS pendaftar_paket, p.nominal AS pendaftar_nominal
    FROM affiliate_komisi k
    JOIN member m       ON m.id   = k.member_id
    JOIN pendaftar refp ON refp.id = m.pendaftar_id
    JOIN pendaftar p    ON p.id   = k.pendaftar_id
    WHERE $where_sql
    ORDER BY k.id DESC
    LIMIT 200
";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Summary
$summary = ['PENDING' => ['count' => 0, 'total' => 0], 'CAIR' => ['count' => 0, 'total' => 0], 'DIBATALKAN' => ['count' => 0, 'total' => 0]];
$stmt = db()->query('SELECT status, COUNT(*) AS cnt, SUM(nominal_komisi) AS total FROM affiliate_komisi GROUP BY status');
foreach ($stmt->fetchAll() as $r) {
    $summary[$r['status']] = ['count' => (int) $r['cnt'], 'total' => (int) $r['total']];
}

// Format
foreach ($rows as &$r) {
    $r['nominal_fmt']    = 'Rp ' . number_format($r['nominal_komisi'], 0, ',', '.');
    $r['tanggal_fmt']    = date('d M Y H:i', strtotime($r['created_at']));
    $r['cair_fmt']       = $r['cair_at'] ? date('d M Y', strtotime($r['cair_at'])) : null;
    $r['referrer_wa_link'] = 'https://wa.me/' . preg_replace('/\D/', '', $r['referrer_wa']);
}
unset($r);

foreach ($summary as &$s) {
    $s['total_fmt'] = 'Rp ' . number_format($s['total'], 0, ',', '.');
}
unset($s);

json_ok([
    'data'    => $rows,
    'summary' => $summary,
]);
