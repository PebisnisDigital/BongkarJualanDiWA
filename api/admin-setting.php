<?php
/**
 * ENDPOINT: /api/admin-setting.php
 *
 * GET  → return semua setting yang boleh diedit admin
 * POST → update setting (multiple keys sekaligus)
 *
 * INPUT POST: form-encoded {kunci1: nilai1, kunci2: nilai2, ...}
 * OUTPUT: { ok, settings: {...} }
 */

require_once __DIR__ . '/admin-auth.php';

$admin = require_admin();

// Whitelist key yg boleh diedit dari UI (anti tamper)
$EDITABLE_KEYS = [
    'harga_reguler',
    'harga_vip',
    'komisi_reguler_persen',
    'komisi_vip_persen',
    'affiliate_eligible_paket',
    'rekening_bca_no',
    'rekening_bca_atas',
    'rekening_mandiri_no',
    'rekening_mandiri_atas',
    'admin_wa',
    'site_name',
    'site_tagline',
    'landing_harga_reguler_old', // angka REGULER yg HARDCODED di bundle index.html → di-replace dgn harga_reguler current
    'landing_harga_vip_old',     // angka VIP yg hardcoded
];

// =====================================================
// GET: Return semua setting (yang ada di DB + yang ada di whitelist)
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = db()->query('SELECT kunci, nilai, deskripsi FROM setting ORDER BY kunci');
    $rows = $stmt->fetchAll();

    // Index by kunci
    $settings = [];
    foreach ($rows as $r) {
        $settings[$r['kunci']] = [
            'nilai'     => $r['nilai'],
            'deskripsi' => $r['deskripsi'],
            'editable'  => in_array($r['kunci'], $EDITABLE_KEYS, true),
        ];
    }

    json_ok([
        'settings'        => $settings,
        'editable_keys'   => $EDITABLE_KEYS,
    ]);
}

// =====================================================
// POST: Update setting
// =====================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

$updated = [];
$errors  = [];

try {
    db()->beginTransaction();

    foreach ($_POST as $kunci => $nilai) {
        $kunci = clean($kunci);

        // Skip kalau bukan key yg boleh diedit
        if (!in_array($kunci, $EDITABLE_KEYS, true)) continue;

        $nilai = is_string($nilai) ? trim($nilai) : (string) $nilai;

        // Validasi per-key
        if (in_array($kunci, ['harga_reguler', 'harga_vip'], true)) {
            $n = (int) preg_replace('/\D/', '', $nilai);
            if ($n < 1000) {
                $errors[$kunci] = 'Harga minimal Rp 1.000';
                continue;
            }
            $nilai = (string) $n;
        }
        if (in_array($kunci, ['komisi_reguler_persen', 'komisi_vip_persen'], true)) {
            $n = (int) $nilai;
            if ($n < 0 || $n > 100) {
                $errors[$kunci] = 'Persen harus 0–100';
                continue;
            }
            $nilai = (string) $n;
        }
        if ($kunci === 'affiliate_eligible_paket') {
            if (!in_array($nilai, ['REGULER', 'VIP', 'BOTH'], true)) {
                $errors[$kunci] = 'Harus REGULER, VIP, atau BOTH';
                continue;
            }
        }
        if ($kunci === 'admin_wa') {
            $nilai = preg_replace('/\D/', '', $nilai);
            if (!preg_match('/^628\d{7,12}$/', $nilai)) {
                $errors[$kunci] = 'Format WA harus 628xxxxxxxxx (10–15 digit)';
                continue;
            }
        }

        $stmt = db()->prepare(
            'INSERT INTO setting (kunci, nilai) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
        );
        $stmt->execute([$kunci, $nilai]);
        $updated[$kunci] = $nilai;
    }

    if (!empty($errors)) {
        db()->rollBack();
        json_error('Validasi gagal pada beberapa field', 400, ['fields' => $errors]);
    }

    db()->commit();

    log_activity($admin['id'], 'UPDATE_SETTING', null, 'Updated keys: ' . implode(', ', array_keys($updated)));

    json_ok([
        'updated' => $updated,
        'message' => count($updated) . ' setting berhasil di-update',
    ]);

} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[SETTING UPDATE ERROR] ' . $e->getMessage());
    json_error('Gagal simpan setting. Coba lagi.', 500);
}
