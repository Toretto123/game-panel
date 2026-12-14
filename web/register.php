<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$pdo = GamePanel\Database::connection();
if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    redirect('/');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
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
        try {
            $insert = $pdo->prepare(
                "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'user')"
            );
            $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            log_activity($userId, 'user_registered', 'Új felhasználói fiók létrejött');
            redirect('/dashboard.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'A felhasználónév vagy e-mail-cím már használatban van.';
            } else {
                throw $exception;
            }
        }
    }
}
?>
<!doctype html>
<html lang="hu">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Regisztráció · GamePanel</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="auth-page">
  <main class="auth-card">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <span class="eyebrow">ÚJ FIÓK</span>
    <h1>Regisztráció</h1>
    <p>Hozz létre egy fiókot, majd rendelj CS 1.6 játékszervert.</p>
    <?php if ($error !== ''): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Felhasználónév<input name="username" required minlength="3" maxlength="64" autocomplete="username"></label>
      <label>E-mail<input name="email" type="email" required maxlength="190" autocomplete="email"></label>
      <label>Jelszó (legalább 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label>
      <button class="button primary wide" type="submit">Regisztráció</button>
    </form>
    <p>Már van fiókod? <a href="/login.php">Lépj be</a>.</p>
  </main>
</body>
</html>
