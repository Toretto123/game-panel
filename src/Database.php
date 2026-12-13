<?php
declare(strict_types=1);

namespace GamePanel;

use PDO;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $database = app_config()['database'] ?? [];
            foreach (['dsn', 'username', 'password'] as $key) {
                if (!isset($database[$key]) || !is_string($database[$key]) || $database[$key] === '') {
                    throw new \RuntimeException('Az adatbázis-beállítás hiányos.');
                }
            }
            self::$connection = new PDO($database['dsn'], $database['username'], $database['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }

        return self::$connection;
    }
}
