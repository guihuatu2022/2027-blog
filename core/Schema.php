<?php
/**
 * 数据表结构（一份定义，自动生成 MySQL / SQLite 建表语句）
 * 字段写法：'类型[|null][|default:值]'
 */
final class Schema
{
    /** 表结构版本：每次增减字段都要 +1，升级时自动补齐 */
    const VERSION = 8;

    public static function tables(): array
    {
        $ts = ['created_at' => 'datetime|null', 'updated_at' => 'datetime|null'];
        return [
            'users' => [
                'cols' => [
                    'id' => 'pk', 'username' => 'str:50', 'password_hash' => 'str:255',
                    'remember_token' => 'str:64|null', 'last_login_at' => 'datetime|null',
                ] + $ts,
                'unique' => [['username']],
            ],
            'settings' => [
                'cols' => ['id' => 'pk', 'name' => 'str:100', 'value' => 'longtext|null'],
                'unique' => [['name']],
            ],
            'categories' => [
                'cols' => [
                    'id' => 'pk', 'type' => 'str:10', 'name' => 'str:100', 'slug' => 'str:100',
                    'path' => 'str:255|null', 'sort' => 'int|default:0', 'visibility' => 'str:10|default:public',
                    'parent_id' => 'int|default:0',
                ] + $ts,
                'index' => [['type', 'sort']],
                'unique' => [['type', 'slug']],
            ],
            'posts' => [
                'cols' => [
                    'id' => 'pk', 'category_id' => 'int|default:0', 'title' => 'str:200', 'slug' => 'str:200|null',
                    'content' => 'longtext|null', 'content_html' => 'longtext|null', 'editor' => 'str:10|default:md',
                    'excerpt' => 'text|null', 'tags' => 'str:500|null', 'cover' => 'str:500|null', 'status' => 'str:10|default:draft',
                    'visibility' => 'str:10|default:public', 'password_hash' => 'str:255|null',
                    'is_pinned' => 'bool|default:0', 'weather' => 'str:20|null', 'mood' => 'str:20|null',
                    'views' => 'int|default:0', 'comment_count' => 'int|default:0', 'published_at' => 'datetime|null',
                ] + $ts,
                'index' => [['status', 'visibility', 'published_at'], ['category_id'], ['is_pinned']],
            ],
            'attachments' => [
                'cols' => [
                    'id' => 'pk', 'owner_type' => 'str:20', 'owner_id' => 'int|default:0', 'storage_id' => 'int|default:0',
                    'path' => 'str:500', 'name' => 'str:255', 'size' => 'bigint|default:0', 'mime' => 'str:100|null',
                ] + $ts,
                'index' => [['owner_type', 'owner_id']],
            ],
            'albums' => [
                'cols' => [
                    'id' => 'pk', 'category_id' => 'int|default:0', 'title' => 'str:200', 'slug' => 'str:100',
                    'subdir' => 'str:255|null', 'album_date' => 'str:20|null', 'location' => 'str:200|null',
                    'description' => 'text|null', 'cover_photo_id' => 'int|default:0', 'cover_url' => 'str:500|null',
                    'visibility' => 'str:10|default:public', 'password_hash' => 'str:255|null', 'sort' => 'int|default:0',
                    'photo_count' => 'int|default:0', 'comment_count' => 'int|default:0',
                ] + $ts,
                'index' => [['category_id'], ['visibility', 'album_date']],
                'unique' => [['slug']],
            ],
            'photos' => [
                'cols' => [
                    'id' => 'pk', 'album_id' => 'int', 'storage_id' => 'int|default:0', 'path' => 'str:500',
                    'path_hash' => 'str:64|null', 'thumb_path' => 'str:500|null', 'title' => 'str:200|null', 'description' => 'text|null',
                    'exif' => 'text|null', 'width' => 'int|default:0', 'height' => 'int|default:0',
                    'size' => 'bigint|default:0', 'sort' => 'int|default:0', 'is_hidden' => 'int|default:0', 'taken_at' => 'datetime|null',
                ] + $ts,
                'index' => [['album_id', 'sort'], ['album_id', 'is_hidden'], ['storage_id', 'path_hash']],
            ],
            'drive_files' => [
                'cols' => [
                    'id' => 'pk', 'category_id' => 'int|default:0', 'storage_id' => 'int|default:0', 'path' => 'str:500',
                    'path_hash' => 'str:64|null', 'name' => 'str:255', 'size' => 'bigint|default:0', 'mime' => 'str:100|null',
                    'file_type' => 'str:20|null', 'collection' => 'str:120|null', 'description' => 'text|null',
                    'visibility' => 'str:10|default:public', 'password_hash' => 'str:255|null',
                    'downloads' => 'int|default:0', 'share_token' => 'str:64|null', 'sort' => 'int|default:0',
                    'is_hidden' => 'int|default:0', 'comment_count' => 'int|default:0',
                ] + $ts,
                'index' => [['category_id', 'sort'], ['visibility'], ['category_id', 'collection'], ['category_id', 'is_hidden'], ['storage_id', 'path_hash']],
            ],
            'comments' => [
                'cols' => [
                    'id' => 'pk', 'target_type' => 'str:10', 'target_id' => 'int|default:0', 'parent_id' => 'int|default:0',
                    'author' => 'str:50', 'email' => 'str:150|null', 'url' => 'str:255|null', 'content' => 'text',
                    'ip' => 'str:45|null', 'ua' => 'str:255|null', 'status' => 'str:10|default:approved',
                    'is_read' => 'bool|default:0', 'is_admin' => 'bool|default:0', 'is_private' => 'bool|default:0',
                ] + $ts,
                'index' => [['target_type', 'target_id', 'status'], ['parent_id'], ['is_read'], ['ip', 'created_at']],
            ],
            'nav_sites' => [
                'cols' => [
                    'id' => 'pk', 'category_id' => 'int|default:0', 'title' => 'str:100', 'url' => 'str:500',
                    'icon' => 'str:100|null', 'favicon' => 'longtext|null', 'description' => 'str:255|null', 'sort' => 'int|default:0',
                    'visibility' => 'str:10|default:public',
                ] + $ts,
                'index' => [['category_id', 'sort']],
            ],
            'todos' => [
                'cols' => [
                    'id'           => 'pk',
                    'quadrant'     => 'int|default:1',
                    'text'         => 'str:500',
                    'note'         => 'text|null',
                    'is_long_term' => 'bool|default:0',
                    'due_date'     => 'str:10|null',
                    'done'         => 'bool|default:0',
                    'done_at'      => 'datetime|null',
                    'deleted_at'   => 'datetime|null',
                    'sort'         => 'int|default:0',
                ] + $ts,
                'index' => [['quadrant', 'sort'], ['deleted_at']],
            ],
            'storages' => [
                'cols' => [
                    'id' => 'pk', 'name' => 'str:100', 'type' => 'str:20', 'config' => 'text|null',
                    'root' => 'str:255|default:/', 'status' => 'str:10|default:online', 'remark' => 'str:255|null',
                ] + $ts,
            ],
            'storage_bindings' => [
                'cols' => ['id' => 'pk', 'business' => 'str:20', 'storage_id' => 'int', 'root' => 'str:255|default:/'],
                'unique' => [['business']],
            ],
            'backups' => [
                'cols' => [
                    'id' => 'pk', 'file' => 'str:255', 'size' => 'bigint|default:0', 'storage_id' => 'int|default:0',
                    'path' => 'str:500', 'type' => 'str:10|default:auto', 'status' => 'str:10|default:ok',
                    'message' => 'str:500|null', 'created_at' => 'datetime|null',
                ],
                'index' => [['created_at']],
            ],
            'login_attempts' => [
                'cols' => ['id' => 'pk', 'ip' => 'str:64', 'created_at' => 'datetime|null'],
                'index' => [['ip', 'created_at']],
            ],
        ];
    }

