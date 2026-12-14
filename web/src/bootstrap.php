<?php
declare(strict_types=1);

use GamePanel\Database;

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/RemoteAgent.php';

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = dirname(__DIR__) . '/db.php';
        if (!is_file($file)) {
            http_response_code(503);
            exit('Hiányzik a web könyvtár db.php beállítófájlja.');
        }
        $config = require $file;
        if (!is_array($config)) {
            throw new RuntimeException('Hibás db.php konfiguráció.');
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
        'INSERT INTO activity_logs (user_id,event_type,details) VALUES (?,?,?)'
    );
    $query->execute([$userId, $event, substr($details, 0, 255)]);
}

function log_server_action(int $serverId, int $userId, string $action, bool $success, string $details): void
{
    $query = Database::connection()->prepare(
        'INSERT INTO server_actions (server_id,user_id,action,result,details) VALUES (?,?,?,?,?)'
    );
    $query->execute([$serverId, $userId, $action, $success ? 'success' : 'failure', substr($details, 0, 500)]);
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

function server_for_user(int $id, array $user): array
{
    $sql = 'SELECT s.*, u.username owner_name FROM servers s JOIN users u ON u.id=s.user_id WHERE s.id=?';
    $params = [$id];
    if ($user['role'] !== 'admin') {
        $sql .= ' AND s.user_id=?';
        $params[] = (int) $user['id'];
    }
    $query = Database::connection()->prepare($sql);
    $query->execute($params);
    $server = $query->fetch();
    if (!$server) {
        http_response_code(404);
        exit('A szerver nem található.');
    }
    return $server;
}

function remote_agent_enabled(): bool
{
    $query = Database::connection()->prepare(
        "SELECT COUNT(*) FROM panel_settings WHERE setting_key IN ('ssh_host','ssh_port','ssh_user','ssh_private_key','ssh_host_fingerprint','fastdl_url')"
    );
    $query->execute();
    return (int) $query->fetchColumn() === 6;
}

function setting(string $key): ?string
{
    $query = Database::connection()->prepare('SELECT setting_value FROM panel_settings WHERE setting_key=?');
    $query->execute([$key]);
    $value = $query->fetchColumn();
    return is_string($value) ? $value : null;
}

function save_setting(string $key, string $value): void
{
    $query = Database::connection()->prepare(
        'INSERT INTO panel_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
    );
    $query->execute([$key, $value]);
}

function run_remote(array $payload): array
{
    return (new GamePanel\RemoteAgent())->request($payload);
}

function encryption_key(): string
{
    $db = app_config()['db'] ?? [];
    foreach (['database', 'username', 'password'] as $field) {
        if (!isset($db[$field]) || !is_string($db[$field])) {
            throw new RuntimeException('Hiányos adatbázis-beállítás a db.php fájlban.');
        }
    }
    return hash_hmac(
        'sha256',
        'gamepanel-ssh-key-encryption',
        $db['database'] . "\0" . $db['username'] . "\0" . $db['password'],
        true
    );
}

function encrypt_setting(string $value): string
{
    $key = encryption_key();
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('A VPS-kulcs titkosítása nem sikerült.');
    }
    return base64_encode($nonce . $tag . $ciphertext);
}

function decrypt_setting(string $value): string
{
    $key = encryption_key();
    $packed = base64_decode($value, true);
    if ($packed === false || strlen($packed) < 29) {
        throw new RuntimeException('A tárolt VPS-kulcs hibás.');
    }
    $plain = openssl_decrypt(substr($packed, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($packed, 0, 12), substr($packed, 12, 16));
    if ($plain === false) {
        throw new RuntimeException('A VPS-kulcs nem olvasható; ellenőrizd, hogy nem változtak-e az adatbázis-beállítások.');
    }
    return $plain;
}

function initialize_database(): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }

    $pdo = Database::connection();
    $statement = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
    );
    if ((int) $statement->fetchColumn() === 0) {
        $schema = file_get_contents(dirname(__DIR__) . '/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('A web/schema.sql adatbázisséma-fájl nem olvasható.');
        }
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $sql) {
            $pdo->exec($sql);
        }
    }
    $initialized = true;
}

initialize_database();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('gamepanel_session');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();
