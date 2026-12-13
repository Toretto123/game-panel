<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
$pdo = GamePanel\Database::connection();
$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$checkCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM monitor_checks WHERE status = 'error' AND checked_at >= NOW() - INTERVAL 1 DAY"
)->fetchColumn();
$query = $user['role'] === 'admin'
    ? $pdo->query('SELECT event_type, details, created_at FROM activity_logs ORDER BY id DESC LIMIT 10')
    : $pdo->prepare('SELECT event_type, details, created_at FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 10');
if ($user['role'] === 'admin') {
    $events = $query->fetchAll();
} else {
    $query->execute([(int) $user['id']]);
    $events = $query->fetchAll();
}
$messages = flashes();
?>
<!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Áttekintés · GamePanel</title><link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<div class="layout">
  <?php require __DIR__ . '/partials/nav.php'; ?>
  <main class="main">
    <header class="topbar"><div><span class="eyebrow">WEBES VEZÉRLŐPULT</span><h1>Áttekintés</h1></div><div class="profile"><div class="avatar"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></div><div><?= e($user['username']) ?><small><?= $user['role'] === 'admin' ? 'Adminisztrátor' : 'Felhasználó' ?></small></div></div></header>
    <?php foreach ($messages as [$message, $type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?>
    <section class="welcome"><div><span class="eyebrow">WEBES MÓD</span><h2>Szia, <?= e($user['username']) ?>!</h2><p>Ez a változat a weboldalt és annak adatbázisát figyeli. VPS-kapcsolatot nem használ.</p></div><a class="button primary" href="/monitor.php">Megnyitás: Figyelő →</a></section>
    <section class="stats">
      <article class="stat-card"><span>FELHASZNÁLÓK</span><strong><?= $userCount ?></strong><small>webes fiók</small></article>
      <article class="stat-card"><span>HIBA AZ ELMÚLT 24 ÓRÁBAN</span><strong><?= $checkCount ?></strong><small>mentett állapotellenőrzés</small></article>
      <article class="stat-card"><span>GAME VPS</span><strong>—</strong><small>nincs csatlakoztatva</small></article>
    </section>
    <section class="section-heading"><div><span class="eyebrow">NAPLÓ</span><h2>Legutóbbi események</h2></div></section>
    <div class="table-wrap"><table><thead><tr><th>ESEMÉNY</th><th>RÉSZLET</th><th>IDŐPONT</th></tr></thead><tbody>
      <?php if (!$events): ?><tr><td colspan="3" class="muted">Még nincs naplózott esemény.</td></tr><?php endif; ?>
      <?php foreach ($events as $event): ?><tr><td><?= e($event['event_type']) ?></td><td><?= e($event['details']) ?></td><td><?= e($event['created_at']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer>GamePanel Web · VPS nélkül</footer>
  </main>
</div>
</body>
</html>
