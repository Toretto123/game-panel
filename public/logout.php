<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('A kijelentkezéshez POST kérés szükséges.');
}
verify_csrf();
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
if ($userId !== null) {
    log_activity($userId, 'logout', 'Kijelentkezés');
}
$_SESSION = [];
session_regenerate_id(true);
redirect('/login.php');
