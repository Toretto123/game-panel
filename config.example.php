<?php
declare(strict_types=1);

return [
    'base_url' => 'https://panel.example.com',
    'setup_token' => 'REPLACE_WITH_AT_LEAST_32_RANDOM_CHARACTERS',
    'database' => [
        'dsn' => 'mysql:host=localhost;dbname=CHANGE_DATABASE;charset=utf8mb4',
        'username' => 'CHANGE_DATABASE_USER',
        'password' => 'CHANGE_DATABASE_PASSWORD',
    ],
];
