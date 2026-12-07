<?php
/**
 * 数据库访问层（PDO 封装）
 * 同时支持 MySQL / MariaDB 与 SQLite，差异由 core/db/ 下的方言类处理
 * 所有查询都使用预处理语句，杜绝 SQL 注入
 */
final class DB
{
    /** @var PDO|null */
    private static $pdo = null;
    /** @var DbDialect|null */
    private static $dialect = null;
    /** @var string */
    private static $prefix = 'sy_';

    /** 连接配置快照，用于长任务断线重连 */
    private static $lastCfg = null;

    /** 用配置连接（安装向导会直接传入配置测试） */
    public static function connect(array $cfg): PDO
    {
        self::$lastCfg = $cfg;
        $driver = $cfg['driver'] ?? 'sqlite';
        self::$dialect = self::makeDialect($driver);
        self::$prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($cfg['prefix'] ?? 'sy_'));
        self::$pdo = self::$dialect->connect($cfg);
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        self::$dialect->afterConnect(self::$pdo);
        return self::$pdo;
    }

    public static function makeDialect(string $driver): DbDialect
    {
        switch ($driver) {
            case 'mysql':
                return new MysqlDialect();
            case 'sqlite':
                return new SqliteDialect();
            default:
                throw new RuntimeException('不支持的数据库类型：' . $driver);
        }
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::connect((array) App::config('db', []));
        }
        return self::$pdo;
    }

    public static function dialect(): DbDialect
    {
        self::pdo();
        return self::$dialect;
    }

    public static function driver(): string
    {
        return self::dialect()->name();
    }

    /** 带前缀的表名，并按数据库类型加引号 */
    public static function t(string $table): string
    {
        return self::dialect()->quote(self::$prefix . $table);
    }

    public static function prefix(): string
    {
        return self::$prefix;
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $attempt = 0;
        while (true) {
            $pdo = self::pdo();
            try {
                $stmt = $pdo->prepare($sql);
                $i = 1;
                foreach ($params as $key => $value) {
                    $type = PDO::PARAM_STR;
                    if (is_int($value)) {
                        $type = PDO::PARAM_INT;
                    } elseif (is_bool($value)) {
                        $value = $value ? 1 : 0;
                        $type = PDO::PARAM_INT;
                    } elseif ($value === null) {
                        $type = PDO::PARAM_NULL;
                    }
                    $stmt->bindValue(is_int($key) ? $i++ : $key, $value, $type);
                }
                $stmt->execute();
                return $stmt;
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                $goneAway = self::driver() === 'mysql' && (strpos($msg, '2006') !== false || strpos($msg, '2013') !== false || stripos($msg, 'gone away') !== false);
                if ($attempt === 0 && $goneAway && !$pdo->inTransaction()) {
                    $attempt++;
                    self::$pdo = null;
                    self::connect(self::$lastCfg ?? (array) App::config('db', []));
                    continue;
                }
                throw $e;
            }
        }
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::q($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::q($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = [])
    {
        $v = self::q($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $quoted = array_map([self::dialect(), 'quote'], $cols);
        $sql = 'INSERT INTO ' . self::t($table) . ' (' . implode(', ', $quoted) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')';
        self::q($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = self::dialect()->quote($col) . ' = ?';
        }
        $sql = 'UPDATE ' . self::t($table) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::q($sql, array_merge(array_values($data), $params))->rowCount();
    }

    public static function delete(string $table, string $where, array $params = []): int
    {
        return self::q('DELETE FROM ' . self::t($table) . ' WHERE ' . $where, $params)->rowCount();
    }

    /** 事务：DB::tx(function () { ... }); 出错自动回滚 */
    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** 分页取数：返回 [rows, total, page, pages]（COUNT 查询自动剥离 ORDER BY，兼容 ONLY_FULL_GROUP_BY） */
    public static function paginate(string $select, string $from, array $params, int $page, int $perPage): array
    {
        $perPage = max(1, min(100, $perPage));
        $countFrom = preg_replace('/\s+ORDER\s+BY\s+[^()]*$/is', '', $from);
        $total = (int) self::val('SELECT COUNT(*) ' . $countFrom, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;
        $rows = self::all($select . ' ' . $from . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset, $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** 按分组键切片分页（默认按数字键倒序，保留原始键名） */
    public static function slicePage(array $buckets, int $page, int $perPage = 5, bool $sortDesc = true): array
    {
        if ($sortDesc) {
            krsort($buckets, SORT_NUMERIC);
        }
        $perPage = max(1, $perPage);
        $totalGroups = count($buckets);
        $pages = max(1, (int) ceil($totalGroups / $perPage));
        $page = max(1, min($page, $pages));
        $groups = array_slice($buckets, ($page - 1) * $perPage, $perPage, true);
        return ['groups' => $groups, 'total_groups' => $totalGroups, 'page' => $page, 'pages' => $pages];
    }
}
