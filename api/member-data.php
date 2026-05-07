<?php
/**
 * ENDPOINT: GET /api/member-data.php?t=TOKEN
 *
 * Return full member dashboard data:
 *   - profile: nama, paket, affiliate_kode, etc
 *   - materi: list materi yang bisa diakses (semua sama untuk REGULER & VIP saat ini)
 *   - affiliate (kalau VIP): kode, link share, list referrals, total komisi pending/cair
 *
 * OUTPUT: { ok, profile, materi, affiliate? }
 */

require_once __DIR__ . '/member-auth.php';

$m = require_member();

// =====================================================
// PROFILE
// =====================================================
$profile = [
    'nama'           => $m['nama'],
    'no_wa'          => $m['no_wa'],
    'email'          => $m['email'],
    'kota'           => $m['kota'],
    'paket'          => $m['member_paket'],
    'affiliate_kode' => $m['affiliate_kode'],
    'kode_unik'      => $m['kode_unik'],
    'member_since'   => date('d M Y', strtotime($m['member_created'])),
];

// =====================================================
// MATERI (list — saat ini hardcode, bisa dinamis nanti)
// =====================================================
// Setiap materi punya: judul, deskripsi singkat, file path, optional thumbnail
$materi = [
    [
        'judul'     => 'Materi Utama',
        'deskripsi' => 'Materi inti PEBISNIS.DIGITAL — bongkar pola jualan di WA dibantu AI',
        'file'      => '/MateriUtama.html',
        'icon'      => '📚',
        'urutan'    => 0,
    ],
    [
        'judul'     => 'Bonus 1: Script Broadcast WA 30 Hari',
        'deskripsi' => '30 template script WA yang siap pakai',
        'file'      => '/bonus1.html',
        'icon'      => '🎁',
        'urutan'    => 1,
    ],
    [
        'judul'     => 'Bonus 2',
        'deskripsi' => 'Bonus tambahan 2',
        'file'      => '/bonus2.html',
        'icon'      => '🎁',
        'urutan'    => 2,
    ],
    [
        'judul'     => 'Bonus 3',
        'deskripsi' => 'Bonus tambahan 3',
        'file'      => '/bonus3.html',
        'icon'      => '🎁',
        'urutan'    => 3,
    ],
    [
        'judul'     => 'Bonus 4',
        'deskripsi' => 'Bonus tambahan 4',
        'file'      => '/bonus4.html',
        'icon'      => '🎁',
        'urutan'    => 4,
    ],
    [
        'judul'     => 'Bonus 5',
        'deskripsi' => 'Bonus tambahan 5',
        'file'      => '/bonus5.html',
        'icon'      => '🎁',
        'urutan'    => 5,
    ],
    [
        'judul'     => 'Bonus 6',
        'deskripsi' => 'Bonus tambahan 6',
        'file'      => '/bonus6.html',
        'icon'      => '🎁',
        'urutan'    => 6,
    ],
    [
        'judul'     => 'Bonus 7',
        'deskripsi' => 'Bonus tambahan 7',
        'file'      => '/bonus7.html',
        'icon'      => '🎁',
        'urutan'    => 7,
    ],
];

// VIP-only materi (kalau ada di masa depan, append di sini)
if ($m['member_paket'] === 'VIP') {
    // contoh: bisa tambah materi VIP eksklusif di sini
    // $materi[] = [...];
}

// =====================================================
// AFFILIATE (hanya untuk paket yg eligible — default VIP)
// =====================================================
$affiliate = null;
$eligible_paket = get_setting('affiliate_eligible_paket', 'VIP');

$is_eligible = ($eligible_paket === 'BOTH') || ($m['member_paket'] === $eligible_paket);

