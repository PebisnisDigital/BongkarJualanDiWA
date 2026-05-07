<?php
/**
 * ENDPOINT: GET/POST /api/member-validate.php?t=TOKEN
 *
 * Validate token member. Return basic info.
 * Dipakai oleh:
 *   - Halaman /member/ saat load (validate sebelum render dashboard)
 *   - Halaman materi (auth-guard) untuk cek apakah token masih valid
 *
 * Output (sukses):
 *   { ok: true, member: { nama, paket, affiliate_kode } }
 * Output (gagal):
 *   { ok: false, error: "..." }
 */

require_once __DIR__ . '/member-auth.php';

// resolve_member() try session first, then token URL (one-click magic link).
$m = resolve_member();
if (!$m) {
    json_error('Belum login atau session habis', 401, ['redirect' => '/member/login.html']);
}

touch_member_login((int) $m['member_id']);

json_ok([
    'member' => [
        'nama'           => $m['nama'],
        'paket'          => $m['member_paket'],
        'affiliate_kode' => $m['affiliate_kode'],
        'kode_unik'      => $m['kode_unik'],
    ],
]);
