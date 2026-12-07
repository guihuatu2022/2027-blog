<?php
/**
 * MySQL 5.7+ / MariaDB 10.3+
 */
class MysqlDialect extends DbDialect
{
    public function name(): string
    {
        return 'mysql';
    }

    public static function available(): bool
    {
        return extension_loaded('pdo_mysql');
    }

    public function connect(array $cfg): PDO
    {
        $name = (string) ($cfg['name'] ?? '');
        $socket = trim((string) ($cfg['socket'] ?? ''));
        if ($socket !== '') {
            $dsn = "mysql:unix_socket={$socket};charset=utf8mb4";
        } else {
            $host = (string) ($cfg['host'] ?? '127.0.0.1');
            $port = (int) ($cfg['port'] ?? 3306);
            $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        }
        if ($name !== '') {
            $dsn .= ';dbname=' . $name;
        }
        return new PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['pass'] ?? ''), [
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }

    public function afterConnect(PDO $pdo): void
    {
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
    }

    public function quote(string $identifier): string
    {
        return '`' . str_replace('`', '', $identifier) . '`';
    }

    public function type(string $type): string
    {
        if (starts_with($type, 'str:')) {
            return 'VARCHAR(' . (int) substr($type, 4) . ')';
        }
        switch ($type) {
            case 'pk':
                return 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
            case 'int':
                return 'INT';
            case 'bigint':
                return 'BIGINT';
            case 'bool':
                return 'TINYINT(1)';
            case 'text':
                return 'TEXT';
            case 'longtext':
                return 'MEDIUMTEXT';
            case 'datetime':
                return 'DATETIME';
        }
        throw new InvalidArgumentException('未知字段类型：' . $type);
    }

    public function tableSuffix(): string
    {
        return ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    }
}
