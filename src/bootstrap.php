<?php
declare(strict_types=1);

use GamePanel\Database;
use GamePanel\RemoteAgent;
require_once dirname(__DIR__) . '/vendor/autoload.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

function app_config(): array
{
    static $config;
    if ($config === null) {
        $file = getenv('GAMEPANEL_CONFIG') ?: dirname(__DIR__) . '/config.local.php';
        if (!is_file($file)) {
            throw new RuntimeException('Missing private config.local.php. Copy config.example.php and configure it.');
        }
        $config = require $file;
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
    $provided = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), $provided)) {
        http_response_code(400);
        exit('Érvénytelen kérés. Frissítsd az oldalt.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = [$message, $type];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    if (!isset($_SESSION['user_id'])) {
        return $user = null;
    }
    $stmt = Database::connection()->prepare('SELECT id, username, email, role FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    return $user = ($stmt->fetch() ?: null);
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
        exit('Nincs jogosultságod ehhez a művelethez.');
    }
    return $user;
}

function owned_server(int $id, array $user): array
{
    $sql = 'SELECT * FROM servers WHERE id = ?';
    $params = [$id];
    if ($user['role'] !== 'admin') {
        $sql .= ' AND user_id = ?';
        $params[] = (int) $user['id'];
    }
    $stmt = Database::connection()->prepare($sql);
    $stmt->execute($params);
    $server = $stmt->fetch();
    if (!$server) {
        http_response_code(404);
        exit('A szerver nem található.');
    }
    return $server;
}

function log_action(?int $serverId, int $userId, string $action, bool $success, string $details = ''): void
{
    $stmt = Database::connection()->prepare(
        'INSERT INTO server_actions (server_id, user_id, action, result, details) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$serverId, $userId, $action, $success ? 'success' : 'failure', substr($details, 0, 500)]);
}

function remote_agent(): RemoteAgent
{
    if (!remote_agent_enabled()) {
        throw new RuntimeException('A Game VPS még nincs beállítva.');
    }
    return new RemoteAgent();
}

function remote_agent_enabled(): bool
{
    $ssh = app_config()['ssh'] ?? null;
    if (!is_array($ssh)) {
        return false;
    }
    foreach (['host', 'username', 'private_key', 'host_key_sha256'] as $key) {
        $value = trim((string) ($ssh[$key] ?? ''));
        if ($value === '' || str_contains($value, 'REPLACE_') || str_contains($value, 'GAME_VPS_')) {
            return false;
        }
    }
    return is_file($ssh['private_key']) && is_readable($ssh['private_key']);
}

function report_error(Throwable $error): void
{
    error_log((string) $error);
    flash('A művelet nem sikerült. Ellenőrizd a kapcsolatot és a VPS-naplót.', 'danger');
}

session_name('gamepanel_session');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => str_starts_with((string) (app_config()['base_url'] ?? ''), 'https://'),
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();
