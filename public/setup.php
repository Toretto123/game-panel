<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = GamePanel\Database::connection();
$setupToken = trim((string) (app_config()['setup_token'] ?? ''));
$error = '';
$done = false;

if ($setupToken === '' || str_contains($setupToken, 'REPLACE_')) {
    http_response_code(404);
    exit('Az első admin beállítás nincs engedélyezve.');
}

$count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count > 0) {
    http_response_code(404);
    exit('A kezdeti telepítés már befejeződött.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $providedToken = (string) ($_POST['setup_token'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!hash_equals($setupToken, $providedToken)) {
        $error = 'Hibás telepítési token.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
        $error = 'A felhasználónév 3–64 karakteres legyen.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Adj meg érvényes e-mail-címet.';
    } elseif (strlen($password) < 14) {
        $error = 'A jelszó legalább 14 karakter legyen.';
    } else {
        $lock = (int) $pdo->query("SELECT GET_LOCK('gamepanel-initial-admin', 10)")->fetchColumn();
        if ($lock !== 1) {
            $error = 'A kezdeti beállítás foglalt. Próbáld újra.';
        } else {
            try {
                if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                    http_response_code(404);
                    exit('A kezdeti telepítés már befejeződött.');
                }
                $stmt = $pdo->prepare("INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'admin')");
                $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $done = true;
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'A felhasználónév vagy e-mail-cím már foglalt.';
                } else {
                    throw $exception;
                }
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('gamepanel-initial-admin')");
            }
        }
    }
}
?>
<!doctype html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Első admin beállítása · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head><body class="auth-page"><div class="auth-card"><a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a><span class="eyebrow">KEZDETI BEÁLLÍTÁS</span><?php if ($done): ?><h1>Admin létrehozva</h1><p>A telepítés befejeződött. Biztonsági okból töröld a `setup_token` értéket a konfigurációból, majd jelentkezz be.</p><a class="button primary wide" href="/login.php">Tovább a bejelentkezéshez</a><?php else: ?><h1>Admin fiók</h1><p>Ez az oldal csak addig használható, amíg nincs felhasználó az adatbázisban.</p><?php if ($error): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Telepítési token<input name="setup_token" type="password" required autocomplete="off"></label><label>Felhasználónév<input name="username" required minlength="3" maxlength="64" autocomplete="username"></label><label>E-mail<input name="email" type="email" required autocomplete="email"></label><label>Admin jelszó (legalább 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label><button class="button primary wide" type="submit">Admin létrehozása</button></form><?php endif; ?></div></body></html>
