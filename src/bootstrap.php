<?php
declare(strict_types=1);

use GamePanel\Database;

require_once __DIR__ . '/Database.php';

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = dirname(__DIR__) . '/config.local.php';
        if (!is_file($file)) {
            http_response_code(503);
            exit('A weboldal beállítása hiányos. A config.local.php fájl még nincs létrehozva.');
        }
        $config = require $file;
        if (!is_array($config)) {
            throw new RuntimeException('Hibás konfigurációs fájl.');
        }
    }

    return $config;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verify_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Érvénytelen kérés. Frissítsd az oldalt.');
    }
}

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    $query = Database::connection()->prepare(
        'SELECT id, username, email, role FROM users WHERE id = ?'
    );
    $query->execute([(int) $_SESSION['user_id']]);
    $user = $query->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('/login.php');
    }

    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Nincs jogosultságod ehhez az oldalhoz.');
    }

    return $user;
}

function log_activity(?int $userId, string $event, string $details = ''): void
{
    $query = Database::connection()->prepare(
        'INSERT INTO activity_logs (user_id, event_type, details) VALUES (?, ?, ?)'
    );
    $query->execute([$userId, $event, substr($details, 0, 255)]);
}

function flashes(): array
{
    $messages = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $messages;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flashes'][] = [$message, $type];
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('gamepanel_session');
session_set_cookie_params([
    'httponly' => true,
    'secure' => str_starts_with((string) (app_config()['base_url'] ?? ''), 'https://'),
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();
