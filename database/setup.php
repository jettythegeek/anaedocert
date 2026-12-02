<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/config.php';

try {
    $dsnServer = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
    $pdo = new PDO($dsnServer, DB_USERNAME, DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', DB_DATABASE);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbName}`");

    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    if ($schemaSql === false) {
        throw new RuntimeException('Unable to read schema.sql');
    }
    foreach (array_filter(array_map('trim', explode(';', $schemaSql))) as $stmt) {
        if ($stmt !== '' && !str_starts_with($stmt, '--')) {
            $pdo->exec($stmt);
        }
    }

    $seedSql = file_get_contents(__DIR__ . '/seed.sql');
    if ($seedSql === false) {
        throw new RuntimeException('Unable to read seed.sql');
    }
    foreach (array_filter(array_map('trim', explode(';', $seedSql))) as $stmt) {
        if ($stmt !== '' && !str_starts_with($stmt, '--')) {
            $pdo->exec($stmt);
        }
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO admins (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([
            'Academy Administrator',
            'admin@anaedogroup.net',
            password_hash('GladAdmin@2026', PASSWORD_DEFAULT),
        ]);
        echo "Default admin created: admin@anaedogroup.net / GladAdmin@2026\n";
    } else {
        echo "Admin table already populated ({$count} admin(s)).\n";
    }

    echo "Database `{$dbName}` initialized successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Setup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
