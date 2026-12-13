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
    flash('A művelethez előbb be kell állítani a Game VPS-t.', 'warning');
    redirect('/');
}
$id = filter_input(INPUT_POST, 'server_id', FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
if (!$id || !in_array($action, ['start', 'stop', 'restart', 'reinstall'], true)) {
    http_response_code(400);
    exit('Érvénytelen művelet.');
}
$server = owned_server($id, $user);
try {
    remote_agent()->request(['action' => $action, 'server_id' => (int) $server['id']]);
    $status = ['start' => 'running', 'restart' => 'running', 'stop' => 'stopped', 'reinstall' => 'stopped'][$action];
    GamePanel\Database::connection()->prepare('UPDATE servers SET status=? WHERE id=?')->execute([$status, $id]);
    log_action($id, (int) $user['id'], $action, true, 'A művelet sikeres');
    flash(match ($action) {
        'start' => 'A szerver elindult.',
        'stop' => 'A szerver leállt.',
        'restart' => 'A szerver újraindult.',
        default => 'A szerver újratelepítése elkészült.',
    });
} catch (Throwable $error) {
    log_action($id, (int) $user['id'], $action, false, $error->getMessage());
    report_error($error);
}
redirect('/');
