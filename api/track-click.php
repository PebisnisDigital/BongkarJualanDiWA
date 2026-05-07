<?php
/**
 * ENDPOINT: GET /api/track-click.php?ref=KODE
 *
 * Log klik link affiliate ke log_aktivitas (aksi=AFFILIATE_CLICK).
 * Dipanggil dari landing page (sebagai pixel <img> atau fetch) saat user buka URL
 * dengan ?ref=KODE.
 *
 * Return: 1x1 transparent GIF (bisa di-embed sebagai <img src="...">)
 *
 * Anti-spam: dedup berdasarkan IP + member_id dalam 1 jam (1 IP = 1 klik per jam per affiliate).
 */

require_once __DIR__ . '/helpers.php';

$ref = clean($_GET['ref'] ?? '');

// Helper: kirim 1x1 transparent GIF dan exit
function send_pixel(): void {
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

if (!$ref) send_pixel();

try {
    // Lookup member by affiliate_kode
    $stmt = db()->prepare("SELECT id FROM member WHERE affiliate_kode = ? AND aktif = 1 LIMIT 1");
    $stmt->execute([$ref]);
    $member = $stmt->fetch();

    if ($member) {
        $member_id = (int) $member['id'];
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';

        // Anti-dedup: 1 IP = 1 klik per jam per affiliate
        $skip = false;
        if ($ip) {
            $stmt = db()->prepare(
                "SELECT id FROM log_aktivitas
                 WHERE aksi = 'AFFILIATE_CLICK'
                   AND target_id = ?
                   AND ip_address = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
                 LIMIT 1"
            );
            $stmt->execute([$member_id, $ip]);
            if ($stmt->fetch()) $skip = true;
        }

        if (!$skip) {
            $detail = sprintf(
                'UA: %s | Referer: %s',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '-', 0, 150),
                substr($_SERVER['HTTP_REFERER']    ?? '-', 0, 150)
            );
            log_activity(null, 'AFFILIATE_CLICK', $member_id, $detail);
        }
    }
} catch (Exception $e) {
    error_log('[TRACK CLICK ERROR] ' . $e->getMessage());
}

send_pixel();
