<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('POST szükséges.');
}
verify_csrf();
$id = filter_input(INPUT_POST, 'server_id', FILTER_VALIDATE_INT);
$type = (string) ($_POST['account_type'] ?? '');
if (!$id || !in_array($type, ['mysql', 'ftp'], true)) {
    http_response_code(400);
    exit('Érvénytelen fióktípus.');
}
if (!remote_agent_enabled()) {
    flash('A VPS-kapcsolat nincs beállítva.', 'warning');
    redirect('/dashboard.php');
}
$server = server_for_user((int) $id, $user);
$pdo = GamePanel\Database::connection();
$existing = $pdo->prepare('SELECT id FROM server_accounts WHERE server_id=? AND account_type=? LIMIT 1');
$existing->execute([$id, $type]);
if ($existing->fetch()) {
    flash('Ehhez a szerverhez már tartozik ilyen típusú fiók.', 'warning');
    redirect('/dashboard.php');
}
try {
    $result = run_remote(['action' => 'create_' . $type, 'server_id' => (int) $server['id']]);
    $insert = $pdo->prepare(
        'INSERT INTO server_accounts (server_id,account_type,username,database_name) VALUES (?,?,?,?)'
    );
    $insert->execute([$id, $type, $result['username'], $result['database'] ?? null]);
    $_SESSION['one_time_credentials'][] = ['title' => strtoupper($type) . ' hozzáférés — ezt csak most látod', 'values' => $result];
    log_server_action((int) $id, (int) $user['id'], 'create_' . $type, true, 'Fiók létrehozva');
} catch (Throwable $error) {
    error_log('GamePanel account create failed: ' . get_class($error) . ' ' . $error->getCode());
    log_server_action((int) $id, (int) $user['id'], 'create_' . $type, false, 'A VPS-művelet sikertelen');
    flash('A fiók létrehozása nem sikerült.', 'danger');
}
redirect('/dashboard.php');
