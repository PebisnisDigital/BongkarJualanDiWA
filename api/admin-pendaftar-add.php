<?php
/**
 * ENDPOINT: POST /api/admin-pendaftar-add.php
 *
 * Admin manual create pendaftar (untuk kasus pembelian via channel offline /
 * marketplace yang belum auto-tertangkap form landing).
 *
 * INPUT (POST):
 *   - nama         (wajib)
 *   - no_wa        (wajib)
 *   - email        (wajib)
 *   - kota         (optional)
 *   - paket        (REGULER | VIP, default REGULER)
 *   - ref_kode     (optional — manual link ke affiliate_kode)
 *   - status       (PENDING | LUNAS, default PENDING) — kalau LUNAS, langsung jadi member
 *   - nominal_override (optional — kalau perlu override harga, mis. diskon)
 *   - catatan      (optional)
 *
 * OUTPUT: { ok, pendaftar_id, member?, redirect } atau { ok:false, error }
 */

require_once __DIR__ . '/admin-auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$admin = require_admin();

$nama       = clean($_POST['nama']  ?? '');
$no_wa      = clean($_POST['no_wa'] ?? '');
$email      = clean($_POST['email'] ?? '');
$kota       = clean($_POST['kota']  ?? '-');
$paket      = clean($_POST['paket'] ?? 'REGULER');
$ref_kode   = clean($_POST['ref_kode'] ?? '');
$status     = clean($_POST['status'] ?? 'PENDING');
$catatan    = clean($_POST['catatan'] ?? '');
$nominal_o  = (int) ($_POST['nominal_override'] ?? 0);

$errors = [];
if (mb_strlen($nama) < 2)        $errors['nama']  = 'Nama wajib (min 2 char)';
if (!valid_wa($no_wa))            $errors['no_wa'] = 'Format WA tidak valid';
if (!valid_email($email))         $errors['email'] = 'Email tidak valid';
if (!in_array($paket,  ['REGULER', 'VIP'], true))  $paket  = 'REGULER';
if (!in_array($status, ['PENDING', 'LUNAS'], true)) $status = 'PENDING';

if (!empty($errors)) json_error('Validasi gagal', 400, ['fields' => $errors]);

$wa_norm = normalize_wa($no_wa);

// Check duplicate
$stmt = db()->prepare("SELECT id, kode_unik FROM pendaftar WHERE no_wa = ? AND status IN ('PENDING','LUNAS') ORDER BY id DESC LIMIT 1");
$stmt->execute([$wa_norm]);
if ($existing = $stmt->fetch()) {
    json_error('Nomor WA ini sudah terdaftar (kode: '.$existing['kode_unik'].'). Hubungi admin untuk reset/ubah.', 409);
}

// Hitung nominal
$harga = $nominal_o > 0
    ? $nominal_o
    : (int) get_setting($paket === 'VIP' ? 'harga_vip' : 'harga_reguler', $paket === 'VIP' ? 590000 : 97000);

$kode_unik = generate_kode_unik();

try {
    db()->beginTransaction();

    // Insert pendaftar
    $stmt = db()->prepare(
        "INSERT INTO pendaftar (kode_unik, nama, no_wa, email, kota, paket, nominal, ref_kode, status, catatan_admin)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $kode_unik, $nama, $wa_norm, $email, $kota ?: '-', $paket, $harga,
        $ref_kode ?: null, $status,
        '[Manual add by admin '.$admin['username'].'] ' . ($catatan ?: '-')
    ]);
    $pid = (int) db()->lastInsertId();

    // Update nominal dengan kode unik (3 digit terakhir ID)
    $nominal_final = nominal_with_kode($harga, $pid);
    db()->prepare("UPDATE pendaftar SET nominal = ? WHERE id = ?")->execute([$nominal_final, $pid]);

    $member_data = null;

    // Kalau langsung LUNAS, bikin member + komisi (cascade logic seperti admin-verifikasi)
    if ($status === 'LUNAS') {
        $token = generate_token();
        db()->prepare(
            "INSERT INTO member (pendaftar_id, token, affiliate_kode, paket, aktif) VALUES (?, ?, ?, ?, 1)"
        )->execute([$pid, $token, 'TMP'.bin2hex(random_bytes(4)), $paket]);
        $mid = (int) db()->lastInsertId();
        $aff_kode = generate_affiliate_kode($nama, $mid);
        db()->prepare("UPDATE member SET affiliate_kode = ? WHERE id = ?")->execute([$aff_kode, $mid]);

        // Komisi affiliate kalau ada referrer eligible
        if ($ref_kode) {
            $stmt = db()->prepare(
                "SELECT m.id, m.paket FROM member m WHERE m.affiliate_kode = ? AND m.aktif = 1 LIMIT 1"
            );
            $stmt->execute([$ref_kode]);
            if ($referrer = $stmt->fetch()) {
                $eligible = get_setting('affiliate_eligible_paket', 'VIP');
                if ($referrer['paket'] === $eligible) {
                    $persen = $paket === 'VIP'
                        ? (int) get_setting('komisi_vip_persen', 50)
                        : (int) get_setting('komisi_reguler_persen', 100);
                    $base = $paket === 'VIP'
                        ? (int) get_setting('harga_vip', 590000)
                        : (int) get_setting('harga_reguler', 97000);
                    $komisi = (int) round(($base * $persen) / 100);
                    db()->prepare(
                        "INSERT INTO affiliate_komisi (member_id, pendaftar_id, nominal_komisi, status, catatan)
                         VALUES (?, ?, ?, 'PENDING', ?)"
                    )->execute([
                        (int) $referrer['id'], $pid, $komisi,
                        sprintf('Manual add | Refer: %s | Paket: %s | %d%% × Rp%s',
                            $nama, $paket, $persen, number_format($base, 0, ',', '.'))
                    ]);
                }
            }
        }

        $member_data = [
            'id'             => $mid,
            'token'          => $token,
            'affiliate_kode' => $aff_kode,
            'member_url'     => SITE_URL . '/member/?t=' . urlencode($token),
        ];
    }

    db()->commit();

    log_activity($admin['id'], 'MANUAL_ADD_PENDAFTAR', $pid,
        sprintf('Nama: %s | Paket: %s | Status: %s | Nominal: Rp%s | Ref: %s',
            $nama, $paket, $status, number_format($nominal_final, 0, ',', '.'), $ref_kode ?: '-'));

    json_ok([
        'pendaftar_id' => $pid,
        'kode_unik'    => $kode_unik,
        'member'       => $member_data,
    ]);

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[ADMIN ADD] ' . $e->getMessage());
    json_error('Gagal simpan pendaftar', 500);
}
