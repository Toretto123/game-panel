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
    flash('A szerver létrehozásához előbb be kell állítani a Game VPS-t.', 'warning');
    redirect('/');
}
$pdo = GamePanel\Database::connection();
$game = (string) ($_POST['game'] ?? 'cs16');
if (!GamePanel\GameCatalog::contains($game)) {
    http_response_code(400);
    exit('Nem támogatott játéktípus.');
}
$server = null;
for ($attempt = 0; $attempt < 20; $attempt++) {
    $port = random_int(27015, 27100);
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO servers (user_id,name,game,port,status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([(int) $user['id'], GamePanel\GameCatalog::label($game) . ' szerver', $game, $port, 'provisioning']);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        $server = ['id' => $id, 'port' => $port];
        break;
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error->getCode() !== '23000') throw $error;
    }
}
if ($server === null) {
    flash('Nem sikerült szabad portot foglalni. Próbáld újra később.', 'danger');
    redirect('/');
}
try {
    remote_agent()->request(['action' => 'create', 'server_id' => $server['id'], 'port' => $server['port'], 'game' => $game]);
    $pdo->prepare("UPDATE servers SET status='stopped' WHERE id=?")->execute([$server['id']]);
    log_action($server['id'], (int) $user['id'], 'create', true, 'CS 1.6 példány létrehozva');
    flash("A CS 1.6 szerver elkészült a {$server['port']}-es porton.");
} catch (Throwable $error) {
    $pdo->prepare("UPDATE servers SET status='error' WHERE id=?")->execute([$server['id']]);
    log_action($server['id'], (int) $user['id'], 'create', false, $error->getMessage());
    report_error($error);
}
redirect('/');
