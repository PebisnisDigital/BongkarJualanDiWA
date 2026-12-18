<?php
/**
 * ENDPOINT: POST /api/daftar.php
 *
 * Terima form pendaftaran dari daftar.html, simpan ke database,
 * generate kode unik, dan return URL konfirmasi.
 *
 * INPUT (POST):
 *   WAJIB:
 *   - nama         (string, min 2, max 100)
 *   - no_wa        (string, format 08xx atau 628xx)
 *   - email        (string, valid email)
 *
 *   OPTIONAL:
 *   - kota         (string)                    — default: "-"
 *   - paket        ("REGULER" | "VIP")         — default: "REGULER"
 *   - ref_kode     (string)                    — kode affiliate referrer
 *   - bank_pilihan (string)                    — bank yg user mau pakai (dari modal LP)
 *   - source       ("direct" | "modal_lp")     — sumber pendaftaran (default: "direct")
 *
 * OUTPUT (JSON):
 *   Sukses:  { ok: true, kode_unik: "...", redirect: "/konfirmasi.html?kode=..." }
 *   Gagal:   { ok: false, error: "...", fields?: { nama: "...", no_wa: "..." } }
 */

require_once __DIR__ . '/helpers.php';

// =====================================================
// 1. GUARD: Method & Origin
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

check_origin();
if (getenv('BONGKARWA_CHECKOUT_ENABLED') !== '1') {
    json_error('Pendaftaran dan pembayaran belum dibuka.', 503);
}

// =====================================================
// 2. AMBIL & VALIDASI INPUT
// =====================================================

$nama         = clean($_POST['nama']         ?? '');
$no_wa        = clean($_POST['no_wa']        ?? '');
$email        = clean($_POST['email']        ?? '');
$kota         = clean($_POST['kota']         ?? '-');
$paket        = clean($_POST['paket']        ?? 'REGULER');
$ref_kode     = clean($_POST['ref_kode']     ?? '');
$bank_pilihan = clean($_POST['bank_pilihan'] ?? '');
$source       = clean($_POST['source']       ?? 'direct');
$kupon_kode   = strtoupper(clean($_POST['kupon_kode'] ?? ''));

// Field WAJIB minimal: nama, no_wa, email
$errors = [];

if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
    $errors['nama'] = 'Nama minimal 2 karakter, maksimal 100';
}
if (!valid_wa($no_wa)) {
    $errors['no_wa'] = 'Format WA tidak valid. Contoh: 08123456789';
}
if (!valid_email($email)) {
    $errors['email'] = 'Email tidak valid';
}

// kota: optional. Kalau kosong, set jadi "-"
if (mb_strlen($kota) === 0) {
    $kota = '-';
}

// paket: kalau invalid, fallback ke REGULER (jangan reject)
if (!in_array($paket, ['REGULER', 'VIP'], true)) {
    $paket = 'REGULER';
}

if (!empty($errors)) {
    json_error('Validasi gagal', 400, ['fields' => $errors]);
}

// =====================================================
// 3. NORMALISASI
// =====================================================

$wa_norm = normalize_wa($no_wa);

// =====================================================
// 4. CEK DUPLIKASI WA
// =====================================================

$stmt = db()->prepare(
    "SELECT id, kode_unik, status FROM pendaftar
     WHERE no_wa = ? AND status IN ('PENDING', 'LUNAS')
     ORDER BY id DESC LIMIT 1"
);
$stmt->execute([$wa_norm]);
$existing = $stmt->fetch();

if ($existing) {
    if ($existing['status'] === 'LUNAS') {
        json_error(
            'Nomor WA ini sudah terdaftar sebagai member aktif. Hubungi admin kalau lupa akses.',
            409,
            ['kode_unik' => $existing['kode_unik']]
        );
    }
    // Status PENDING — arahkan user ke konfirmasi yang sudah ada
    json_ok([
        'kode_unik'   => $existing['kode_unik'],
        'is_existing' => true,
        'redirect'    => '/konfirmasi.html?kode=' . urlencode($existing['kode_unik']),
        'message'     => 'Pendaftaran kamu sebelumnya masih PENDING. Lanjutkan pembayaran.',
    ]);
}

// =====================================================
// 5. HITUNG NOMINAL
// =====================================================

$harga_dasar = (int) get_setting(
    $paket === 'VIP' ? 'harga_vip' : 'harga_reguler',
    $paket === 'VIP' ? 590000 : 97000
);

// =====================================================
// 5b. APPLY KUPON (kalau ada)
// =====================================================
$kupon_id        = null;
$kupon_kode_used = null;
$diskon_nominal  = 0;

if ($kupon_kode !== '') {
    $stmt = db()->prepare("SELECT * FROM kupon WHERE UPPER(kode) = ? AND aktif = 1 LIMIT 1");
    $stmt->execute([$kupon_kode]);
    $k = $stmt->fetch();

    if ($k) {
        $now = date('Y-m-d H:i:s');
        $valid = true;

        if ($k['berlaku_dari']   && $k['berlaku_dari']   > $now) $valid = false;
        if ($k['berlaku_sampai'] && $k['berlaku_sampai'] < $now) $valid = false;
        if ((int)$k['limit_pakai'] > 0 && (int)$k['total_dipakai'] >= (int)$k['limit_pakai']) $valid = false;
        if ($k['paket_eligible'] !== 'BOTH' && $k['paket_eligible'] !== $paket) $valid = false;
        if ((int)$k['min_pembelian'] > 0 && $harga_dasar < (int)$k['min_pembelian']) $valid = false;

        if ($valid) {
            $diskon = $k['jenis'] === 'PERSEN'
                ? (int) round(($harga_dasar * (int)$k['nilai']) / 100)
                : (int) $k['nilai'];
            if ((int)$k['max_diskon'] > 0 && $diskon > (int)$k['max_diskon']) $diskon = (int) $k['max_diskon'];
            if ($diskon > $harga_dasar) $diskon = $harga_dasar;

            $kupon_id        = (int) $k['id'];
            $kupon_kode_used = $k['kode'];
            $diskon_nominal  = $diskon;
        }
    }
}

