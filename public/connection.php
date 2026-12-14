<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/src/bootstrap.php';

$admin = require_admin();
$errorMessage = '';
$testResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['form_action'] ?? 'save');
    if ($action === 'test' && remote_agent_enabled()) {
        try {
            $testResult = run_remote(['action' => 'ping']);
            log_activity((int) $admin['id'], 'vps_test', 'SSH-kapcsolat sikeres');
        } catch (Throwable $error) {
            error_log('GamePanel VPS test failed: ' . get_class($error) . ' ' . $error->getCode());
            $errorMessage = 'Nem sikerült kapcsolódni. Ellenőrizd a hostot, portot, kulcsot, ujjlenyomatot és a VPS agent telepítését.';
        }
    } else {
        $host = trim((string) ($_POST['ssh_host'] ?? ''));
        $port = filter_var($_POST['ssh_port'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        $sshUser = trim((string) ($_POST['ssh_user'] ?? ''));
        $fingerprint = trim((string) ($_POST['ssh_host_fingerprint'] ?? ''));
        $fastdl = rtrim(trim((string) ($_POST['fastdl_url'] ?? '')), '/');
        $publicKey = trim((string) ($_POST['ssh_public_key'] ?? ''));
        $privateKey = trim((string) ($_POST['ssh_private_key'] ?? ''));
        $passphrase = (string) ($_POST['ssh_passphrase'] ?? '');
        $storedPrivateKey = setting('ssh_private_key');

        if ($host === '' || strlen($host) > 253 || preg_match('/[\s\/:@]/', $host)) {
            $errorMessage = 'Adj meg érvényes VPS hostnevet vagy IP-címet.';
        } elseif ($port === false || $sshUser !== 'gamepanel') {
            $errorMessage = 'A portnak 1–65535 közötti számnak, az SSH-felhasználónak pedig gamepanelnek kell lennie.';
        } elseif (!preg_match('/^SHA256:[A-Za-z0-9+\/]{43}$/', $fingerprint)) {
            $errorMessage = 'Az ujjlenyomat formátuma legyen SHA256:... (ssh-keygen kimenete).';
        } elseif (
            !filter_var($fastdl, FILTER_VALIDATE_URL)
            || parse_url($fastdl, PHP_URL_SCHEME) !== 'https'
            || !in_array(parse_url($fastdl, PHP_URL_PATH), ['', '/'], true)
            || parse_url($fastdl, PHP_URL_USER) !== null
            || parse_url($fastdl, PHP_URL_PASS) !== null
        ) {
            $errorMessage = 'A FastDL cím teljes HTTPS domain legyen, például https://download.pelda.hu.';
        } elseif ($publicKey !== '' && !preg_match('/^ssh-(ed25519|rsa)\s+[A-Za-z0-9+\/=]+(?:\s+.*)?$/', $publicKey)) {
            $errorMessage = 'A nyilvános SSH-kulcs formátuma hibás.';
        } else {
            try {
                if ($privateKey !== '') {
                    if (strlen($privateKey) > 20000) {
                        throw new RuntimeException('A privát kulcs túl nagy.');
                    }
                    \phpseclib3\Crypt\PublicKeyLoader::loadPrivateKey($privateKey, $passphrase ?: false);
                    save_setting('ssh_private_key', encrypt_setting($privateKey));
                    if ($passphrase !== '') {
                        save_setting('ssh_passphrase', encrypt_setting($passphrase));
                    } else {
                        GamePanel\Database::connection()->prepare("DELETE FROM panel_settings WHERE setting_key='ssh_passphrase'")->execute();
                    }
                } elseif ($storedPrivateKey === null) {
                    throw new RuntimeException('Töltsd fel vagy illeszd be a gamepanel SSH privát kulcsát.');
                }
                if ($publicKey !== '') {
                    save_setting('ssh_public_key', $publicKey);
                }
                foreach ([
                    'ssh_host' => $host,
                    'ssh_port' => (string) $port,
                    'ssh_user' => $sshUser,
                    'ssh_host_fingerprint' => $fingerprint,
                    'fastdl_url' => $fastdl,
                ] as $key => $value) {
                    save_setting($key, $value);
                }
                if ($action === 'save_test') {
                    $testResult = run_remote(['action' => 'ping']);
                } else {
                    flash('A VPS-kapcsolat beállításai mentve. A privát kulcs titkosítva kerül az adatbázisba.');
                    redirect('/connection.php');
                }
            } catch (Throwable $error) {
                error_log('GamePanel VPS settings failed: ' . get_class($error) . ' ' . $error->getCode());
                $errorMessage = $error instanceof RuntimeException
                    ? $error->getMessage()
                    : 'A beállítást nem sikerült ellenőrizni. Nézd meg a PHP naplót.';
            }
        }
        if (isset($_POST['clear_passphrase'])) {
            GamePanel\Database::connection()->prepare("DELETE FROM panel_settings WHERE setting_key='ssh_passphrase'")->execute();
        }
    }
}

$values = [];
foreach (['ssh_host', 'ssh_port', 'ssh_user', 'ssh_host_fingerprint', 'fastdl_url', 'ssh_public_key'] as $key) {
    $values[$key] = setting($key) ?? '';
}
$hasKey = setting('ssh_private_key') !== null;
$messages = flashes();
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>VPS kapcsolat · GamePanel</title><link rel="stylesheet" href="/assets/app.css"></head>
<body><div class="layout">
  <?php $user = $admin; require __DIR__ . '/partials/nav.php'; ?>
  <main class="main">
    <header class="topbar"><div><span class="eyebrow">KAPCSOLAT</span><h1>VPS SSH beállítás</h1></div><div class="profile"><?= e($admin['username']) ?></div></header>
    <?php foreach ($messages as [$message,$type]): ?><div class="notice <?= e($type) ?>"><?= e($message) ?></div><?php endforeach; ?>
    <?php if ($errorMessage !== ''): ?><div class="notice danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <?php if ($testResult): ?><div class="notice">SSH kapcsolat OK — <?= e($testResult['hostname'] ?? 'Game VPS') ?> · CS 1.6 sablon <?= !empty($testResult['template_ready']) ? 'elérhető' : 'hiányzik' ?>.</div><?php endif; ?>
    <div class="notice info">A VPS-kapcsolat adatai a panel adatbázisában tárolódnak. A privát SSH-kulcs AES-256-GCM-mel titkosított; a titkosítási kulcs a webgyökéren kívüli <code>db.php</code>-ban van. Használj külön <code>gamepanel</code> fiókot, ne rootot.</div>
    <form method="post" class="settings-form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <section class="settings-card"><span class="eyebrow">VPS KAPCSOLAT</span>
        <div class="form-grid">
          <label>VPS IP vagy hostnév<input name="ssh_host" value="<?= e($values['ssh_host']) ?>" placeholder="203.0.113.10" required></label>
          <label>SSH port<input type="number" min="1" max="65535" name="ssh_port" value="<?= e($values['ssh_port'] ?: '22') ?>" required></label>
          <label>SSH felhasználó<input name="ssh_user" value="<?= e($values['ssh_user'] ?: 'gamepanel') ?>" readonly required></label>
          <label>SSH hostkulcs-ujjlenyomat<input name="ssh_host_fingerprint" value="<?= e($values['ssh_host_fingerprint']) ?>" placeholder="SHA256:..." required></label>
          <label class="full">FastDL HTTPS domain<input name="fastdl_url" value="<?= e($values['fastdl_url']) ?>" placeholder="https://download.pelda.hu" required></label>
        </div>
      </section>
      <section class="settings-card"><span class="eyebrow">SSH-KULCS</span><p class="muted">Illeszd be a saját gépeden generált kulcspár mindkét részét. A privát kulcsot nem jelenítjük meg újra. Üresen hagyva a már mentett kulcs marad meg. Jelszóval védett kulcsnál add meg a passphrase-t is.</p>
        <?php if ($hasKey): ?><div class="notice">Titkosított privát kulcs már mentve.</div><?php endif; ?>
        <label class="full">Publikus kulcs (ezt telepíti a VPS telepítő)<textarea name="ssh_public_key" rows="2" placeholder="ssh-ed25519 AAAA..."><?= e($values['ssh_public_key']) ?></textarea></label>
        <label class="full">Privát kulcs<textarea name="ssh_private_key" rows="8" autocomplete="off" placeholder="<?= $hasKey ? 'Már van mentett kulcs. Csak cserénél illeszd be az újat.' : '-----BEGIN OPENSSH PRIVATE KEY-----' ?>"></textarea></label>
        <label>Privát kulcs passphrase<input type="password" name="ssh_passphrase" autocomplete="new-password"></label>
        <label class="check-label"><input type="checkbox" name="clear_passphrase" value="1"> Korábbi passphrase törlése</label>
      </section>
      <div class="form-actions"><button class="button primary" name="form_action" value="save" type="submit">Beállítás mentése</button><button class="button green" name="form_action" value="save_test" type="submit">Mentés és SSH teszt</button><button class="button soft" name="form_action" value="test" type="submit" <?= !$hasKey ? 'disabled' : '' ?>>Kapcsolat tesztelése</button></div>
    </form>
    <section class="settings-card help-card"><span class="eyebrow">VPS TELEPÍTÉS</span><p>A Debian 12 telepítő és a korlátozott agent a letöltött projekt <code>vps/</code> mappájában található. A Game VPS-en legyen a CS 1.6 sablon: <code>/home/templates/cs16/hlds_run</code>.</p><p>Az SSH hostkulcs ujjlenyomatát a VPS-en ezzel olvasd ki: <code>ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub -E sha256</code>. Ellenőrizd az értéket külön, mielőtt elmented.</p></section>
  </main>
</div></body></html>
