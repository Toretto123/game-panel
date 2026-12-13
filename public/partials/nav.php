<aside class="sidebar">
  <a class="brand" href="/dashboard.php"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
  <div class="nav-caption">MENÜ</div>
  <a class="nav-item <?= basename($_SERVER['SCRIPT_NAME']) === 'dashboard.php' ? 'active' : '' ?>" href="/dashboard.php"><span>▦</span> Áttekintés</a>
  <a class="nav-item <?= basename($_SERVER['SCRIPT_NAME']) === 'monitor.php' ? 'active' : '' ?>" href="/monitor.php"><span>◉</span> Figyelő</a>
  <?php if (($user['role'] ?? '') === 'admin'): ?><a class="nav-item <?= basename($_SERVER['SCRIPT_NAME']) === 'users.php' ? 'active' : '' ?>" href="/users.php"><span>♙</span> Felhasználók</a><?php endif; ?>
  <div class="sidebar-bottom">
    <div class="node-status offline"><i></i><span>VPS nincs beállítva<br><small>csak webes mód</small></span></div>
    <form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="nav-item logout" type="submit"><span>↪</span> Kijelentkezés</button></form>
  </div>
</aside>
