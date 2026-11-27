<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/functions.php';

mulai_sesi();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

header('Location: login.php');
exit;
