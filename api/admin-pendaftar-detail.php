<?php
/**
 * ENDPOINT: GET /api/admin-pendaftar-detail.php
 *
 * Return detail satu pendaftar + member info (kalau sudah LUNAS) +
 * info referrer (kalau pakai ref_kode).
 *
 * INPUT (GET): id (int) atau kode (kode_unik)
 * OUTPUT: { ok, pendaftar, member, referrer, log }
 */

require_once __DIR__ . '/admin-auth.php';

require_admin();

$id   = (int) ($_GET['id'] ?? 0);
$kode = clean($_GET['kode'] ?? '');

if ($id <= 0 && $kode === '') {
    json_error('Parameter id atau kode wajib', 400);
}

// Get pendaftar
if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM pendaftar WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
} else {
    $stmt = db()->prepare('SELECT * FROM pendaftar WHERE kode_unik = ? LIMIT 1');
    $stmt->execute([$kode]);
}
$pendaftar = $stmt->fetch();

if (!$pendaftar) {
    json_error('Pendaftar tidak ditemukan', 404);
}

// Get member (kalau sudah LUNAS)
$member = null;
$stmt = db()->prepare('SELECT * FROM member WHERE pendaftar_id = ? LIMIT 1');
$stmt->execute([$pendaftar['id']]);
$member = $stmt->fetch() ?: null;

// Get referrer (kalau pakai ref_kode)
$referrer = null;
if (!empty($pendaftar['ref_kode'])) {
    $stmt = db()->prepare(
        'SELECT m.id, m.affiliate_kode, m.paket, p.nama, p.no_wa
         FROM member m
         JOIN pendaftar p ON p.id = m.pendaftar_id
         WHERE m.affiliate_kode = ? LIMIT 1'
    );
    $stmt->execute([$pendaftar['ref_kode']]);
    $referrer = $stmt->fetch() ?: null;
}

// Get log aktivitas terkait pendaftar ini
$stmt = db()->prepare(
    'SELECT l.aksi, l.detail, l.created_at, a.username AS admin_username
     FROM log_aktivitas l
     LEFT JOIN admin_users a ON a.id = l.admin_id
     WHERE l.target_id = ?
     ORDER BY l.id DESC
     LIMIT 50'
);
$stmt->execute([$pendaftar['id']]);
$logs = $stmt->fetchAll();

// Format
$pendaftar['nominal_fmt'] = 'Rp ' . number_format($pendaftar['nominal'], 0, ',', '.');
$pendaftar['tanggal_fmt'] = date('d M Y H:i', strtotime($pendaftar['created_at']));
$pendaftar['no_wa_link']  = 'https://wa.me/' . preg_replace('/\D/', '', $pendaftar['no_wa']);

if ($member) {
    $member['member_url'] = SITE_URL . '/member/?t=' . urlencode($member['token']);
}

foreach ($logs as &$lg) {
    $lg['waktu_fmt'] = date('d M Y H:i', strtotime($lg['created_at']));
}
unset($lg);

json_ok([
    'pendaftar' => $pendaftar,
    'member'    => $member,
    'referrer'  => $referrer,
    'log'       => $logs,
]);
