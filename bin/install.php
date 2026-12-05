<?php

declare(strict_types=1);

/**
 * CLI installer.
 *
 *   php bin/install.php --email=admin@example.com --password=Secret123 --name="Admin"
 *   php bin/install.php --fresh           (drops and recreates all analytics tables)
 *
 * Creates the database if missing, imports database/schema.sql and creates the
 * first administrator account when none exists.
 */

if (PHP_SAPI !== 'cli') {
    exit("This installer must be run from the command line.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/i', $arg, $m)) {
        $args[$m[1]] = $m[2] ?? '1';
    }
}

$db = (array) config('db');
$dbName = (string) ($db['name'] ?? '');
if ($dbName === '') {
    fwrite(STDERR, "Database name missing in config/config.php\n");
    exit(1);
}

$dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], (int) $db['port'], $db['charset'] ?? 'utf8mb4');
$pdo = new PDO($dsn, (string) $db['user'], (string) $db['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

if (isset($args['fresh'])) {
    $pdo->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '', $dbName) . '`');
    echo "Dropped existing database {$dbName}\n";
}

$pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE `' . str_replace('`', '', $dbName) . '`');
echo "Database ready: {$dbName}\n";

$schemaFile = BASE_PATH . '/database/schema.sql';
$sql = (string) file_get_contents($schemaFile);
$pdo->exec($sql);
echo "Schema imported.\n";

// Make settings / storage writable dirs exist.
foreach (['storage/logs', 'storage/cache', 'storage/reports', 'storage/tmp'] as $dir) {
    if (!is_dir(BASE_PATH . '/' . $dir)) {
        mkdir(BASE_PATH . '/' . $dir, 0775, true);
    }
}

$existing = Database::value('SELECT COUNT(*) FROM admin_users');
if ((int) $existing > 0) {
    echo "Administrator account already exists; leaving it untouched.\n";
} else {
    $email = strtolower(trim((string) ($args['email'] ?? '')));
    $password = (string) ($args['password'] ?? '');
    $name = trim((string) ($args['name'] ?? 'Administrator'));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Provide a valid --email=... to create the first administrator.\n");
        exit(1);
    }
    if (strlen($password) < 10) {
        fwrite(STDERR, "Provide --password=... with at least 10 characters.\n");
        exit(1);
    }
    Database::insert('admin_users', [
        'name'          => $name ?: 'Administrator',
        'email'         => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role'          => 'admin',
        'is_active'     => 1,
        'created_at'    => now(),
    ]);
    echo "Administrator created: {$email}\n";
}

echo "\nInstallation complete.\n";
echo "Start the dashboard:  php -S 127.0.0.1:8099 -t public\n";
