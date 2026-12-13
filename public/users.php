<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$admin = require_admin();
$user = $admin;
$pdo = GamePanel\Database::connection();
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
        $errorMessage = 'A felhasználónév 3–64 karakteres legyen.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Adj meg érvényes e-mail-címet.';
    } elseif (strlen($password) < 14) {
        $errorMessage = 'A jelszó legalább 14 karakter legyen.';
    } else {
        try {
            $insert = $pdo->prepare(
                "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'user')"
            );
            $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            log_activity((int) $admin['id'], 'user_created', 'Webes felhasználó létrehozva');
            flash('A felhasználó létrejött.');
            redirect('/users.php');
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                $errorMessage = 'A felhasználónév vagy e-mail-cím már használatban van.';
            } else {
                throw $error;
            }
        }
    }
}
$users = $pdo->query('SELECT id,username,email,role,created_at,last_login_at FROM users ORDER BY id DESC')->fetchAll();
$messages = flashes();
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Felhasználók · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head>
<body><div class="layout">
  <?php require __DIR__ . '/partials/nav.php'; ?>
  <main class="main">
    <header class="topbar"><div><span class="eyebrow">ADMINISZTRÁCIÓ</span><h1>Felhasználók</h1></div><div class="profile"><?= e($admin['username']) ?></div></header>
    <?php foreach ($messages as [$message,$type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?>
    <?php if ($errorMessage !== ''): ?><div class="notice danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <section class="admin-columns">
      <article class="stat-card"><span>ÚJ WEBES FIÓK</span><h2 class="admin-title">Felhasználó létrehozása</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <label>Felhasználónév<input name="username" required minlength="3" maxlength="64"></label>
          <label>E-mail<input name="email" type="email" required maxlength="190"></label>
          <label>Jelszó (legalább 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label>
          <button class="button primary wide" type="submit">Fiók létrehozása</button>
        </form>
      </article>
      <div class="table-wrap"><table><thead><tr><th>FELHASZNÁLÓ</th><th>E-MAIL</th><th>SZEREP</th><th>UTOLSÓ BELÉPÉS</th></tr></thead><tbody>
        <?php foreach ($users as $account): ?><tr><td><?= e($account['username']) ?></td><td><?= e($account['email']) ?></td><td><?= e($account['role']) ?></td><td><?= e($account['last_login_at'] ?? '—') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
  </main>
 </div>
</body>
</html>