if ($is_eligible) {
    // Stats: list referral + total komisi
    $stmt = db()->prepare(
        "SELECT
            k.id, k.nominal_komisi, k.status, k.cair_at, k.created_at,
            p.nama AS pendaftar_nama, p.paket AS pendaftar_paket
         FROM affiliate_komisi k
         JOIN pendaftar p ON p.id = k.pendaftar_id
         WHERE k.member_id = ?
         ORDER BY k.id DESC"
    );
    $stmt->execute([$m['member_id']]);
    $referrals = $stmt->fetchAll();

    // Aggregate
    $total_pending = 0;
    $total_cair    = 0;
    $count_pending = 0;
    $count_cair    = 0;

    foreach ($referrals as &$r) {
        $r['tanggal_fmt']    = date('d M Y', strtotime($r['created_at']));
        $r['nominal_fmt']    = 'Rp ' . number_format($r['nominal_komisi'], 0, ',', '.');
        if ($r['status'] === 'PENDING') {
            $total_pending += (int) $r['nominal_komisi'];
            $count_pending++;
        } elseif ($r['status'] === 'CAIR') {
            $total_cair += (int) $r['nominal_komisi'];
            $count_cair++;
        }
    }
    unset($r);

    // Click tracking stats
    $stmt = db()->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN created_at >= DATE_FORMAT(NOW(),'%Y-%m-01') THEN 1 ELSE 0 END) AS this_month
         FROM log_aktivitas
         WHERE aksi = 'AFFILIATE_CLICK' AND target_id = ?"
    );
    $stmt->execute([(int) $m['member_id']]);
    $click_stats = $stmt->fetch();
    $clicks_total = (int) ($click_stats['total'] ?? 0);
    $clicks_this_month = (int) ($click_stats['this_month'] ?? 0);

    // This-month komisi (PENDING + CAIR yg created bulan ini)
    $month_pending = 0; $month_cair = 0; $month_count = 0;
    foreach ($referrals as $r) {
        if (substr($r['created_at'], 0, 7) === date('Y-m')) {
            $month_count++;
            if ($r['status'] === 'PENDING') $month_pending += (int) $r['nominal_komisi'];
            elseif ($r['status'] === 'CAIR') $month_cair    += (int) $r['nominal_komisi'];
        }
    }

    // Conversion rate (refer / clicks)
    $conv_rate = $clicks_total > 0
        ? round((count($referrals) / $clicks_total) * 100, 1)
        : 0;

    $affiliate_kode = $m['affiliate_kode'];
    // Pretty URL: pebisnis.digital/VINI001 (clean, premium feel)
    // Fallback URL pakai ?ref= (kalau .htaccess rewrite tidak aktif)
    $share_url        = SITE_URL . '/' . urlencode($affiliate_kode);
    $share_url_query  = SITE_URL . '/?ref=' . urlencode($affiliate_kode);

    // Pre-written share copy (3 variants) — semua pakai pretty URL
    $share_copy_wa  = "🎯 *PEBISNIS.DIGITAL* — Edisi 2026\n\n"
                    . "Belajar bisnis digital langsung dari nol.\n"
                    . "Bikin produk + jualan di WA, dibantuin AI biar gak sendirian ngerjainnya.\n\n"
                    . "Cocok buat:\n"
                    . "✓ IRT yang mau cuan dari rumah\n"
                    . "✓ Pensiunan yang mau usaha ringan\n"
                    . "✓ Reseller yang mau scale jualan\n"
                    . "✓ Pemula yang masih bingung mulai dari mana\n\n"
                    . "Akses kelas + 7 bonus eksklusif:\n"
                    . "👉 $share_url\n\n"
                    . "(Slot terbatas — daftar sekarang sebelum kuota habis)";

    $share_copy_ig  = "🚀 PEBISNIS.DIGITAL — Bikin Produk + Jualan Dibantuin AI\n\n"
                    . "Kelas eksklusif buat pemula yang mau cuan dari skill digital.\n\n"
                    . "Daftar via link di bio 👇\n"
                    . "$share_url\n\n"
                    . "#bisnisdigital #pebisnisdigital #cuanonline #jualandiwa #aimarketing";

    $share_copy_singkat = "Mau belajar bisnis digital dari nol? 🚀\n"
                        . "Cek kelas PEBISNIS.DIGITAL → $share_url";

    $affiliate = [
        'kode'           => $affiliate_kode,
        'link_share'     => $share_url,         // pretty URL — primary display
        'lp_link'        => $share_url,         // pretty URL — alias
        'link_fallback'  => $share_url_query,   // ?ref= URL — kalau .htaccess gagal
        'wa_share'       => 'https://api.whatsapp.com/send?text=' . rawurlencode($share_copy_wa),
        'aturan' => [
            'komisi_reguler_persen' => (int) get_setting('komisi_reguler_persen', 100),
            'komisi_vip_persen'     => (int) get_setting('komisi_vip_persen', 50),
            'harga_reguler'         => (int) get_setting('harga_reguler', 97000),
            'harga_vip'             => (int) get_setting('harga_vip', 590000),
        ],
        'stats' => [
            'total_pending'     => $total_pending,
            'total_pending_fmt' => 'Rp ' . number_format($total_pending, 0, ',', '.'),
            'total_cair'        => $total_cair,
            'total_cair_fmt'    => 'Rp ' . number_format($total_cair, 0, ',', '.'),
            'count_pending'     => $count_pending,
            'count_cair'        => $count_cair,
            'count_total'       => count($referrals),
            'month_pending'     => $month_pending,
            'month_pending_fmt' => 'Rp ' . number_format($month_pending, 0, ',', '.'),
            'month_cair'        => $month_cair,
            'month_cair_fmt'    => 'Rp ' . number_format($month_cair, 0, ',', '.'),
            'month_count'       => $month_count,
            'clicks_total'      => $clicks_total,
            'clicks_this_month' => $clicks_this_month,
            'conv_rate'         => $conv_rate,
        ],
        'share_copy' => [
            'wa'      => $share_copy_wa,
            'ig'      => $share_copy_ig,
            'singkat' => $share_copy_singkat,
        ],
        'withdraw_wa_link' => 'https://wa.me/' . preg_replace('/\D/','', get_setting('admin_wa', '6281237523626'))
                            . '?text=' . rawurlencode(
                                "Halo kak Vini, saya {$m['nama']} (kode: $affiliate_kode).\n\n"
                                . "Saya mau cairkan komisi affiliate.\n"
                                . "Total pending saya: Rp " . number_format($total_pending, 0, ',', '.') . "\n\n"
                                . "Mohon dibantu prosesnya. Terima kasih!"
                            ),
        'referrals' => $referrals,
    ];
}

json_ok([
    'profile'   => $profile,
    'materi'    => $materi,
    'affiliate' => $affiliate,
]);
