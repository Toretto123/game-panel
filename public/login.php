<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$pdo = GamePanel\Database::connection();
$firstAdminNeeded = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($firstAdminNeeded) {
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
            $error = 'A felhasználónév 3–64 karakterből állhat.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adj meg érvényes e-mail-címet.';
        } elseif (strlen($password) < 14) {
            $error = 'A jelszó legalább 14 karakter legyen.';
        } else {
            $lock = (int) $pdo->query("SELECT GET_LOCK('gamepanel-first-admin', 10)")->fetchColumn();
            if ($lock !== 1) {
                $error = 'Az admin létrehozása nem sikerült. Frissítsd az oldalt, és próbáld újra.';
            } else {
                try {
                    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
                        $firstAdminNeeded = false;
                        $notice = 'Az első admin már létrejött. Jelentkezz be.';
                    } else {
                        $insert = $pdo->prepare(
                            "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'admin')"
                        );
                        $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                        log_activity((int) $_SESSION['user_id'], 'first_admin_created', 'Első admin fiók létrehozva');
                        redirect('/dashboard.php');
                    }
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        $error = 'A felhasználónév vagy e-mail-cím már foglalt.';
                    } else {
                        throw $exception;
                    }
                } finally {
                    $pdo->query("SELECT RELEASE_LOCK('gamepanel-first-admin')");
                }
            }
        }
    } else {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $statement = $pdo->prepare(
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
}
?>
<!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $firstAdminNeeded ? 'Első admin' : 'Belépés' ?> · GamePanel</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="auth-page">
  <main class="auth-card">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <span class="eyebrow"><?= $firstAdminNeeded ? 'ELSŐ INDÍTÁS' : 'BIZTONSÁGOS BELÉPÉS' ?></span>
    <h1><?= $firstAdminNeeded ? 'Admin fiók létrehozása' : 'Üdvözlünk' ?></h1>
    <p><?= $firstAdminNeeded ? 'Az adatbázis kész. Hozd létre az első, admin jogosultságú fiókot.' : 'Jelentkezz be a webes vezérlőpultra.' ?></p>
    <?php if ($notice !== ''): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <?php if ($firstAdminNeeded): ?>
        <label>Felhasználónév
          <input name="username" required minlength="3" maxlength="64" autocomplete="username">
        </label>
        <label>E-mail
          <input name="email" type="email" required maxlength="190" autocomplete="email">
        </label>
        <label>Jelszó (legalább 14 karakter)
          <input name="password" type="password" required minlength="14" autocomplete="new-password">
        </label>
        <button class="button primary wide" type="submit">Admin létrehozása</button>
      <?php else: ?>
        <label>Felhasználónév vagy e-mail
          <input name="identity" required autocomplete="username" maxlength="190">
        </label>
        <label>Jelszó
          <input name="password" type="password" required autocomplete="current-password">
        </label>
        <button class="button primary wide" type="submit">Belépés</button>
      <?php endif; ?>
    </form>
  </main>
</body>
</html>
