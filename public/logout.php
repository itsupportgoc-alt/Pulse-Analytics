<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;

Auth::boot();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::verify()) {
    $user = Auth::user();
    if ($user) {
        Audit::log('logout', 'admin_user', (string) $user['id'], 'User signed out');
    }
    Auth::logout();
}

redirect_to('login.php');
