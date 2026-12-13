<?php
declare(strict_types=1);

return [
    'base_url' => 'https://panel.example.com',
    'database' => [
        'dsn' => 'mysql:host=localhost;dbname=game_panel;charset=utf8mb4',
        'username' => 'game_panel_user',
        'password' => 'REPLACE_ME',
    ],
    'ssh' => [
        'host' => 'GAME_VPS_HOST_OR_IP',
        'port' => 22,
        'username' => 'gamepanel',
        'private_key' => '/home/CPANEL_USER/.ssh/gamepanel_ed25519',
        'host_key_sha256' => 'REPLACE_WITH_SHA256_FINGERPRINT',
    ],
];
