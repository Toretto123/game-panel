<?php
declare(strict_types=1);

const ROOT = '/home/servers';
const TEMPLATE = '/home/templates/cs16';
const CONFIG = '/etc/gamepanel/servers';

function agent_run(array $command, ?string $input = null, int $timeout = 90): string
{
    $pipes = [];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, null, ['PATH' => '/usr/sbin:/usr/bin:/sbin:/bin']);
    if (!is_resource($process)) {
        throw new RuntimeException('Nem indítható rendszerfolyamat.');
    }

    fwrite($pipes[0], $input ?? '');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $stderr = '';
    $started = time();
    $exitCode = -1;
    do {
        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if (time() - $started > $timeout) {
            proc_terminate($process, 9);
            throw new RuntimeException('A VPS-művelet túllépte az időkorlátot.');
        }
        usleep(100000);
    } while (true);
    $stdout .= stream_get_contents($pipes[1]);
    $stderr .= stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $closeCode = proc_close($process);
    if ($exitCode < 0) {
        $exitCode = $closeCode;
    }
    if ($exitCode !== 0) {
        error_log('GamePanel agent command failed: ' . implode(' ', $command) . ' ' . substr($stderr, 0, 1000));
        throw new RuntimeException('A VPS-művelet nem sikerült.');
    }
    return trim($stdout);
}

function valid_id(mixed $id): int
{
    if (!is_int($id) || $id < 1 || $id > 999999999) {
        throw new RuntimeException('Érvénytelen szerverazonosító.');
    }
    return $id;
}

function path_for(int $id): string
{
    return ROOT . '/server-' . $id;
}

function remove_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        if (!unlink($path)) {
            throw new RuntimeException('A fájl nem törölhető.');
        }
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
        remove_tree($entry->getPathname());
    }
    if (!rmdir($path)) {
        throw new RuntimeException('A könyvtár nem törölhető.');
    }
}

function copy_template(string $source, string $destination): void
{
    if (!is_dir($source) || is_link($source)) {
        throw new RuntimeException('A CS 1.6 sablon nem található.');
    }
    if (!mkdir($destination, 0755, true)) {
        throw new RuntimeException('A szerverkönyvtár nem hozható létre.');
    }
    foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isLink()) {
            throw new RuntimeException('Szimbolikus link nem engedélyezett a sablonban.');
        }
        $target = $destination . '/' . $entry->getFilename();
        if ($entry->isDir()) {
            copy_template($entry->getPathname(), $target);
        } elseif ($entry->isFile() && !copy($entry->getPathname(), $target)) {
            throw new RuntimeException('Sablonfájl másolása nem sikerült.');
        }
    }
}

function prepare_permissions(int $id, string $path): void
{
    $user = 'gp-' . $id;
    agent_run(['/usr/bin/chown', '-R', $user . ':' . $user, $path]);
    agent_run(['/usr/bin/find', $path, '-type', 'd', '-exec', '/bin/chmod', '2770', '{}', '+']);
    agent_run(['/usr/bin/find', $path, '-type', 'f', '-exec', '/bin/chmod', 'g+rwX', '{}', '+']);
    agent_run(['/bin/chown', 'root:' . $user, $path]);
    agent_run(['/bin/chmod', '0751', $path]);
}

function server_config(int $id): array
{
    $path = CONFIG . '/' . $id . '.env';
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('A szerver beállítófájlja nem található.');
    }
    $values = parse_ini_file($path, false, INI_SCANNER_RAW);
    if (!is_array($values) || !isset($values['PORT'])) {
        throw new RuntimeException('A szerver beállítófájlja hibás.');
    }
    return $values;
}

function ensure_server(int $id): string
{
    $path = path_for($id);
    if (!is_dir($path) || is_link($path) || realpath($path) !== $path) {
        throw new RuntimeException('A szerver könyvtára nem található.');
    }
    return $path;
}

function random_password(): string
{
    return bin2hex(random_bytes(18));
}

function system_user_exists(string $username): bool
{
    foreach (file('/etc/passwd', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with($line, $username . ':')) {
            return true;
        }
    }
    return false;
}

