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
                throw new RuntimeException('Hiányos MySQL-beállítás: töltsd ki a host, database, username és password mezőket a db.php fájlban.');
            }
        }
        $port = filter_var($config['port'] ?? 3306, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            throw new RuntimeException('Érvénytelen MySQL-port a db.php fájlban.');
        }
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('A tárhelyen engedélyezni kell a PHP pdo_mysql bővítményt.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $port,
            $config['database']
        );
        try {
            self::$connection = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::createSchema(self::$connection);
        } catch (\PDOException $error) {
            error_log('GamePanel MySQL error: ' . $error->getCode());
            throw new RuntimeException(
                'Nem sikerült kapcsolódni a MySQL-adatbázishoz vagy létrehozni a táblákat. Ellenőrizd a db.php adatait és az adatbázis jogosultságait.',
                0,
                $error
            );
        }

        return self::$connection;
    }

    private static function createSchema(PDO $connection): void
    {
        $tables = [
            "CREATE TABLE IF NOT EXISTS users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(64) NOT NULL UNIQUE,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS activity_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NULL,
                event_type VARCHAR(40) NOT NULL,
                details VARCHAR(255) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_activity_created (created_at),
                CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS monitor_checks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                component VARCHAR(40) NOT NULL,
                status ENUM('ok', 'error') NOT NULL,
                details VARCHAR(255) NOT NULL DEFAULT '',
                checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_monitor_component_checked (component, checked_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS servers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                name VARCHAR(64) NOT NULL,
                game VARCHAR(32) NOT NULL DEFAULT 'cs16',
                port SMALLINT UNSIGNED NOT NULL,
                status ENUM('provisioning', 'stopped', 'running', 'error') NOT NULL DEFAULT 'provisioning',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_servers_port (port),
                CONSTRAINT fk_servers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS panel_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value MEDIUMTEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS server_accounts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                server_id BIGINT UNSIGNED NOT NULL,
                account_type ENUM('mysql', 'ftp') NOT NULL,
                username VARCHAR(64) NOT NULL,
                database_name VARCHAR(64) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_server_accounts_server FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE,
                KEY idx_server_accounts_server (server_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS server_actions (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                server_id BIGINT UNSIGNED NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                action VARCHAR(32) NOT NULL,
                result ENUM('success', 'failure') NOT NULL,
                details VARCHAR(500) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_server_actions_server (server_id, created_at),
                CONSTRAINT fk_server_actions_server FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE SET NULL,
                CONSTRAINT fk_server_actions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($tables as $sql) {
            $connection->exec($sql);
        }
    }
}
