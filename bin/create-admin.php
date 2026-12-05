<?php

declare(strict_types=1);

/**
 * Create an additional administrator (or reset a password).
 *
 *   php bin/create-admin.php --email=user@example.com --password=Secret123 --name="Jane"
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/i', $arg, $m)) {
        $args[$m[1]] = $m[2] ?? '';
    }
}

$email = strtolower(trim((string) ($args['email'] ?? '')));
$password = (string) ($args['password'] ?? '');
$name = trim((string) ($args['name'] ?? 'Administrator'));
$role = ($args['role'] ?? 'admin') === 'viewer' ? 'viewer' : 'admin';

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Valid --email required.\n");
    exit(1);
}
if (strlen($password) < 10) {
    fwrite(STDERR, "Password must be at least 10 characters.\n");
    exit(1);
}

$existing = Database::one('SELECT id FROM admin_users WHERE email = ?', [$email]);
if ($existing) {
    Database::update('admin_users', [
        'name' => $name,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
        'is_active' => 1,
        'failed_attempts' => 0,
        'locked_until' => null,
        'updated_at' => now(),
    ], 'id = ?', [$existing['id']]);
    echo "Updated existing administrator {$email}\n";
} else {
    Database::insert('admin_users', [
        'name' => $name,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
        'is_active' => 1,
        'created_at' => now(),
    ]);
    echo "Created administrator {$email}\n";
}
