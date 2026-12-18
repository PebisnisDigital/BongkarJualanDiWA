<?php
if (PHP_SAPI !== 'cli') exit(1);
require '/var/www/html/api/db.php';
try {
    $pdo = db();
    $ddl = file_get_contents(__DIR__ . '/schema.sql');
    foreach (explode(';', $ddl) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
    if (!$pdo->query('SELECT 1 FROM admin_users LIMIT 1')->fetchColumn()) {
        $password = getenv('BOOTSTRAP_ADMIN_PASSWORD') ?: '';
        if (strlen($password) < 24) throw new RuntimeException('Strong bootstrap credential required');
        $stmt = $pdo->prepare("INSERT IGNORE INTO admin_users (username,password_hash,nama,role) VALUES ('admin',?,'Administrator','SUPER')");
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT)]);
    }
    fwrite(STDOUT, "Bongkarwa schema ready\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Bongkarwa startup configuration/schema failed (' . $e->getCode() . ")\n");
    exit(1);
}