function create_server(array $request): array
{
    $id = valid_id($request['server_id'] ?? null);
    $port = $request['port'] ?? null;
    if (!is_int($port) || $port < 27015 || $port > 27100) {
        throw new RuntimeException('Érvénytelen játékszerver-port.');
    }
    $path = path_for($id);
    if (file_exists($path) || is_link($path)) {
        throw new RuntimeException('A szerver könyvtára már létezik.');
    }
    foreach (glob(CONFIG . '/*.env') ?: [] as $configFile) {
        $values = parse_ini_file($configFile, false, INI_SCANNER_RAW);
        if ((int) ($values['PORT'] ?? 0) === $port) {
            throw new RuntimeException('A portot már egy kezelt szerver használja.');
        }
    }
    $listeners = agent_run(['/usr/bin/ss', '-H', '-lun']);
    foreach (preg_split('/\R/', $listeners) as $line) {
        if (preg_match('/:' . preg_quote((string) $port, '/') . '\s/', $line)) {
            throw new RuntimeException('A portot már egy folyamat használja.');
        }
    }
    copy_template(TEMPLATE, $path);
    try {
        agent_run(['/usr/sbin/useradd', '--system', '--user-group', '--home-dir', $path, '--no-create-home', '--shell', '/usr/sbin/nologin', 'gp-' . $id]);
        prepare_permissions($id, $path);
        $env = CONFIG . '/' . $id . '.env';
        if (file_put_contents($env, "PORT={$port}\n", LOCK_EX) === false) {
            throw new RuntimeException('A szerver beállítása nem írható.');
        }
        chmod($env, 0640);
        agent_run(['/bin/systemctl', 'daemon-reload']);
    } catch (Throwable $error) {
        remove_tree($path);
        throw $error;
    }
    return ['server_id' => $id, 'port' => $port];
}

function valid_fastdl_url(mixed $url): string
{
    if (!is_string($url) || strlen($url) > 250 || !filter_var($url, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('Érvénytelen FastDL URL.');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
        throw new RuntimeException('A FastDL címnek HTTPS URL-nek kell lennie.');
    }
    return rtrim($url, '/');
}

function set_download_url(int $id, string $path, string $baseUrl): string
{
    $url = valid_fastdl_url($baseUrl) . '/fastdl/server-' . $id . '/fastdl';
    $directory = $path . '/fastdl';
    if (is_link($directory)) {
        throw new RuntimeException('A FastDL könyvtár nem lehet szimbolikus link.');
    }
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('A FastDL könyvtár nem hozható létre.');
    }
    if (is_link($directory . '/cstrike')) {
        throw new RuntimeException('A FastDL cstrike könyvtár nem lehet szimbolikus link.');
    }
    if (!is_dir($directory . '/cstrike') && !mkdir($directory . '/cstrike', 02775, true)) {
        throw new RuntimeException('A FastDL cstrike könyvtár nem hozható létre.');
    }
    agent_run(['/bin/chown', '-R', 'gp-' . $id . ':gp-' . $id, $directory]);
    agent_run(['/usr/bin/find', $directory, '-type', 'd', '-exec', '/bin/chmod', '2775', '{}', '+']);
    agent_run(['/usr/bin/find', $directory, '-type', 'f', '-exec', '/bin/chmod', 'g+rwX,o+r', '{}', '+']);

    $config = $path . '/cstrike/server.cfg';
    if (is_link(dirname($config)) || is_link($config)) {
        throw new RuntimeException('A server.cfg útvonala nem lehet szimbolikus link.');
    }
    if (!is_dir(dirname($config)) && !mkdir(dirname($config), 0770, true)) {
        throw new RuntimeException('A cstrike könyvtár nem hozható létre.');
    }
    $contents = is_file($config) ? file_get_contents($config) : '';
    if (!is_string($contents)) {
        throw new RuntimeException('A server.cfg nem olvasható.');
    }
    $contents = preg_replace('/^\s*sv_downloadurl\b.*$/mi', '', $contents);
    $contents = preg_replace('/^\s*sv_allowdownload\b.*$/mi', '', (string) $contents);
    $contents = rtrim((string) $contents) . "\nsv_allowdownload 1\nsv_downloadurl \"{$url}\"\n";
    if (file_put_contents($config, $contents, LOCK_EX) === false) {
        throw new RuntimeException('A FastDL beállítás nem írható.');
    }
    agent_run(['/bin/chown', 'gp-' . $id . ':gp-' . $id, $config]);
    return $url;
}

