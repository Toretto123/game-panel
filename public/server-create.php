<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('POST szükséges.');
}
verify_csrf();
if (!remote_agent_enabled()) {
    flash('Előbb az adminnak be kell állítania a VPS-kapcsolatot.', 'warning');
    redirect('/dashboard.php');
}

$pdo = GamePanel\Database::connection();
$created = null;
for ($attempt = 0; $attempt < 100; $attempt++) {
    $port = random_int(27015, 27100);
    try {
        $insert = $pdo->prepare(
            "INSERT INTO servers (user_id,name,game,port,status) VALUES (?,?,?,?, 'provisioning')"
        );
        $insert->execute([(int) $user['id'], 'CS 1.6 szerver', 'cs16', $port]);
        $created = ['id' => (int) $pdo->lastInsertId(), 'port' => $port];
        break;
    } catch (PDOException $error) {
        if ($error->getCode() !== '23000') {
            throw $error;
        }
    }
}
if ($created === null) {
    flash('Nincs szabad port a 27015–27100 tartományban.', 'danger');
    redirect('/dashboard.php');
}

try {
    run_remote(['action' => 'create', 'server_id' => $created['id'], 'port' => $created['port']]);
    $pdo->prepare("UPDATE servers SET status='stopped' WHERE id=?")->execute([$created['id']]);
    log_server_action($created['id'], (int) $user['id'], 'create', true, 'CS 1.6 szerver elkészült');
    flash("A szerver elkészült a {$created['port']}-es porton.");
} catch (Throwable $error) {
    error_log('GamePanel create server failed: ' . get_class($error) . ' ' . $error->getCode());
    $pdo->prepare("UPDATE servers SET status='error' WHERE id=?")->execute([$created['id']]);
    log_server_action($created['id'], (int) $user['id'], 'create', false, 'A VPS-művelet sikertelen');
    flash('A VPS-en nem sikerült létrehozni a szervert. Nézd meg a VPS agent naplóját.', 'danger');
}
redirect('/dashboard.php');
