<?php
/**
 * ENDPOINT: GET /api/public-settings.php
 *
 * Return public-safe setting (harga, brand, rekening) — tanpa auth.
 * Dipakai oleh modal landing untuk sync harga real-time dengan admin setting.
 *
 * SAFE TO PUBLIC: tidak return password, secret, atau internal config.
 */

require_once __DIR__ . '/helpers.php';

header('Cache-Control: public, max-age=60'); // cache 1 menit di client

$harga_reguler = (int) get_setting('harga_reguler', 97000);
$harga_vip     = (int) get_setting('harga_vip', 590000);

json_ok([
    'checkout_enabled' => getenv('BONGKARWA_CHECKOUT_ENABLED') === '1',
    'harga_reguler'     => $harga_reguler,
    'harga_reguler_fmt' => 'Rp ' . number_format($harga_reguler, 0, ',', '.'),
    'harga_vip'         => $harga_vip,
    'harga_vip_fmt'     => 'Rp ' . number_format($harga_vip, 0, ',', '.'),
    // Angka HARDCODED di landing bundle yang akan di-replace (admin set di setting)
    'landing_harga_reguler_old' => (int) get_setting('landing_harga_reguler_old', 97000),
    'landing_harga_vip_old'     => (int) get_setting('landing_harga_vip_old', 590000),
    'site_name'         => get_setting('site_name', 'PEBISNIS.DIGITAL'),
    'admin_wa'          => preg_replace('/\D/', '', get_setting('admin_wa', '6281237523626')),
    'rekening' => [
        'bca' => [
            'no'   => get_setting('rekening_bca_no', ''),
            'atas' => get_setting('rekening_bca_atas', 'VINI J.'),
        ],
        'mandiri' => [
            'no'   => get_setting('rekening_mandiri_no', ''),
            'atas' => get_setting('rekening_mandiri_atas', 'VINI J.'),
        ],
    ],
]);