function handle_request(array $request): array
{
    $action = $request['action'] ?? null;
    if ($action === 'ping') {
        return ['hostname' => gethostname() ?: 'Game VPS', 'template_ready' => is_file(TEMPLATE . '/hlds_run')];
    }
    if (!in_array($action, ['create', 'start', 'stop', 'restart', 'reinstall', 'create_mysql', 'create_ftp', 'create_fastdl'], true)) {
        throw new RuntimeException('Nem támogatott művelet.');
    }
    if ($action === 'create') {
        return create_server($request);
    }
    $id = valid_id($request['server_id'] ?? null);
    $path = ensure_server($id);

    if (in_array($action, ['start', 'stop', 'restart'], true)) {
        if ($action === 'stop') {
            agent_run(['/bin/systemctl', 'disable', '--now', 'gamepanel@' . $id . '.service']);
        } elseif ($action === 'start') {
            agent_run(['/bin/systemctl', 'enable', '--now', 'gamepanel@' . $id . '.service']);
        } else {
            agent_run(['/bin/systemctl', 'restart', 'gamepanel@' . $id . '.service']);
            agent_run(['/bin/systemctl', 'enable', 'gamepanel@' . $id . '.service']);
        }
        return ['status' => $action === 'stop' ? 'stopped' : 'running'];
    }

    if ($action === 'reinstall') {
        agent_run(['/bin/systemctl', 'disable', '--now', 'gamepanel@' . $id . '.service']);
        $hadFastdl = is_dir($path . '/fastdl') && !is_link($path . '/fastdl');
        $staging = ROOT . '/.server-' . $id . '-new-' . bin2hex(random_bytes(5));
        $backup = ROOT . '/.server-' . $id . '-old-' . bin2hex(random_bytes(5));
        copy_template(TEMPLATE, $staging);
        if ($hadFastdl) {
            copy_template($path . '/fastdl', $staging . '/fastdl');
        }
        if (!rename($path, $backup)) {
            remove_tree($staging);
            throw new RuntimeException('A régi szerverkönyvtár nem mozgatható.');
        }
        if (!rename($staging, $path)) {
            rename($backup, $path);
            throw new RuntimeException('Az új szerverfájlok nem telepíthetők.');
        }
        remove_tree($backup);
        prepare_permissions($id, $path);
        $fastdl = $path . '/fastdl';
        if (is_dir($fastdl) && !is_link($fastdl)) {
            if ($hadFastdl) {
                set_download_url($id, $path, $request['fastdl_url'] ?? '');
            }
        }
        return ['status' => 'stopped'];
    }

    if ($action === 'create_mysql') {
        $username = 'gp' . $id;
        $database = 'gp_server_' . $id;
        $password = random_password();
        $sql = "CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
            . "CREATE USER '{$username}'@'localhost' IDENTIFIED BY '{$password}';\n"
            . "GRANT ALL PRIVILEGES ON `{$database}`.* TO '{$username}'@'localhost';\nFLUSH PRIVILEGES;\n";
        agent_run(['/usr/bin/mariadb', '--protocol=socket'], $sql);
        return ['username' => $username, 'password' => $password, 'database' => $database, 'host' => 'localhost'];
    }

    if ($action === 'create_ftp') {
        $username = 'gpftp' . $id;
        if (system_user_exists($username)) {
            throw new RuntimeException('Ehhez a szerverhez már létezik FTP-fiók.');
        }
        $password = random_password();
        agent_run(['/usr/sbin/useradd', '--no-create-home', '--home-dir', $path, '--shell', '/usr/sbin/nologin', '--gid', 'gp-' . $id, $username]);
        agent_run(['/usr/sbin/chpasswd'], $username . ':' . $password . "\n");
        $directory = '/etc/vsftpd_user_conf';
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $configPath = $directory . '/' . $username;
        if (file_put_contents($configPath, "local_root={$path}\n", LOCK_EX) === false) {
            throw new RuntimeException('Az FTP-fiók beállítása nem írható.');
        }
        chmod($configPath, 0640);
        agent_run(['/bin/systemctl', 'restart', 'vsftpd']);
        $publicIp = trim((string) @file_get_contents('/etc/gamepanel/public-ip'));
        return ['username' => $username, 'password' => $password, 'host' => $publicIp, 'port' => '21', 'security' => 'Explicit FTPS'];
    }

    if ($action === 'create_fastdl') {
        $url = set_download_url($id, $path, $request['fastdl_url'] ?? '');
        return ['url' => $url];
    }

    throw new RuntimeException('Nem támogatott művelet.');
}

try {
    if (PHP_SAPI !== 'cli' || posix_geteuid() !== 0) {
        throw new RuntimeException('Az agent csak root CLI folyamatként futtatható.');
    }
    $input = stream_get_contents(STDIN, 65537);
    if (!is_string($input) || strlen($input) > 65536) {
        throw new RuntimeException('A kérés hiányzik vagy túl nagy.');
    }
    $request = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($request)) {
        throw new RuntimeException('Hibás kérés.');
    }
    $result = handle_request($request);
    echo json_encode(['ok' => true, 'data' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('GamePanel agent: ' . get_class($error) . ' ' . $error->getMessage());
    echo json_encode(['ok' => false, 'error' => $error->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
    exit(1);
}
