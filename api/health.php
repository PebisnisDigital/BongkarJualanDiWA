<?php
require_once __DIR__ . '/helpers.php';
db()->query('SELECT 1 FROM setting LIMIT 1');
json_ok(['database' => 'ready']);
