<?php
/**
 * ENDPOINT: POST /api/admin-verifikasi.php
 *
 * Admin klik tombol "Verifikasi LUNAS" atau "Tolak" di dashboard.
 *
 * Saat LUNAS:
 *   1. Update pendaftar.status = LUNAS
 *   2. Insert ke tabel `member`:
 *      - generate token unik (akses ke halaman member)
 *      - generate affiliate_kode (semua member dapat, tapi hanya VIP eligible)
 *   3. Cek pendaftar.ref_kode:
 *      - kalau ada & referrer adalah VIP member: hitung & insert ke `affiliate_komisi`
 *      - REGULER buyer: komisi = 100% × harga_reguler
 *      - VIP buyer: komisi = 50% × harga_vip
 *   4. Generate WA notification message untuk admin kirim ke user
 *   5. Log aktivitas
 *
 * Saat DITOLAK:
 *   1. Update pendaftar.status = DITOLAK + catatan_admin (alasan)
 *   2. Log aktivitas
 *
 * INPUT (POST):
 *   - id      (int, wajib): id pendaftar
 *   - aksi    ("lunas" | "tolak"): jenis verifikasi
 *   - catatan (string, optional): catatan/alasan dari admin
 *
 * OUTPUT: { ok, member?, wa_link, wa_message }
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

$admin   = require_admin();
$id      = (int) ($_POST['id'] ?? 0);
$aksi    = clean($_POST['aksi'] ?? '');
$catatan = clean($_POST['catatan'] ?? '');

if ($id <= 0) json_error('ID pendaftar wajib', 400);
if (!in_array($aksi, ['lunas', 'tolak'], true)) {
    json_error('Aksi tidak valid (harus "lunas" atau "tolak")', 400);
}

// Get pendaftar
$stmt = db()->prepare('SELECT * FROM pendaftar WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$pendaftar = $stmt->fetch();

if (!$pendaftar) json_error('Pendaftar tidak ditemukan', 404);
if ($pendaftar['status'] === 'LUNAS') json_error('Pendaftar sudah LUNAS, tidak bisa diubah', 409);

// =====================================================
// AKSI: TOLAK
// =====================================================
if ($aksi === 'tolak') {
    $stmt = db()->prepare("UPDATE pendaftar SET status = 'DITOLAK', catatan_admin = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$catatan, $id]);

    log_activity($admin['id'], 'TOLAK_PENDAFTARAN', $id, "Alasan: " . ($catatan ?: '(tidak diisi)'));

    // Generate optional WA message ke user
    $wa_msg = "Halo {$pendaftar['nama']}, mohon maaf pendaftaran kamu di PEBISNIS.DIGITAL belum bisa kami konfirmasi.\n\n";
    if ($catatan) $wa_msg .= "Alasan: $catatan\n\n";
    $wa_msg .= "Silakan hubungi admin untuk klarifikasi atau pendaftaran ulang. Terima kasih.";

    $wa_link = 'https://wa.me/' . preg_replace('/\D/', '', $pendaftar['no_wa']) . '?text=' . urlencode($wa_msg);

    json_ok([
        'aksi'       => 'tolak',
        'wa_link'    => $wa_link,
        'wa_message' => $wa_msg,
    ]);
}

// =====================================================
// AKSI: LUNAS
// =====================================================
try {
    db()->beginTransaction();

    // 1. Update pendaftar status
    $stmt = db()->prepare("UPDATE pendaftar SET status = 'LUNAS', catatan_admin = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$catatan, $id]);

    // 2. Generate token & insert ke member (placeholder affiliate_kode dulu)
    $token = generate_token();
    $stmt = db()->prepare(
        "INSERT INTO member (pendaftar_id, token, affiliate_kode, paket, aktif)
         VALUES (?, ?, ?, ?, 1)"
    );
    $temp_kode = 'TMP' . substr(bin2hex(random_bytes(4)), 0, 8);
    $stmt->execute([$id, $token, $temp_kode, $pendaftar['paket']]);
    $member_id = (int) db()->lastInsertId();

    // 3. Update affiliate_kode dengan format proper (sekarang ID sudah ada)
    $affiliate_kode = generate_affiliate_kode($pendaftar['nama'], $member_id);
    // Pastikan unik (extremely rare collision)
    $tries = 0;
    while ($tries < 5) {
        $stmt = db()->prepare("SELECT id FROM member WHERE affiliate_kode = ? AND id != ? LIMIT 1");
        $stmt->execute([$affiliate_kode, $member_id]);
        if (!$stmt->fetch()) break;
        $affiliate_kode = generate_affiliate_kode($pendaftar['nama'], $member_id) . strtoupper(substr(bin2hex(random_bytes(1)), 0, 2));
        $tries++;
    }
    $stmt = db()->prepare('UPDATE member SET affiliate_kode = ? WHERE id = ?');
    $stmt->execute([$affiliate_kode, $member_id]);

    // 4. Cek referrer & buat komisi
    $komisi_record = null;
    if (!empty($pendaftar['ref_kode'])) {
        $stmt = db()->prepare(
            "SELECT m.id, m.affiliate_kode, m.paket, p.nama
             FROM member m
             JOIN pendaftar p ON p.id = m.pendaftar_id
             WHERE m.affiliate_kode = ? AND m.aktif = 1
             LIMIT 1"
        );
        $stmt->execute([$pendaftar['ref_kode']]);
        $referrer = $stmt->fetch();

        // Hanya VIP yg eligible jadi affiliate
        $eligible_paket = get_setting('affiliate_eligible_paket', 'VIP');
        if ($referrer && $referrer['paket'] === $eligible_paket) {
            // Hitung komisi
            if ($pendaftar['paket'] === 'REGULER') {
                $persen = (int) get_setting('komisi_reguler_persen', 100);
                $base   = (int) get_setting('harga_reguler', 97000);
            } else {
                $persen = (int) get_setting('komisi_vip_persen', 50);
                $base   = (int) get_setting('harga_vip', 590000);
            }
            $nominal_komisi = (int) round(($base * $persen) / 100);

            $stmt = db()->prepare(
                'INSERT INTO affiliate_komisi (member_id, pendaftar_id, nominal_komisi, status, catatan)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int) $referrer['id'],
                $id,
                $nominal_komisi,
                'PENDING',
                sprintf('Refer: %s | Paket dibeli: %s | %d%% × Rp%s', $pendaftar['nama'], $pendaftar['paket'], $persen, number_format($base, 0, ',', '.'))
            ]);
            $komisi_id = (int) db()->lastInsertId();

            $komisi_record = [
                'id'             => $komisi_id,
                'referrer_nama'  => $referrer['nama'],
                'referrer_kode'  => $referrer['affiliate_kode'],
                'nominal_komisi' => $nominal_komisi,
                'persen'         => $persen,
                'base_harga'     => $base,
            ];

            log_activity($admin['id'], 'KOMISI_DIBUAT', $komisi_id,
                sprintf('Refer dari %s | Komisi Rp%s untuk pendaftar #%d', $referrer['affiliate_kode'], number_format($nominal_komisi, 0, ',', '.'), $id));
        }
    }

    db()->commit();

    log_activity($admin['id'], 'VERIFIKASI_LUNAS', $id,
        sprintf('Member ID: %d | Affiliate kode: %s | Komisi: %s', $member_id, $affiliate_kode, $komisi_record ? 'Ya' : 'Tidak'));

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[VERIFIKASI ERROR] ' . $e->getMessage());
    json_error('Gagal proses verifikasi. Coba lagi.', 500);
}

// 5. Generate WA notification message untuk admin kirim ke user
$login_url  = SITE_URL . '/member/login.html';
$member_url = SITE_URL . '/member/?t=' . urlencode($token); // magic link (one-click login)

$wa_msg  = "Halo {$pendaftar['nama']}, terima kasih sudah daftar PEBISNIS.DIGITAL!\n\n";
$wa_msg .= "Pembayaran kamu sudah kami konfirmasi LUNAS ✅\n";
$wa_msg .= "Paket: {$pendaftar['paket']}\n\n";
$wa_msg .= "🔓 LOGIN ke Member Area:\n$login_url\n\n";
$wa_msg .= "Pakai data daftar kamu:\n";
$wa_msg .= "• Nama: {$pendaftar['nama']}\n";
$wa_msg .= "• Email: {$pendaftar['email']}\n";
$wa_msg .= "• No WA: {$pendaftar['no_wa']}\n\n";
$wa_msg .= "(Tidak butuh password — cukup ketik 3 data di atas sama persis)\n\n";
if ($pendaftar['paket'] === 'VIP') {
    $wa_msg .= "🎁 Bonus VIP: kamu aktif sebagai AFFILIATE.\n";
    $wa_msg .= "Kode affiliate: $affiliate_kode\n";
    $wa_msg .= "Detail komisi & link share ada di dashboard.\n\n";
}
$wa_msg .= "Selamat belajar! — Admin PEBISNIS.DIGITAL";

$wa_link = 'https://wa.me/' . preg_replace('/\D/', '', $pendaftar['no_wa']) . '?text=' . urlencode($wa_msg);

json_ok([
    'aksi'           => 'lunas',
    'member' => [
        'id'             => $member_id,
        'token'          => $token,
        'affiliate_kode' => $affiliate_kode,
        'member_url'     => $member_url,
    ],
    'komisi'     => $komisi_record,
    'wa_link'    => $wa_link,
    'wa_message' => $wa_msg,
]);
