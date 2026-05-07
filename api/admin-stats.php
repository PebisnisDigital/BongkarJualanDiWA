<?php
/**
 * ENDPOINT: GET /api/admin-stats.php
 *
 * Ringkasan dashboard admin: omset, profit, jumlah member, komisi.
 *
 * OUTPUT: { ok, summary: {...} }
 */

require_once __DIR__ . '/admin-auth.php';
require_admin();

try {
    // ============ Pendaftar count by status ============
    $pendaftar = ['PENDING' => 0, 'LUNAS' => 0, 'DITOLAK' => 0, 'EXPIRED' => 0];
    $stmt = db()->query("SELECT status, COUNT(*) AS cnt FROM pendaftar GROUP BY status");
    foreach ($stmt->fetchAll() as $r) $pendaftar[$r['status']] = (int) $r['cnt'];
    $total_pendaftar = array_sum($pendaftar);

    // ============ Member count by paket ============
    $member = ['REGULER' => 0, 'VIP' => 0];
    $stmt = db()->query("SELECT paket, COUNT(*) AS cnt FROM member WHERE aktif = 1 GROUP BY paket");
    foreach ($stmt->fetchAll() as $r) $member[$r['paket']] = (int) $r['cnt'];
    $total_member = array_sum($member);

    // ============ Omset = sum nominal pendaftar LUNAS ============
    $stmt = db()->query("SELECT
        COALESCE(SUM(nominal),0) AS total,
        COALESCE(SUM(CASE WHEN created_at >= DATE_FORMAT(NOW(),'%Y-%m-01') THEN nominal ELSE 0 END),0) AS this_month
        FROM pendaftar WHERE status = 'LUNAS'");
    $omset_row = $stmt->fetch();
    $omset_total = (int) $omset_row['total'];
    $omset_month = (int) $omset_row['this_month'];

    // ============ Komisi = affiliate_komisi ============
    $komisi_pending = 0; $komisi_cair = 0; $komisi_cair_month = 0;
    $stmt = db()->query("SELECT
        status,
        COALESCE(SUM(nominal_komisi),0) AS total,
        COALESCE(SUM(CASE WHEN cair_at >= DATE_FORMAT(NOW(),'%Y-%m-01') THEN nominal_komisi ELSE 0 END),0) AS this_month
        FROM affiliate_komisi GROUP BY status");
    foreach ($stmt->fetchAll() as $r) {
        if ($r['status'] === 'PENDING') $komisi_pending = (int) $r['total'];
        elseif ($r['status'] === 'CAIR') {
            $komisi_cair = (int) $r['total'];
            $komisi_cair_month = (int) $r['this_month'];
        }
    }

    // ============ Profit = Omset - Komisi (yang sudah cair) ============
    $profit_total = $omset_total - $komisi_cair;
    $profit_month = $omset_month - $komisi_cair_month;

    // ============ Click stats ============
    $stmt = db()->query("SELECT COUNT(*) FROM log_aktivitas WHERE aksi = 'AFFILIATE_CLICK'");
    $clicks_total = (int) $stmt->fetchColumn();
    $click_to_lunas_rate = $clicks_total > 0
        ? round(($pendaftar['LUNAS'] / $clicks_total) * 100, 1)
        : 0;

    function fmt($n) { return 'Rp ' . number_format($n, 0, ',', '.'); }

    json_ok([
        'summary' => [
            'pendaftar' => $pendaftar,
            'total_pendaftar' => $total_pendaftar,
            'member'    => $member,
            'total_member' => $total_member,

            'omset_total'     => $omset_total,
            'omset_total_fmt' => fmt($omset_total),
            'omset_month'     => $omset_month,
            'omset_month_fmt' => fmt($omset_month),

            'komisi_pending'     => $komisi_pending,
            'komisi_pending_fmt' => fmt($komisi_pending),
            'komisi_cair'        => $komisi_cair,
            'komisi_cair_fmt'    => fmt($komisi_cair),
            'komisi_cair_month'     => $komisi_cair_month,
            'komisi_cair_month_fmt' => fmt($komisi_cair_month),

            'profit_total'     => $profit_total,
            'profit_total_fmt' => fmt($profit_total),
            'profit_month'     => $profit_month,
            'profit_month_fmt' => fmt($profit_month),

            'clicks_total'        => $clicks_total,
            'click_to_lunas_rate' => $click_to_lunas_rate,
        ],
    ]);

} catch (PDOException $e) {
    error_log('[ADMIN STATS] ' . $e->getMessage());
    json_error('Gagal load stats', 500);
}
