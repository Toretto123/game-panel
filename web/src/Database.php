<?php
declare(strict_types=1);

namespace GamePanel;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $config = app_config()['db'] ?? [];
        foreach (['host', 'database', 'username', 'password'] as $field) {
            if (!isset($config[$field]) || !is_string($config[$field]) || $config[$field] === '') {
                throw new RuntimeException('Hiányos adatbázis-beállítás a db.php fájlban.');
            }
        }
        $port = filter_var($config['port'] ?? 3306, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            throw new RuntimeException('Érvénytelen adatbázis-port a db.php fájlban.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $port,
            $config['database']
        );
        self::$connection = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$connection;
    }
}
