<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if (current_user()) redirect('/');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = GamePanel\Database::connection()->prepare('SELECT id, password_hash FROM users WHERE username=? OR email=? LIMIT 1');
    $identity = trim((string) ($_POST['identity'] ?? ''));
    $stmt->execute([$identity, $identity]);
    $row = $stmt->fetch();
    if ($row && password_verify((string) ($_POST['password'] ?? ''), $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['id'];
        redirect('/');
    }
    $error = 'Hibás felhasználónév/e-mail vagy jelszó.';
}
?>
<!doctype html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bejelentkezés · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head><body class="auth-page"><div class="auth-card"><a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a><span class="eyebrow">ÜDV ÚJRA</span><h1>Bejelentkezés</h1><p>Lépj be a szervereid kezeléséhez.</p><?php if ($error): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Felhasználónév vagy e-mail<input name="identity" required autocomplete="username"></label><label>Jelszó<input name="password" type="password" required autocomplete="current-password"></label><button class="button primary wide">Belépés</button></form></div></body></html>
