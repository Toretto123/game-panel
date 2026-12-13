<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
verify_csrf();
if (!remote_agent_enabled()) {
    flash('Fiók létrehozásához előbb be kell állítani a Game VPS-t.', 'warning');
    redirect('/');
}
$id = filter_input(INPUT_POST, 'server_id', FILTER_VALIDATE_INT);
$type = (string) ($_POST['account_type'] ?? '');
if (!$id || !in_array($type, ['mysql', 'ftp'], true)) {
    http_response_code(400);
    exit('Érvénytelen fióktípus.');
}
$server = owned_server($id, $user);
try {
    $result = remote_agent()->request(['action' => 'create_' . $type, 'server_id' => (int) $server['id']]);
    $data = $result['data'] ?? [];
    $stmt = GamePanel\Database::connection()->prepare(
        'INSERT INTO server_accounts (server_id,account_type,username,database_name) VALUES (?,?,?,?)'
    );
    $stmt->execute([$id, $type, $data['username'], $data['database'] ?? null]);
    $_SESSION['secrets'][] = [
        'title' => $type === 'ftp' ? 'FTP-fiók létrehozva (egyszeri jelszó)' : 'MySQL-fiók létrehozva (egyszeri jelszó)',
        'items' => $data,
    ];
    log_action($id, (int) $user['id'], 'create_' . $type, true, 'Fiók ' . $data['username'] . ' létrejött');
} catch (Throwable $error) {
    log_action($id, (int) $user['id'], 'create_' . $type, false, $error->getMessage());
    report_error($error);
}
redirect('/');
