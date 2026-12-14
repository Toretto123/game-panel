<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$pdo = GamePanel\Database::connection();
if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    redirect('/login.php');
}

$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
        $errorMessage = 'A felhasználónév 3–64 karakterből állhat.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Adj meg érvényes e-mail-címet.';
    } elseif (strlen($password) < 14) {
        $errorMessage = 'A jelszó legalább 14 karakter legyen.';
    } else {
        $lock = (int) $pdo->query("SELECT GET_LOCK('gamepanel-first-admin', 10)")->fetchColumn();
        if ($lock !== 1) {
            $errorMessage = 'Nem sikerült elindítani a biztonságos beállítást. Próbáld újra.';
        } else {
            $alreadyCreated = false;
            $created = false;
            try {
                if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
                    $alreadyCreated = true;
                } else {
                    $insert = $pdo->prepare(
                        "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'admin')"
                    );
                    $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                    log_activity((int) $_SESSION['user_id'], 'admin_created', 'Az első adminfiók létrejött');
                    $created = true;
                }
            } catch (PDOException $error) {
                if ($error->getCode() === '23000') {
                    $errorMessage = 'A felhasználónév vagy e-mail-cím már foglalt.';
                } else {
                    throw $error;
                }
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('gamepanel-first-admin')");
            }
            if ($alreadyCreated) {
                redirect('/login.php');
            }
            if ($created) {
                redirect('/dashboard.php');
            }
        }
    }
}
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Admin létrehozása · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head>
<body class="auth-page">
  <main class="auth-card">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <span class="eyebrow">ELSŐ INDÍTÁS</span>
    <h1>Admin fiók</h1>
    <p>Hozd létre az első adminfiókot. Ez a lehetőség az első fiók létrehozása után automatikusan megszűnik.</p>
    <div class="notice danger">Aki először regisztrál, adminisztrátori hozzáférést kap. Telepítés után azonnal hozd létre a saját fiókodat.</div>
    <?php if ($errorMessage !== ''): ?><div class="notice danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Felhasználónév<input name="username" required minlength="3" maxlength="64" autocomplete="username"></label>
      <label>E-mail<input name="email" type="email" required autocomplete="email"></label>
      <label>Jelszó (legalább 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label>
      <button class="button primary wide" type="submit">Admin létrehozása</button>
    </form>
  </main>
</body>
</html>
