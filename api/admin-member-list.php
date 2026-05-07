<?php
/**
 * ENDPOINT: GET /api/admin-member-list.php
 *
 * List semua member aktif dengan data marketing-related (untuk member management page).
 *
 * INPUT (GET):
 *   - paket  (REGULER | VIP | ALL, default ALL)
 *   - search (string, optional)
 *   - page   (default 1)
 *   - limit  (default 50, max 200)
 *
 * OUTPUT: { ok, data, total, page, limit, pages, summary }
 */

require_once __DIR__ . '/admin-auth.php';
require_admin();

$paket  = clean($_GET['paket']  ?? 'ALL');
$search = clean($_GET['search'] ?? '');
$page   = max(1, (int) ($_GET['page']  ?? 1));
$limit  = min(200, max(10, (int) ($_GET['limit'] ?? 50)));
$offset = ($page - 1) * $limit;

$where  = ['m.aktif = 1'];
$params = [];

if ($paket !== 'ALL' && in_array($paket, ['REGULER', 'VIP'], true)) {
    $where[]  = 'm.paket = ?';
    $params[] = $paket;
}
if ($search !== '') {
    $where[]  = '(p.nama LIKE ? OR p.no_wa LIKE ? OR p.email LIKE ? OR p.kota LIKE ? OR m.affiliate_kode LIKE ?)';
    $like     = "%{$search}%";
    array_push($params, $like, $like, $like, $like, $like);
}

$where_sql = implode(' AND ', $where);

// Total count
$stmt = db()->prepare("SELECT COUNT(*) FROM member m JOIN pendaftar p ON p.id = m.pendaftar_id WHERE $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

// Data
$sql = "
    SELECT
        m.id            AS member_id,
        m.token, m.affiliate_kode, m.paket, m.aktif, m.last_login, m.created_at AS member_created,
        p.id            AS pendaftar_id,
        p.nama, p.no_wa, p.email, p.kota,
        p.tempat_lahir, p.tanggal_lahir, p.jenis_kelamin, p.alamat,
        p.pekerjaan, p.instagram, p.tiktok, p.catatan_marketing
    FROM member m
    JOIN pendaftar p ON p.id = m.pendaftar_id
    WHERE $where_sql
    ORDER BY m.id DESC
    LIMIT $limit OFFSET $offset
";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Format
foreach ($rows as &$r) {
    $r['member_created_fmt'] = date('d M Y', strtotime($r['member_created']));
    $r['last_login_fmt']     = $r['last_login'] ? date('d M Y H:i', strtotime($r['last_login'])) : '—';
    $r['no_wa_link']         = 'https://wa.me/' . preg_replace('/\D/', '', $r['no_wa']);
}
unset($r);

// Summary
$summary = ['REGULER' => 0, 'VIP' => 0];
$stmt = db()->query("SELECT paket, COUNT(*) AS cnt FROM member WHERE aktif = 1 GROUP BY paket");
foreach ($stmt->fetchAll() as $r) $summary[$r['paket']] = (int) $r['cnt'];

json_ok([
    'data'    => $rows,
    'total'   => $total,
    'page'    => $page,
    'limit'   => $limit,
    'pages'   => (int) ceil($total / $limit),
    'summary' => $summary,
]);
