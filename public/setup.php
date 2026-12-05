<?php

declare(strict_types=1);

/**
 * First-run administrator creation. Automatically disabled once an account exists.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;

Auth::boot();

try {
    $hasUsers = (int) Database::value('SELECT COUNT(*) FROM admin_users');
} catch (Throwable $e) {
    http_response_code(500);
    View::render('auth/login', ['error' => 'Database not initialised. Import database/schema.sql first, then reload this page.'], 'auth');
    exit;
}

if ($hasUsers > 0) {
    redirect_to('login.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if ($name === '' || mb_strlen($name) > 100) {
        $error = 'Please enter your name.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 10) {
        $error = 'Password must be at least 10 characters long.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Passwords do not match.';
    } else {
        Database::insert('admin_users', [
            'name'          => $name,
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role'          => 'admin',
            'is_active'     => 1,
            'created_at'    => now(),
        ]);
        Audit::log('admin_created', 'admin_user', (string) Database::pdo()->lastInsertId(), 'Initial administrator created via setup');
        flash('success', 'Administrator created. Sign in to continue.');
        redirect_to('login.php');
    }
}

$GLOBALS['pageTitle'] = 'Setup';
View::render('auth/setup', ['error' => $error], 'auth');