    /** 生成全部建表语句 */
    public static function sql(DbDialect $d, string $prefix): array
    {
        $out = [];
        foreach (self::tables() as $name => $def) {
            $out = array_merge($out, self::tableSql($d, $prefix, $name, $def));
        }
        return $out;
    }

    public static function tableSql(DbDialect $d, string $prefix, string $name, array $def): array
    {
        $table = $prefix . $name;
        $cols = [];
        foreach ($def['cols'] as $col => $spec) {
            $cols[] = '  ' . $d->quote($col) . ' ' . self::colSql($d, $spec);
        }
        if ($d->name() === 'mysql') {
            foreach ($def['unique'] ?? [] as $i => $idx) {
                $idxName = self::indexName($table, $idx, true, $i);
                $quoted = implode(', ', array_map([$d, 'quote'], $idx));
                $cols[] = '  UNIQUE KEY ' . $d->quote($idxName) . " ({$quoted})";
            }
            foreach ($def['index'] ?? [] as $i => $idx) {
                $idxName = self::indexName($table, $idx, false, $i);
                $quoted = implode(', ', array_map([$d, 'quote'], $idx));
                $cols[] = '  KEY ' . $d->quote($idxName) . " ({$quoted})";
            }
            return ['CREATE TABLE IF NOT EXISTS ' . $d->quote($table) . " (\n" . implode(",\n", $cols) . "\n)" . $d->tableSuffix()];
        }
        $out = ['CREATE TABLE IF NOT EXISTS ' . $d->quote($table) . " (\n" . implode(",\n", $cols) . "\n)" . $d->tableSuffix()];
        foreach ($def['unique'] ?? [] as $i => $idx) {
            $out[] = self::indexSql($d, $table, $idx, true, $i);
        }
        foreach ($def['index'] ?? [] as $i => $idx) {
            $out[] = self::indexSql($d, $table, $idx, false, $i);
        }
        return $out;
    }

