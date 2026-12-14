<?php
declare(strict_types=1);

namespace GamePanel;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class RemoteAgent
{
    public function request(array $payload): array
    {
        $settings = [];
        $query = Database::connection()->query(
            "SELECT setting_key, setting_value FROM panel_settings WHERE setting_key LIKE 'ssh_%' OR setting_key='fastdl_url'"
        );
        foreach ($query as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        foreach (['ssh_host', 'ssh_port', 'ssh_user', 'ssh_private_key', 'ssh_host_fingerprint'] as $required) {
            if (empty($settings[$required])) {
                throw new RuntimeException('Előbb mentsd el az SSH-beállításokat a VPS kapcsolat menüben.');
            }
        }

        $privateKey = decrypt_setting($settings['ssh_private_key']);
        $passphrase = isset($settings['ssh_passphrase']) && $settings['ssh_passphrase'] !== ''
            ? decrypt_setting($settings['ssh_passphrase'])
            : false;
        $key = PublicKeyLoader::loadPrivateKey($privateKey, $passphrase ?: false);

        $ssh = new SSH2($settings['ssh_host'], (int) $settings['ssh_port'], 15);
        $ssh->setTimeout(90);
        $hostKey = $ssh->getServerPublicHostKey();
        if (!is_string($hostKey)) {
            throw new RuntimeException('A VPS SSH hostkulcsa nem ellenőrizhető.');
        }
        $parts = explode(' ', trim($hostKey));
        $blob = isset($parts[1]) ? base64_decode($parts[1], true) : false;
        if ($blob === false) {
            throw new RuntimeException('A VPS érvénytelen SSH hostkulcsot adott vissza.');
        }
        $fingerprint = 'SHA256:' . rtrim(base64_encode(hash('sha256', $blob, true)), '=');
        if (!hash_equals($settings['ssh_host_fingerprint'], $fingerprint)) {
            throw new RuntimeException('A VPS SSH hostkulcs-ujjlenyomata nem egyezik a mentett értékkel.');
        }

        if (!$ssh->login($settings['ssh_user'], $key)) {
            throw new RuntimeException('Az SSH-kulcsos belépés nem sikerült.');
        }

        $request = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
        $output = $ssh->exec('gamepanel ' . $request);
        if (!is_string($output) || $ssh->getExitStatus() !== 0) {
            throw new RuntimeException('A VPS-kezelő művelet nem sikerült.');
        }
        $response = json_decode(trim($output), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($response) || !($response['ok'] ?? false)) {
            throw new RuntimeException((string) ($response['error'] ?? 'A VPS válasza érvénytelen.'));
        }
        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }
}
