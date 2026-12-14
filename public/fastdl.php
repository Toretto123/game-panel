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
if (!$id) {
    http_response_code(400);
    exit('Érvénytelen szerverazonosító.');
}
if (!remote_agent_enabled()) {
    flash('A VPS-kapcsolat nincs beállítva.', 'warning');
    redirect('/dashboard.php');
}
$server = server_for_user((int) $id, $user);
$fastdlUrl = setting('fastdl_url');
try {
    $result = run_remote(['action' => 'create_fastdl', 'server_id' => (int) $server['id'], 'fastdl_url' => $fastdlUrl]);
    $_SESSION['fastdl_links'][$id] = $result['url'];
    log_server_action((int) $id, (int) $user['id'], 'create_fastdl', true, 'FastDL link elkészült');
    flash('FastDL link elkészült, a szerver.cfg is frissült.');
} catch (Throwable $error) {
    error_log('GamePanel FastDL failed: ' . get_class($error) . ' ' . $error->getCode());
    log_server_action((int) $id, (int) $user['id'], 'create_fastdl', false, 'A VPS-művelet sikertelen');
    flash('A FastDL létrehozása nem sikerült.', 'danger');
}
redirect('/dashboard.php');
