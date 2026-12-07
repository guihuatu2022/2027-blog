<?php
/**
 * 数据库方言：把不同数据库在连接、建表、加引号上的差异集中在这里
 * 以后要支持 PostgreSQL，只需新增一个实现类
 */
abstract class DbDialect
{
    abstract public function name(): string;

    abstract public function connect(array $cfg): PDO;

    public function afterConnect(PDO $pdo): void
    {
    }

    /** 给表名/字段名加引号 */
    abstract public function quote(string $identifier): string;

    /**
     * 把通用的字段类型翻译成本数据库的写法
     * 通用类型：pk（自增主键）、int、bigint、bool、str:N、text、longtext、datetime
     */
    abstract public function type(string $type): string;

    /** 建表语句末尾（例如 MySQL 的字符集） */
    public function tableSuffix(): string
    {
        return '';
    }

    /** 检查运行环境是否具备该驱动 */
    abstract public static function available(): bool;
}
