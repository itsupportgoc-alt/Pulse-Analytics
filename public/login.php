<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;

Auth::boot();

if (Auth::check()) {
    redirect_to('index.php');
}

// Fresh install: send the user to the setup page instead of a dead login form.
try {
    $hasUsers = (int) Database::value('SELECT COUNT(*) FROM admin_users');
} catch (Throwable) {
    $hasUsers = 0;
    View::render('auth/login', ['error' => 'Database not initialised. Import database/schema.sql and check config/config.php.'], 'auth');
    exit;
}
if ($hasUsers === 0) {
    redirect_to('setup.php');
}

$error = '';
$notice = isset($_GET['timeout']) ? 'Your session expired. Please sign in again.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $email = (string) ($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Email and password are required.';
    } else {
        $result = Auth::attempt($email, $password);
        if ($result['ok']) {
            $target = $_SESSION['intended_url'] ?? '';
            unset($_SESSION['intended_url']);
            if (is_string($target) && str_starts_with($target, '/') && !str_starts_with($target, '//')) {
                header('Location: ' . $target);
                exit;
            }
            redirect_to('index.php');
        }
        $error = $result['message'];
    }
}

$GLOBALS['pageTitle'] = 'Sign in';
View::render('auth/login', ['error' => $error, 'notice' => $notice], 'auth');
