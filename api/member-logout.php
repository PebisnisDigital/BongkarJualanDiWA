<?php
/**
 * ENDPOINT: POST /api/member-logout.php
 * Hapus session member.
 */

require_once __DIR__ . '/member-auth.php';

$m = get_member_from_session();
if ($m) {
    log_activity(null, 'MEMBER_LOGOUT', (int) $m['member_id'], "Member: {$m['nama']}");
}

member_logout();
json_ok(['redirect' => '/member/login.html']);
