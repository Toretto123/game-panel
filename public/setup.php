<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

$token = trim((string) (app_config()['setup_token'] ?? ''));
if (strlen($token) < 32 || str_contains($token, 'REPLACE_')) {
    http_response_code(404);
    exit('Az első admin beállítása nincs engedélyezve.');
}

$pdo = GamePanel\Database::connection();
try {
    $accountCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $error) {
    error_log('GamePanel setup schema check failed: ' . get_class($error) . ' ' . $error->getCode());
    http_response_code(503);
    exit('Az adatbázis táblái hiányoznak. Importáld előbb a schema.sql fájlt.');
}
if ($accountCount !== 0) {
    http_response_code(404);
    exit('Az első admin fiók már létrejött.');
}

$errorMessage = '';
$created = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $providedToken = (string) ($_POST['setup_token'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!hash_equals($token, $providedToken)) {
        $errorMessage = 'Hibás telepítési token.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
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
            try {
                if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
                    http_response_code(404);
                    exit('Az első admin fiók már létrejött.');
                }
                $insert = $pdo->prepare(
                    "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'admin')"
                );
                $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $created = true;
            } catch (PDOException $error) {
                if ($error->getCode() === '23000') {
                    $errorMessage = 'A felhasználónév vagy e-mail-cím már foglalt.';
                } else {
                    throw $error;
                }
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('gamepanel-first-admin')");
            }
        }
    }
}
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Első admin · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head>
<body class="auth-page">
  <main class="auth-card">
    <a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a>
    <span class="eyebrow">KEZDETI BEÁLLÍTÁS</span>
    <?php if ($created): ?>
      <h1>Admin létrehozva</h1>
      <p>Töröld a `setup_token` sort a privát konfigurációból, majd lépj be.</p>
      <a class="button primary wide" href="/login.php">Belépés</a>
    <?php else: ?>
      <h1>Admin fiók</h1><p>Ez az oldal csak az első admin létrehozásáig működik.</p>
      <?php if ($errorMessage !== ''): ?><div class="notice danger"><?= e($errorMessage) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label>Telepítési token<input name="setup_token" type="password" required autocomplete="off"></label>
        <label>Felhasználónév<input name="username" required minlength="3" maxlength="64" autocomplete="username"></label>
        <label>E-mail<input name="email" type="email" required autocomplete="email"></label>
        <label>Jelszó (legalább 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label>
        <button class="button primary wide" type="submit">Admin létrehozása</button>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>
