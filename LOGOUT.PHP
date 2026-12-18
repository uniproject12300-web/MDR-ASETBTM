<?php
// Mulakan sesi supaya data login boleh dipadam sepenuhnya.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Padam kandungan sesi dan cookie supaya halaman admin tidak login semula secara automatik.
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

// Kembali ke LOGIN.PHP dalam folder projek semasa.
$projectPath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if (str_ends_with(strtoupper($projectPath), '/STAFF')) {
    $projectPath = dirname($projectPath);
}
header('Location: ' . ($projectPath ?: '') . '/LOGIN.PHP');
exit();
?>