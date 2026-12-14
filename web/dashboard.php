<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

$user = require_login();
$pdo = GamePanel\Database::connection();
$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$checkCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM monitor_checks WHERE status = 'error' AND checked_at >= NOW() - INTERVAL 1 DAY"
)->fetchColumn();
$serverQuery = 'SELECT s.*,u.username owner_name FROM servers s JOIN users u ON u.id=s.user_id';
if ($user['role'] === 'admin') {
    $servers = $pdo->query($serverQuery . ' ORDER BY s.id DESC')->fetchAll();
} else {
    $statement = $pdo->prepare($serverQuery . ' WHERE s.user_id=? ORDER BY s.id DESC');
    $statement->execute([(int) $user['id']]);
    $servers = $statement->fetchAll();
}
$query = $user['role'] === 'admin'
    ? $pdo->query('SELECT a.event_type, a.details, a.created_at FROM activity_logs a ORDER BY a.id DESC LIMIT 10')
    : $pdo->prepare('SELECT a.event_type, a.details, a.created_at FROM activity_logs a WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 10');
if ($user['role'] === 'admin') {
    $events = $query->fetchAll();
} else {
    $query->execute([(int) $user['id']]);
    $events = $query->fetchAll();
}
$messages = flashes();
$credentials = $_SESSION['one_time_credentials'] ?? [];
unset($_SESSION['one_time_credentials']);
$fastdlLinks = $_SESSION['fastdl_links'] ?? [];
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
    <?php foreach ($credentials as $credential): ?><div class="credential-box"><strong><?= e($credential['title']) ?></strong><?php foreach ($credential['values'] as $label => $value): ?><div><span><?= e($label) ?></span><code><?= e($value) ?></code></div><?php endforeach; ?><small>A jelszó csak egyszer jelenik meg. Mentsd el biztonságos helyre.</small></div><?php endforeach; ?>
    <section class="welcome"><div><span class="eyebrow">SZERVERFLOTTA</span><h2>Szia, <?= e($user['username']) ?>!</h2><p>Rendelj CS 1.6 szervert: a VPS-kapcsolat beállítása után a szerver azonnal létrejön.</p></div><div class="welcome-actions"><a class="button soft" href="/monitor.php">Figyelő</a><form method="post" action="/server-create.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="button primary" type="submit" <?= !remote_agent_enabled() ? 'disabled title="Előbb állítsd be a VPS kapcsolatot"' : '' ?>>＋ CS 1.6 szerver rendelése</button></form></div></section>
    <section class="stats">
      <article class="stat-card"><span>SAJÁT SZERVEREK</span><strong><?= count($servers) ?></strong><small>CS 1.6 példány</small></article>
      <article class="stat-card"><span>FUTÓ SZERVEREK</span><strong><?= count(array_filter($servers, static fn(array $server): bool => $server['status'] === 'running')) ?></strong><small>utolsó művelet szerint</small></article>
      <article class="stat-card"><span>WEBFIÓKOK</span><strong><?= $userCount ?></strong><small>hibás webellenőrzés: <?= $checkCount ?></small></article>
    </section>
    <section class="section-heading"><div><span class="eyebrow">SZERVERKEZELÉS</span><h2>Játékszerverek</h2></div></section>
    <?php if (!$servers): ?><div class="empty"><div class="empty-icon">◈</div><h3>Még nincs szerver</h3><p><?= remote_agent_enabled() ? 'A „CS 1.6 szerver rendelése” gombbal azonnal létrehozhatod az első példányt.' : 'A szerver rendeléséhez az adminnak előbb be kell állítania a VPS-kapcsolatot.' ?></p></div>
    <?php else: ?><div class="server-grid">
      <?php foreach ($servers as $server): ?>
        <article class="server-card">
          <div class="server-head"><div class="game-icon">CS</div><div class="server-title"><h3><?= e($server['name']) ?></h3><span>Counter-Strike 1.6<?= $user['role'] === 'admin' ? ' · ' . e($server['owner_name']) : '' ?></span></div><span class="status <?= e($server['status']) ?>"><?= e($server['status']) ?></span></div>
          <div class="server-meta"><div><span>PORT</span><strong><?= e($server['port']) ?></strong></div><div><span>JÁTÉK</span><strong>CS 1.6</strong></div><div><span>ID</span><strong>#<?= e($server['id']) ?></strong></div></div>
          <div class="actions">
            <?php foreach (['start' => 'Indítás', 'stop' => 'Leállítás', 'restart' => 'Újraindítás', 'reinstall' => 'Újratelepítés'] as $action => $label): ?>
              <form method="post" action="/server-action.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><input type="hidden" name="action" value="<?= e($action) ?>"><button class="button <?= $action === 'start' ? 'green' : ($action === 'reinstall' ? 'danger-ghost' : 'soft') ?>" type="submit" <?= !remote_agent_enabled() ? 'disabled' : '' ?> <?= $action === 'reinstall' ? 'data-confirm="Újratelepíted? A szerverfájlok visszaállnak a sablonra."' : '' ?>><?= e($label) ?></button></form>
            <?php endforeach; ?>
          </div>
          <div class="server-tools">
            <form method="post" action="/account-create.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><button class="tool-link" name="account_type" value="mysql" <?= !remote_agent_enabled() ? 'disabled' : '' ?>>＋ MySQL-fiók</button><button class="tool-link" name="account_type" value="ftp" <?= !remote_agent_enabled() ? 'disabled' : '' ?>>＋ FTP-fiók</button></form>
            <form method="post" action="/fastdl.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><button class="tool-link" <?= !remote_agent_enabled() ? 'disabled' : '' ?>>↗ FastDL link</button></form>
          </div>
          <?php if (isset($fastdlLinks[$server['id']])): ?><div class="fastdl-link"><span>FASTDL · sv_downloadurl</span><code><?= e($fastdlLinks[$server['id']]) ?></code></div><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div><?php endif; ?>
    <section class="section-heading"><div><span class="eyebrow">NAPLÓ</span><h2>Legutóbbi események</h2></div></section>
    <div class="table-wrap"><table><thead><tr><th>ESEMÉNY</th><th>RÉSZLET</th><th>IDŐPONT</th></tr></thead><tbody>
      <?php if (!$events): ?><tr><td colspan="3" class="muted">Még nincs naplózott esemény.</td></tr><?php endif; ?>
      <?php foreach ($events as $event): ?><tr><td><?= e($event['event_type']) ?></td><td><?= e($event['details']) ?></td><td><?= e($event['created_at']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer>GamePanel Web · VPS nélkül</footer>
  </main>
</div>
<script src="/assets/app.js"></script>
</body>
</html>
