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
    flash('FastDL létrehozásához előbb be kell állítani a Game VPS-t.', 'warning');
    redirect('/');
}
$id = filter_input(INPUT_POST, 'server_id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('Érvénytelen szerverazonosító.');
}
$server = owned_server($id, $user);
try {
    $result = remote_agent()->request(['action' => 'create_fastdl', 'server_id' => (int) $server['id']]);
    $_SESSION['fastdl_links'][$id] = $result['data']['url'];
    log_action($id, (int) $user['id'], 'create_fastdl', true, 'FastDL könyvtár és link létrehozva');
    flash('FastDL-link elkészült. Másold be a CS 1.6 szerver konfigurációjába sv_downloadurl értékként.');
} catch (Throwable $error) {
    log_action($id, (int) $user['id'], 'create_fastdl', false, $error->getMessage());
    report_error($error);
}
redirect('/');