    /**
     * 升级：缺的表整张建好，缺的字段与索引逐个补上（只增不删，不会动已有数据）
     * 新增字段必须可为空或带默认值
     */
    public static function migrate(): void
    {
        $d = DB::dialect();
        $prefix = DB::prefix();
        $pdo = DB::pdo();
        foreach (self::tables() as $name => $def) {
            $table = $prefix . $name;
            $have = self::columns($table);
            if (!$have) {
                foreach (self::tableSql($d, $prefix, $name, $def) as $sql) {
                    $pdo->exec($sql);
                }
                continue;
            }
            foreach ($def['cols'] as $col => $spec) {
                if (!in_array($col, $have, true)) {
                    $pdo->exec('ALTER TABLE ' . $d->quote($table) . ' ADD COLUMN ' . $d->quote($col) . ' ' . self::colSql($d, $spec));
                }
            }
            $existingIdx = self::indexes($table);
            foreach ($def['unique'] ?? [] as $i => $cols) {
                $idxName = self::indexName($table, $cols, true, $i);
                if (!in_array($idxName, $existingIdx, true)) {
                    try {
                        $pdo->exec(self::indexSql($d, $table, $cols, true, $i));
                    } catch (Throwable $e) {
                        App::log("索引迁移跳过 ({$table}.{$idxName})：" . $e->getMessage());
                    }
                }
            }
            foreach ($def['index'] ?? [] as $i => $cols) {
                $idxName = self::indexName($table, $cols, false, $i);
                if (!in_array($idxName, $existingIdx, true)) {
                    try {
                        $pdo->exec(self::indexSql($d, $table, $cols, false, $i));
                    } catch (Throwable $e) {
                        App::log("索引迁移跳过 ({$table}.{$idxName})：" . $e->getMessage());
                    }
                }
            }
        }
        // MySQL 将 nav_sites.favicon 从 TEXT(64KB) 拓宽至 MEDIUMTEXT(16MB)，并将 login_attempts.ip 拓宽至 VARCHAR(64)
        if (DB::driver() === 'mysql') {
            $navTbl = $prefix . 'nav_sites';
            $dt = (string) DB::val(
                'SELECT DATA_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$navTbl, 'favicon']
            );
            if (strtolower($dt) === 'text') {
                $pdo->exec('ALTER TABLE ' . $d->quote($navTbl) . ' MODIFY COLUMN ' . $d->quote('favicon') . ' MEDIUMTEXT NULL');
            }
            $attTbl = $prefix . 'login_attempts';
            $ipLen = (int) DB::val(
                'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$attTbl, 'ip']
            );
            if ($ipLen > 0 && $ipLen < 64) {
                $pdo->exec('ALTER TABLE ' . $d->quote($attTbl) . ' MODIFY COLUMN ' . $d->quote('ip') . ' VARCHAR(64) NOT NULL');
            }
        }
        // 将历史明文保存的 Turnstile Secret Key 升级为加密存储
        $tsSec = trim((string) Settings::get('turnstile_secret_key', ''));
        if ($tsSec !== '' && strpos($tsSec, Secret::PREFIX) !== 0) {
            Settings::set('turnstile_secret_key', Secret::encrypt($tsSec));
        }
        // v6：为历史照片与网盘记录回填 path_hash（避免 SQL 方言差异，PHP 分批计算）
        self::backfillPathHashes('photos');
        self::backfillPathHashes('drive_files');
        Settings::set('db_version', (string) self::VERSION);
    }

