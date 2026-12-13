<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';
$admin = require_admin();
$pdo = GamePanel\Database::connection();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
        $error = 'A felhasználónév 3–64 karakteres lehet (betű, szám, pont, kötőjel, aláhúzás).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Adj meg érvényes e-mail-címet.';
    } elseif (strlen($password) < 14) {
        $error = 'A jelszó legalább 14 karakter legyen.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'user')");
            $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            flash('A felhasználó létrejött.');
            redirect('/admin/users.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'A felhasználónév vagy e-mail-cím már használatban van.';
            } else {
                throw $exception;
            }
        }
    }
}
$users = $pdo->query('SELECT id,username,email,role,created_at FROM users ORDER BY id DESC')->fetchAll();
$flashes = take_flashes();
?>
<!doctype html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Felhasználók · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head><body><div class="layout"><aside class="sidebar"><a class="brand" href="/"><span class="brand-mark">G</span><span>Game<span class="brand-light">Panel</span></span></a><div class="nav-caption">MENÜ</div><a class="nav-item" href="/"><span>▦</span> Áttekintés</a><a class="nav-item active" href="/admin/users.php"><span>♙</span> Felhasználók</a><div class="sidebar-bottom"><a class="nav-item" href="/">← Vissza a panelhez</a></div></aside><main class="main"><header class="topbar"><div><span class="eyebrow">ADMINISZTRÁCIÓ</span><h1>Felhasználók</h1></div><div class="profile"><?= e($admin['username']) ?></div></header><?php foreach ($flashes as [$message,$type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?><?php if ($error): ?><div class="notice danger"><?= e($error) ?></div><?php endif; ?><section class="admin-columns"><div class="stat-card"><span>ÚJ FIÓK</span><h2 class="admin-title">Felhasználó létrehozása</h2><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Felhasználónév<input name="username" required minlength="3" maxlength="64"></label><label>E-mail<input name="email" type="email" required maxlength="190"></label><label>Ideiglenes jelszó (min. 14 karakter)<input name="password" type="password" required minlength="14" autocomplete="new-password"></label><button class="button primary wide">Fiók létrehozása</button></form></div><div class="table-wrap"><table><thead><tr><th>FELHASZNÁLÓ</th><th>E-MAIL</th><th>JOGOSULTSÁG</th><th>REGISZTRÁLT</th></tr></thead><tbody><?php foreach ($users as $row): ?><tr><td><?= e($row['username']) ?></td><td><?= e($row['email']) ?></td><td><?= e($row['role']) ?></td><td><?= e($row['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section><footer>Nyilvános önregisztráció ki van kapcsolva.</footer></main></div></body></html>
