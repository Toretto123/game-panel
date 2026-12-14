<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}
if ((int) GamePanel\Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    redirect('/');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identity = trim((string) ($_POST['identity'] ?? ''));
    $statement = GamePanel\Database::connection()->prepare(
        'SELECT id, password_hash FROM users WHERE username = ? OR email = ? LIMIT 1'
    );
    $statement->execute([$identity, $identity]);
    $account = $statement->fetch();
    $password = (string) ($_POST['password'] ?? '');

    if ($account && password_verify($password, $account['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $account['id'];
        log_activity((int) $account['id'], 'login', 'Sikeres bejelentkezés');
        redirect('/dashboard.php');
    }

    $error = 'Hibás felhasználónév/e-mail vagy jelszó.';
    log_activity(null, 'login_failed', 'Sikertelen bejelentkezési kísérlet');
}
?>
<!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Belépés · GamePanel</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="auth-page">
  <main class="auth-card">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <span class="eyebrow">BIZTONSÁGOS BELÉPÉS</span>
    <h1>Üdvözlünk</h1>
    <p>Jelentkezz be a webes vezérlőpultra.</p>
    <?php if ($error !== ''): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Felhasználónév vagy e-mail
        <input name="identity" required autocomplete="username" maxlength="190">
      </label>
      <label>Jelszó
        <input name="password" type="password" required autocomplete="current-password">
      </label>
      <button class="button primary wide" type="submit">Belépés</button>
    </form>
    <p>Nincs még fiókod? <a href="/register.php">Regisztrálj</a>.</p>
  </main>
</body>
</html>