    /** 分批为缺少 path_hash 的存量记录回填归一化 SHA-256 哈希 */
    private static function backfillPathHashes(string $table): void
    {
        $t = DB::t($table);
        $pdo = DB::pdo();
        $stmt = $pdo->prepare('UPDATE ' . $t . ' SET path_hash = ? WHERE id = ?');
        do {
            $rows = DB::all('SELECT id, path FROM ' . $t . " WHERE path_hash IS NULL OR path_hash = '' ORDER BY id ASC LIMIT 500");
            if (!$rows) {
                break;
            }
            DB::tx(function () use ($rows, $stmt) {
                foreach ($rows as $r) {
                    $stmt->execute([StoragePath::hash((string) $r['path']), (int) $r['id']]);
                }
            });
        } while (count($rows) === 500);
    }

    private static function columns(string $table): array
    {
        if (DB::driver() === 'sqlite') {
            $rows = DB::all('PRAGMA table_info(' . DB::dialect()->quote($table) . ')');
        } else {
            $rows = DB::all('SELECT COLUMN_NAME AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
        }
        return array_map(function ($r) { return (string) $r['name']; }, $rows);
    }

    private static function indexes(string $table): array
    {
        if (DB::driver() === 'sqlite') {
            $rows = DB::all('PRAGMA index_list(' . DB::dialect()->quote($table) . ')');
            return array_map(function ($r) { return (string) $r['name']; }, $rows);
        }
        $rows = DB::all('SHOW INDEX FROM ' . DB::dialect()->quote($table));
        return array_values(array_unique(array_map(function ($r) { return (string) ($r['Key_name'] ?? ''); }, $rows)));
    }

    private static function indexName(string $table, array $cols, bool $unique, int $i): string
    {
        return substr($table . ($unique ? '_uq' : '_ix') . $i . '_' . implode('_', $cols), 0, 60);
    }

    private static function colSql(DbDialect $d, string $spec): string
    {
        $parts = explode('|', $spec);
        $type = array_shift($parts);
        $sql = $d->type($type);
        if ($type === 'pk') {
            return $sql;
        }
        $null = in_array('null', $parts, true);
        $default = null;
        foreach ($parts as $p) {
            if (starts_with($p, 'default:')) {
                $default = substr($p, 8);
            }
        }
        $sql .= $null ? ' NULL' : ' NOT NULL';
        if ($default !== null && !in_array($type, ['text', 'longtext'], true)) {
            $sql .= ' DEFAULT ' . (is_numeric($default) ? $default : "'" . str_replace("'", "''", $default) . "'");
        }
        return $sql;
    }

    private static function indexSql(DbDialect $d, string $table, array $cols, bool $unique, int $i): string
    {
        $name = self::indexName($table, $cols, $unique, $i);
        $quoted = implode(', ', array_map([$d, 'quote'], $cols));
        $kw = $unique ? 'UNIQUE INDEX' : 'INDEX';
        if ($d->name() === 'sqlite') {
            return "CREATE {$kw} IF NOT EXISTS " . $d->quote($name) . ' ON ' . $d->quote($table) . " ({$quoted})";
        }
        return 'ALTER TABLE ' . $d->quote($table) . " ADD {$kw} " . $d->quote($name) . " ({$quoted})";
    }
}
