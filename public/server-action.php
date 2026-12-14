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
$action = (string) ($_POST['action'] ?? '');
if (!$id || !in_array($action, ['start', 'stop', 'restart', 'reinstall'], true)) {
    http_response_code(400);
    exit('Érvénytelen szerverművelet.');
}
if (!remote_agent_enabled()) {
    flash('A VPS-kapcsolat nincs beállítva.', 'warning');
    redirect('/dashboard.php');
}
$server = server_for_user((int) $id, $user);
try {
    $payload = ['action' => $action, 'server_id' => (int) $server['id']];
    if ($action === 'reinstall') {
        $payload['fastdl_url'] = setting('fastdl_url');
    }
    run_remote($payload);
    $status = ['start' => 'running', 'restart' => 'running', 'stop' => 'stopped', 'reinstall' => 'stopped'][$action];
    GamePanel\Database::connection()->prepare('UPDATE servers SET status=? WHERE id=?')->execute([$status, $id]);
    log_server_action((int) $id, (int) $user['id'], $action, true, 'Művelet sikeres');
    flash(match ($action) {
        'start' => 'A szerver elindult.',
        'stop' => 'A szerver leállt.',
        'restart' => 'A szerver újraindult.',
        default => 'A szerver újratelepítése elkészült.',
    });
} catch (Throwable $error) {
    error_log('GamePanel server action failed: ' . get_class($error) . ' ' . $error->getCode());
    log_server_action((int) $id, (int) $user['id'], $action, false, 'A VPS-művelet sikertelen');
    flash('A művelet nem sikerült. Ellenőrizd a Game VPS kapcsolatát.', 'danger');
}
redirect('/dashboard.php');
