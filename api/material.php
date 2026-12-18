<?php
require_once __DIR__ . '/member-auth.php';
$allowed = ['MateriUtama','MATERIUPDATE','bonus1','bonus2','bonus3','bonus4','bonus5','bonus6','bonus7'];
$key = $_GET['file'] ?? '';
if (!is_string($key) || !in_array($key, $allowed, true)) { http_response_code(404); exit; }
header('Cache-Control: private, no-store');
if (!resolve_member()) { header('Location: /member/login.html', true, 303); exit; }
header('Content-Type: text/html; charset=utf-8');
readfile('/opt/bongkarwa/material/' . $key . '.html');
