<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check() === null) {
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
}
redirect('/admin/login.php');
