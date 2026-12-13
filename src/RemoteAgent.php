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
        $settings = app_config()['ssh'];
        $key = PublicKeyLoader::loadPrivateKey(
            file_get_contents($settings['private_key']) ?: throw new RuntimeException('SSH private key cannot be read.')
        );
        $ssh = new SSH2($settings['host'], (int) $settings['port'], 10);
        $hostKey = $ssh->getServerPublicHostKey();
        if (!is_string($hostKey)) {
            throw new RuntimeException('Could not verify the VPS SSH host key.');
        }
        $parts = explode(' ', trim($hostKey));
        if (count($parts) < 2) {
            throw new RuntimeException('The VPS returned an invalid SSH host key.');
        }
        $keyBlob = base64_decode($parts[1], true);
        if ($keyBlob === false) {
            throw new RuntimeException('The VPS returned an invalid SSH host key.');
        }
        $fingerprint = 'SHA256:' . rtrim(base64_encode(hash('sha256', $keyBlob, true)), '=');
        if (!hash_equals($settings['host_key_sha256'], $fingerprint)) {
            throw new RuntimeException('The VPS SSH host fingerprint does not match configuration.');
        }

        if (!$ssh->login($settings['username'], $key)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        $encoded = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
        $output = $ssh->exec('gamepanel ' . $encoded);
        if ($output === false || $ssh->getExitStatus() !== 0) {
            throw new RuntimeException('The VPS management command failed.');
        }
        $result = json_decode(trim($output), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($result) || !($result['ok'] ?? false)) {
            throw new RuntimeException((string) ($result['error'] ?? 'The VPS returned an invalid response.'));
        }

        return $result;
    }
}
