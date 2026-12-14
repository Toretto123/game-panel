<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

$user = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    redirect('/monitor.php');
}
$checks = [];
$checks[] = [
    'component' => 'PHP',
    'ok' => PHP_VERSION_ID >= 80100,
    'details' => 'PHP ' . PHP_VERSION,
];
$checks[] = [
    'component' => 'PDO MySQL',
    'ok' => extension_loaded('pdo_mysql'),
    'details' => extension_loaded('pdo_mysql') ? 'A PDO MySQL bővítmény elérhető.' : 'Hiányzik a pdo_mysql PHP-bővítmény.',
];

$pdo = null;
try {
    $pdo = GamePanel\Database::connection();
    $pdo->query('SELECT 1');
    $checks[] = ['component' => 'Adatbázis', 'ok' => true, 'details' => 'A MySQL/MariaDB kapcsolat működik.'];
} catch (Throwable $error) {
    error_log('GamePanel monitor database check failed: ' . get_class($error) . ' ' . $error->getCode());
    $checks[] = ['component' => 'Adatbázis', 'ok' => false, 'details' => 'Nem sikerült kapcsolódni az adatbázishoz.'];
}

if ($pdo !== null) {
    try {
        foreach (['users', 'activity_logs', 'monitor_checks', 'servers', 'panel_settings', 'server_accounts', 'server_actions'] as $table) {
            $pdo->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        }
        $checks[] = ['component' => 'Adatbázis-táblák', 'ok' => true, 'details' => 'Minden szükséges tábla elérhető.'];
    } catch (Throwable $error) {
        error_log('GamePanel monitor schema check failed: ' . get_class($error) . ' ' . $error->getCode());
        $checks[] = ['component' => 'Adatbázis-táblák', 'ok' => false, 'details' => 'Az adatbázisséma nem jött létre; ellenőrizd a db.php beállításait és az adatbázis jogosultságait.'];
    }

    if (remote_agent_enabled()) {
        try {
            $node = run_remote(['action' => 'ping']);
            $checks[] = [
                'component' => 'Game VPS / SSH',
                'ok' => true,
                'details' => 'SSH kapcsolat rendben: ' . ($node['hostname'] ?? 'Game VPS'),
            ];
        } catch (Throwable $error) {
            error_log('GamePanel monitor VPS check failed: ' . get_class($error) . ' ' . $error->getCode());
            $checks[] = [
                'component' => 'Game VPS / SSH',
                'ok' => false,
                'details' => 'Nem sikerült kapcsolódni a VPS-hez. Ellenőrizd az SSH beállításokat.',
            ];
        }
    } else {
        $checks[] = [
            'component' => 'Game VPS / SSH',
            'ok' => false,
            'details' => 'A VPS kapcsolat még nincs beállítva.',
        ];
    }

    try {
        $insert = $pdo->prepare('INSERT INTO monitor_checks (component,status,details) VALUES (?,?,?)');
        foreach ($checks as $check) {
            $insert->execute([$check['component'], $check['ok'] ? 'ok' : 'error', $check['details']]);
        }
        $pdo->exec('DELETE FROM monitor_checks WHERE checked_at < NOW() - INTERVAL 30 DAY');
        log_activity((int) $user['id'], 'monitor_check', 'Állapotellenőrzés lefuttatva');
        $history = $pdo->query(
            'SELECT component,status,details,checked_at FROM monitor_checks ORDER BY id DESC LIMIT 20'
        )->fetchAll();
    } catch (Throwable $error) {
        error_log('GamePanel monitor history unavailable: ' . get_class($error) . ' ' . $error->getCode());
        $checks[] = ['component' => 'Naplózás', 'ok' => false, 'details' => 'A naplózó táblák hiányoznak vagy nem írhatók. Ellenőrizd az adatbázis jogosultságait.'];
        $history = [];
    }
} else {
    $history = [];
}

$messages = flashes();
$allOk = !in_array(false, array_column($checks, 'ok'), true);
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Figyelő · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head>
<body>
<div class="layout">
  <?php require __DIR__ . '/partials/nav.php'; ?>
  <main class="main">
    <header class="topbar"><div><span class="eyebrow">ÁLLAPOTELLENŐRZÉS</span><h1>Figyelő</h1></div><div class="profile"><?= e($user['username']) ?></div></header>
    <?php foreach ($messages as [$message, $type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?>
    <div class="notice <?= $allOk ? '' : 'danger' ?>"><?= $allOk ? 'A web, adatbázis és VPS ellenőrzések rendben lefutottak.' : 'Legalább egy ellenőrzés hibát talált.' ?></div>
    <section class="monitor-grid">
      <?php foreach ($checks as $check): ?><article class="monitor-card"><div class="monitor-top"><span class="eyebrow"><?= e($check['component']) ?></span><span class="status <?= $check['ok'] ? 'running' : 'error' ?>"><?= $check['ok'] ? 'Rendben' : 'Hiba' ?></span></div><p><?= e($check['details']) ?></p></article><?php endforeach; ?>
    </section>
    <section class="section-heading"><div><span class="eyebrow">ELŐZMÉNYEK</span><h2>Legutóbbi ellenőrzések</h2></div><form method="post" action="/monitor.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="button soft" type="submit">Frissítés</button></form></section>
    <div class="table-wrap"><table><thead><tr><th>KOMPONENS</th><th>ÁLLAPOT</th><th>RÉSZLET</th><th>IDŐPONT</th></tr></thead><tbody>
      <?php if (!$history): ?><tr><td colspan="4" class="muted">Még nincs mentett állapotellenőrzés.</td></tr><?php endif; ?>
      <?php foreach ($history as $item): ?><tr><td><?= e($item['component']) ?></td><td><span class="status <?= $item['status'] === 'ok' ? 'running' : 'error' ?>"><?= e($item['status']) ?></span></td><td><?= e($item['details']) ?></td><td><?= e($item['checked_at']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer>A Figyelő a PHP, adatbázis és — ha be van állítva — SSH/VPS kapcsolat állapotát ellenőrzi.</footer>
  </main>
</div>
</body>
</html>