$harga_setelah_diskon = $harga_dasar - $diskon_nominal;

// =====================================================
// 6. GENERATE KODE UNIK
// =====================================================

$kode_unik = generate_kode_unik();
$stmt = db()->prepare('SELECT id FROM pendaftar WHERE kode_unik = ? LIMIT 1');
$stmt->execute([$kode_unik]);
while ($stmt->fetch()) {
    $kode_unik = generate_kode_unik();
    $stmt->execute([$kode_unik]);
}

// =====================================================
// 7. INSERT KE DATABASE
// =====================================================

try {
    db()->beginTransaction();

    $stmt = db()->prepare(
        'INSERT INTO pendaftar
         (kode_unik, nama, no_wa, email, kota, paket, nominal,
          ref_kode, kupon_id, kupon_kode, diskon_nominal, harga_sebelum_diskon, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $kode_unik, $nama, $wa_norm, $email, $kota, $paket,
        $harga_setelah_diskon,
        $ref_kode ?: null,
        $kupon_id, $kupon_kode_used, $diskon_nominal, $harga_dasar,
        'PENDING',
    ]);

    $pendaftar_id = (int) db()->lastInsertId();

    // Tambah kode unik 3 digit terakhir ID ke nominal (untuk verifikasi pembayaran)
    $nominal_final = nominal_with_kode($harga_setelah_diskon, $pendaftar_id);
    $stmt2 = db()->prepare('UPDATE pendaftar SET nominal = ? WHERE id = ?');
    $stmt2->execute([$nominal_final, $pendaftar_id]);

    // Increment kupon usage counter
    if ($kupon_id) {
        db()->prepare("UPDATE kupon SET total_dipakai = total_dipakai + 1 WHERE id = ?")->execute([$kupon_id]);
    }

    db()->commit();

    log_activity(
        null,
        'PENDAFTARAN_BARU',
        $pendaftar_id,
        sprintf(
            'Source: %s | Nama: %s | Paket: %s | Harga awal: Rp%s | Diskon: Rp%s (%s) | Total: Rp%s | Bank: %s',
            $source ?: 'direct', $nama, $paket,
            number_format($harga_dasar, 0, ',', '.'),
            number_format($diskon_nominal, 0, ',', '.'),
            $kupon_kode_used ?: '-',
            number_format($nominal_final, 0, ',', '.'),
            $bank_pilihan ?: '-'
        )
    );

    // ============ Build WA message dengan nominal lengkap ============
    $admin_wa_num = preg_replace('/\D/', '', get_setting('admin_wa', '6281237523626'));
    $nominal_fmt = 'Rp ' . number_format($nominal_final, 0, ',', '.');

    $msg = "Hallo kak Vini, Saya $nama, mau daftar kelas PEBISNIS.DIGITAL.\n\n";
    $msg .= "Ini datanya:\n\n";
    $msg .= "Nama : $nama\n";
    $msg .= "Email : $email\n";
    $msg .= "WA : $no_wa\n";
    $msg .= "Paket : $paket\n";
    if ($bank_pilihan) $msg .= "Transfer Ke : $bank_pilihan\n";
    $msg .= "\n*TOTAL TRANSFER: $nominal_fmt*\n";
    if ($diskon_nominal > 0) {
        $msg .= "(Harga asli: Rp " . number_format($harga_dasar, 0, ',', '.')
              . " | Diskon kupon $kupon_kode_used: -Rp " . number_format($diskon_nominal, 0, ',', '.') . ")\n";
    }
    $msg .= "Kode unik di nominal (jangan dibulatkan): " . sprintf('%03d', $pendaftar_id % 1000) . "\n";
    $msg .= "\nMohon segera diproses ya kak.";

    $wa_link = 'https://wa.me/' . $admin_wa_num . '?text=' . rawurlencode($msg);

    json_ok([
        'kode_unik'             => $kode_unik,
        'pendaftar_id'          => $pendaftar_id,
        'paket'                 => $paket,
        'harga_dasar'           => $harga_dasar,
        'harga_dasar_fmt'       => 'Rp ' . number_format($harga_dasar, 0, ',', '.'),
        'diskon_nominal'        => $diskon_nominal,
        'diskon_fmt'            => 'Rp ' . number_format($diskon_nominal, 0, ',', '.'),
        'kupon_kode_used'       => $kupon_kode_used,
        'nominal_final'         => $nominal_final,
        'nominal_final_fmt'     => $nominal_fmt,
        'kode_pembayaran'       => sprintf('%03d', $pendaftar_id % 1000),
        'wa_link'               => $wa_link,
        'wa_message'            => $msg,
    ]);

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[DAFTAR INSERT ERROR] ' . $e->getMessage());
    json_error('Gagal simpan pendaftaran. Coba lagi sebentar.', 500);
}
