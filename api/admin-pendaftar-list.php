<?php
/**
 * ENDPOINT: GET /api/admin-pendaftar-list.php
 *
 * Return list pendaftar dengan filter & pagination.
 *
 * INPUT (GET):
 *   - status (optional): "PENDING" | "LUNAS" | "DITOLAK" | "EXPIRED" | "ALL" (default: ALL)
 *   - paket  (optional): "REGULER" | "VIP" | "ALL" (default: ALL)
 *   - search (optional): query string untuk nama/wa/email
 *   - page   (optional): nomor halaman (default: 1)
 *   - limit  (optional): per page (default: 50, max 200)
 *
 * OUTPUT: { ok, data: [...], total, page, limit, summary: {pending, lunas, ditolak} }
 */

require_once __DIR__ . '/admin-auth.php';

require_admin();

$status = clean($_GET['status'] ?? 'ALL');
$paket  = clean($_GET['paket']  ?? 'ALL');
$search = clean($_GET['search'] ?? '');
$page   = max(1, (int) ($_GET['page']  ?? 1));
$limit  = min(200, max(10, (int) ($_GET['limit'] ?? 50)));
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where  = ['1=1'];
$params = [];

if ($status !== 'ALL' && in_array($status, ['PENDING', 'LUNAS', 'DITOLAK', 'EXPIRED'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
if ($paket !== 'ALL' && in_array($paket, ['REGULER', 'VIP'], true)) {
    $where[]  = 'p.paket = ?';
    $params[] = $paket;
}
if ($search !== '') {
    $where[]  = '(p.nama LIKE ? OR p.no_wa LIKE ? OR p.email LIKE ? OR p.kode_unik LIKE ?)';
    $like     = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$where_sql = implode(' AND ', $where);

// Total count (untuk pagination)
$stmt = db()->prepare("SELECT COUNT(*) AS cnt FROM pendaftar p WHERE $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetch()['cnt'];

// Data — LEFT JOIN ke member untuk dapat info referrer (kalau ada)
$sql = "
    SELECT
        p.id, p.kode_unik, p.nama, p.no_wa, p.email, p.kota, p.paket,
        p.nominal, p.ref_kode, p.status, p.catatan_admin, p.created_at, p.updated_at,
        refp.nama AS referrer_nama,
        m_self.affiliate_kode AS member_affiliate_kode
    FROM pendaftar p
    LEFT JOIN member m_ref       ON m_ref.affiliate_kode = p.ref_kode AND m_ref.aktif = 1
    LEFT JOIN pendaftar refp     ON refp.id = m_ref.pendaftar_id
    LEFT JOIN member m_self      ON m_self.pendaftar_id = p.id
    WHERE $where_sql
    ORDER BY p.id DESC
    LIMIT $limit OFFSET $offset
";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Summary count per status (untuk badge di sidebar)
$summary = ['PENDING' => 0, 'LUNAS' => 0, 'DITOLAK' => 0, 'EXPIRED' => 0];
$stmt = db()->query("SELECT status, COUNT(*) AS cnt FROM pendaftar GROUP BY status");
foreach ($stmt->fetchAll() as $r) {
    $summary[$r['status']] = (int) $r['cnt'];
}

// Format nominal & tanggal untuk display
foreach ($rows as &$r) {
    $r['nominal_fmt']  = 'Rp ' . number_format($r['nominal'], 0, ',', '.');
    $r['tanggal_fmt']  = date('d M Y H:i', strtotime($r['created_at']));
    $r['no_wa_link']   = 'https://wa.me/' . preg_replace('/\D/', '', $r['no_wa']);
}
unset($r);

json_ok([
    'data'    => $rows,
    'total'   => $total,
    'page'    => $page,
    'limit'   => $limit,
    'pages'   => (int) ceil($total / $limit),
    'summary' => $summary,
]);
