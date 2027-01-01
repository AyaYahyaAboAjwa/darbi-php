<?php
// Creates or updates the database. Safe to run again: each migration runs once.
//   C:\xampp\php\php.exe database\setup.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/db.php';

$name = config('db_name');
if (!preg_match('/^\w+$/', $name)) {
    exit("The database name may contain only letters, digits and _\n");
}
db(false)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
db()->exec("USE `$name`");
db()->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');

$applied = query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
foreach (glob(__DIR__ . '/migrations/*.sql') as $file) {
    $migration = basename($file);
    if (in_array($migration, $applied, true)) {
        continue;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        db()->exec($statement);
    }
    query('INSERT INTO migrations (name) VALUES (?)', [$migration]);
    echo "Applied $migration\n";
}

require __DIR__ . '/seed.php';
echo "The database \"$name\" is ready.\n";
