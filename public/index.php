<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
$pdo = GamePanel\Database::connection();
$sql = 'SELECT s.*, u.username owner_name FROM servers s JOIN users u ON u.id=s.user_id';
if ($user['role'] !== 'admin') {
    $sql .= ' WHERE s.user_id = ?';
    $stmt = $pdo->prepare($sql . ' ORDER BY s.id DESC');
    $stmt->execute([(int) $user['id']]);
} else {
    $stmt = $pdo->query($sql . ' ORDER BY s.id DESC');
}
$servers = $stmt->fetchAll();
$logs = $pdo->prepare(
    'SELECT a.*, s.name server_name FROM server_actions a LEFT JOIN servers s ON s.id=a.server_id
     WHERE a.user_id=? ORDER BY a.id DESC LIMIT 8'
);
$logs->execute([(int) $user['id']]);
$actions = $logs->fetchAll();
$flashes = take_flashes();
$secrets = $_SESSION['secrets'] ?? [];
unset($_SESSION['secrets']);
$fastdlLinks = $_SESSION['fastdl_links'] ?? [];
$nodeEnabled = remote_agent_enabled();
?>
<!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vezérlőpult · GamePanel</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <div class="nav-caption">MENÜ</div>
    <a class="nav-item active" href="/"><span>▦</span> Áttekintés</a>
    <a class="nav-item" href="#servers"><span>◈</span> Játékszerverek</a>
    <a class="nav-item" href="#accounts"><span>▤</span> Fiókok és FastDL</a>
    <?php if ($user['role'] === 'admin'): ?><a class="nav-item" href="/admin/users.php"><span>♙</span> Felhasználók</a><?php endif; ?>
    <div class="sidebar-bottom">
      <div class="node-status <?= $nodeEnabled ? '' : 'offline' ?>"><i></i><span><?= $nodeEnabled ? 'VPS beállítva' : 'VPS nincs beállítva' ?><br><small><?= $nodeEnabled ? 'műveletkor ellenőrizve' : 'webes mód' ?></small></span></div>
      <form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="nav-item logout" type="submit"><span>↪</span> Kijelentkezés</button></form>
    </div>
  </aside>
  <main class="main">
    <header class="topbar"><div><span class="eyebrow">VEZÉRLŐPULT</span><h1>Áttekintés</h1></div><div class="profile"><div class="avatar"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></div><div><?= e($user['username']) ?><small><?= $user['role'] === 'admin' ? 'Adminisztrátor' : 'Felhasználó' ?></small></div></div></header>
    <?php foreach ($flashes as [$message, $type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?>
    <?php foreach ($secrets as $secret): ?><div class="credential-box"><strong><?= e($secret['title']) ?></strong><?php foreach ($secret['items'] as $label => $value): ?><div><span><?= e($label) ?></span><code><?= e($value) ?></code></div><?php endforeach; ?><small>A jelszó most jelenik meg utoljára. Mentsd el biztonságos helyre.</small></div><?php endforeach; ?>
    <?php if (!$nodeEnabled): ?><div class="notice info">A webes felület és az adatbázis használható. A szerverindítás, fióklétrehozás és FastDL akkor aktiválódik, ha később beállítod a Game VPS-t.</div><?php endif; ?>
    <section class="welcome"><div><span class="eyebrow">SZERVERFLOTTA</span><h2>Szia, <?= e($user['username']) ?>!</h2><p>Kezeld a játékszervereidet és a hozzájuk tartozó szolgáltatásokat egy helyen.</p></div><form method="post" action="/server-create.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><select name="game" class="game-select" <?= !$nodeEnabled ? 'disabled' : '' ?>><?php foreach (GamePanel\GameCatalog::all() as $code => $label): ?><option value="<?= e($code) ?>"><?= e($label) ?></option><?php endforeach; ?></select><button class="button primary" type="submit" <?= !$nodeEnabled ? 'disabled title="A Game VPS beállítása után használható"' : '' ?>>＋ Új szerver</button></form></section>
    <section class="stats">
      <article class="stat-card"><span>ÖSSZES SZERVER</span><strong><?= count($servers) ?></strong><small>regisztrált példány</small></article>
      <article class="stat-card"><span>FUTÓ SZERVER</span><strong><?= count(array_filter($servers, fn($s) => $s['status'] === 'running')) ?></strong><small>utolsó művelet alapján</small></article>
      <article class="stat-card"><span>JÁTÉK</span><strong>CS 1.6</strong><small>bővíthető játékmodul</small></article>
    </section>
    <section id="servers" class="section-heading"><div><span class="eyebrow">KEZELÉS</span><h2>Játékszerverek</h2></div><span class="muted"><?= count($servers) ?> szerver</span></section>
    <section class="section-heading" id="accounts"><div><span class="eyebrow">SZERVERESZKÖZÖK</span><h2>Fiókok és FastDL</h2></div></section>
    <?php if (!$servers): ?><div class="empty"><div class="empty-icon">◈</div><h3>Még nincs szervered</h3><p>Hozz létre egy CS 1.6 szervert a VPS-en.</p></div>
    <?php else: ?><div class="server-grid">
      <?php foreach ($servers as $server): ?>
        <article class="server-card">
          <div class="server-head"><div class="game-icon"><?= e(strtoupper(substr($server['game'], 0, 2))) ?></div><div class="server-title"><h3><?= e($server['name']) ?></h3><span><?= e(GamePanel\GameCatalog::label($server['game'])) ?> · <?= e($server['owner_name']) ?></span></div><span class="status <?= e($server['status']) ?>"><?= e($server['status']) ?></span></div>
          <div class="server-meta"><div><span>PORT</span><strong><?= e($server['port']) ?></strong></div><div><span>JÁTÉK</span><strong><?= e(GamePanel\GameCatalog::label($server['game'])) ?></strong></div><div><span>AZONOSÍTÓ</span><strong>#<?= e($server['id']) ?></strong></div></div>
          <div class="actions">
            <?php foreach (['start' => 'Indítás', 'stop' => 'Leállítás', 'restart' => 'Újraindítás', 'reinstall' => 'Újratelepítés'] as $action => $label): ?>
              <form method="post" action="/server-action.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><input type="hidden" name="action" value="<?= e($action) ?>"><button class="button <?= $action === 'start' ? 'green' : ($action === 'reinstall' ? 'danger-ghost' : 'soft') ?>" type="submit" <?= !$nodeEnabled ? 'disabled title="A Game VPS beállítása után használható"' : '' ?> <?= $action === 'reinstall' ? 'data-confirm="Újratelepíted? A szerverfájlok visszaállnak a sablonra."' : '' ?>><?= e($label) ?></button></form>
            <?php endforeach; ?>
          </div>
          <div class="server-tools">
            <form method="post" action="/account-create.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><button class="tool-link" name="account_type" value="mysql" <?= !$nodeEnabled ? 'disabled title="A Game VPS beállítása után használható"' : '' ?>>＋ MySQL-fiók</button><button class="tool-link" name="account_type" value="ftp" <?= !$nodeEnabled ? 'disabled title="A Game VPS beállítása után használható"' : '' ?>>＋ FTP-fiók</button></form>
            <form method="post" action="/fastdl.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="server_id" value="<?= e($server['id']) ?>"><button class="tool-link" <?= !$nodeEnabled ? 'disabled title="A Game VPS beállítása után használható"' : '' ?>>↗ FastDL-link létrehozása</button></form>
          </div>
          <?php if (isset($fastdlLinks[$server['id']])): ?><div class="fastdl-link"><span>FASTDL · sv_downloadurl</span><code><?= e($fastdlLinks[$server['id']]) ?></code></div><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div><?php endif; ?>
    <section class="section-heading"><div><span class="eyebrow">ELŐZMÉNYEK</span><h2>Legutóbbi műveletek</h2></div></section>
    <div class="table-wrap"><table><thead><tr><th>MŰVELET</th><th>SZERVER</th><th>EREDMÉNY</th><th>IDŐPONT</th></tr></thead><tbody>
      <?php if (!$actions): ?><tr><td colspan="4" class="muted">Még nincsenek műveletek.</td></tr><?php endif; ?>
      <?php foreach ($actions as $action): ?><tr><td><?= e($action['action']) ?></td><td><?= e($action['server_name'] ?? '—') ?></td><td><span class="status <?= $action['result'] === 'success' ? 'running' : 'error' ?>"><?= e($action['result']) ?></span></td><td><?= e($action['created_at']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer>GamePanel · PHP 8.5 · Debian 12 node</footer>
  </main>
</div>
<script src="/assets/app.js"></script>
</body></html>
