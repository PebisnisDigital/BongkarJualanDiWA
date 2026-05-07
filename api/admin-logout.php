<?php
/**
 * ENDPOINT: POST /api/admin-logout.php
 * Hapus session admin.
 */

require_once __DIR__ . '/admin-auth.php';

$admin = get_admin_session();
if ($admin) {
    log_activity($admin['id'], 'LOGOUT', null, '');
}

admin_logout();
json_ok(['redirect' => '/admin/login.html']);
