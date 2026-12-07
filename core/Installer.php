<?php
/**
 * 安装向导（参考 Typecho）
 * 1 环境检查 → 2 数据库 → 3 站点与管理员 → 4 完成
 */
final class Installer
{
    public static function run(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: DENY');
        header('Cache-Control: no-store');

        if (App::installed() || is_file(SY_DATA . '/install.lock')) {
            self::view('locked');
            return;
        }

        // 安装期间用临时会话保存填写内容
        ini_set('session.use_strict_mode', '1');
        session_name('SYINSTALL');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => Request::isHttps()]);
        session_start();

        $step = max(1, min(4, (int) ($_GET['step'] ?? 1)));
        $error = '';

        if (Request::method() === 'POST') {
            if (!Csrf::check()) {
                $error = '页面已过期，请刷新后重试';
            } else {
                try {
                    if ($step === 2) {
                        $db = self::collectDb();
                        $_SESSION['install_db_draft'] = array_diff_key($db, ['pass' => 1]);
                        self::testDb($db);
                        $_SESSION['install_db'] = $db;
                        redirect('install.php?step=3');
                    }
                    if ($step === 3) {
                        $site = self::collectSite();
                        $_SESSION['install_site'] = array_diff_key($site, ['password' => 1]);
                        self::install($_SESSION['install_db'] ?? [], $site);
                        unset($_SESSION['install_db'], $_SESSION['install_db_draft'], $_SESSION['install_site'], $_SESSION['install_overwrite']);
                        $_SESSION['install_done'] = true;
                        redirect('install.php?step=4');
                    }
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        if ($step === 3 && empty($_SESSION['install_db'])) {
            redirect('install.php?step=2');
        }

        self::view('step' . $step, [
            'step'   => $step,
            'error'  => $error,
            'checks' => self::checks(),
            'db'     => $_SESSION['install_db'] ?? ($_SESSION['install_db_draft'] ?? []),
            'site'   => $_SESSION['install_site'] ?? [],
        ]);
    }

    /** 环境检查：[名称, 要求, 当前, 是否通过, 是否必需] */
    public static function checks(): array
    {
        $writable = function (string $dir): bool {
            $path = SY_ROOT . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
            return is_dir($path) && is_writable($path);
        };
        $hasDb = MysqlDialect::available() || SqliteDialect::available();
        return [
            ['PHP 版本', '≥ 7.4', PHP_VERSION, PHP_VERSION_ID >= 70400, true],
            ['PDO', '必需', extension_loaded('pdo') ? '已安装' : '未安装', extension_loaded('pdo'), true],
            ['数据库驱动', 'pdo_mysql 或 pdo_sqlite', implode(' / ', array_filter([
                MysqlDialect::available() ? 'MySQL' : '', SqliteDialect::available() ? 'SQLite' : '',
            ])) ?: '无', $hasDb, true],
            ['mbstring', '必需', extension_loaded('mbstring') ? '已安装' : '未安装', extension_loaded('mbstring'), true],
            ['json', '必需', function_exists('json_encode') ? '已安装' : '未安装', function_exists('json_encode'), true],
            ['openssl', '必需（加密存储密钥）', extension_loaded('openssl') ? '已安装' : '未安装', extension_loaded('openssl'), true],
            ['curl', '推荐（OpenList / S3 存储）', extension_loaded('curl') ? '已安装' : '未安装', extension_loaded('curl'), false],
            ['GD / Imagick', '推荐（生成缩略图）', (extension_loaded('gd') || extension_loaded('imagick')) ? '已安装' : '未安装',
                extension_loaded('gd') || extension_loaded('imagick'), false],
            ['exif', '推荐（读取照片参数）', extension_loaded('exif') ? '已安装' : '未安装', extension_loaded('exif'), false],
            ['zlib', '推荐（压缩备份）', extension_loaded('zlib') ? '已安装' : '未安装', extension_loaded('zlib'), false],
            ['网站根目录可写', '生成 config.php', is_writable(SY_ROOT) ? '可写' : '不可写', is_writable(SY_ROOT), true],
            ['data/ 目录可写', '数据库、日志、会话', $writable('data') ? '可写' : '不可写', $writable('data'), true],
            ['uploads/ 目录可写', '本机存储', $writable('uploads') ? '可写' : '不可写', $writable('uploads'), true],
        ];
    }

    public static function checksPassed(): bool
    {
        foreach (self::checks() as $c) {
            if ($c[4] && !$c[3]) {
                return false;
            }
        }
        return true;
    }

    private static function collectDb(): array
    {
        $driver = Request::str('driver', 'sqlite');
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('请选择数据库类型');
        }
        $prefix = Request::str('prefix', 'sy_');
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,15}$/', $prefix)) {
            throw new RuntimeException('表前缀只能使用字母、数字、下划线，并以字母开头');
        }
        if ($driver === 'sqlite') {
            $file = Request::str('file', 'data/blog.db');
            if ($file === '' || strpos($file, '..') !== false || !preg_match('/\.(db|sqlite|sqlite3)$/i', $file)) {
                throw new RuntimeException('SQLite 文件名需以 .db / .sqlite 结尾，且不能包含 ..');
            }
            return ['driver' => 'sqlite', 'file' => $file, 'prefix' => $prefix];
        }
        $name = Request::str('name');
        if (!preg_match('/^[\w\-]{1,64}$/', $name)) {
            throw new RuntimeException('请填写正确的数据库名');
        }
        return [
            'driver' => 'mysql',
            'host'   => Request::str('host', '127.0.0.1') ?: '127.0.0.1',
            'port'   => (int) (Request::str('port', '3306') ?: 3306),
            'name'   => $name,
            'user'   => Request::str('user'),
            'pass'   => (string) ($_POST['pass'] ?? ''),
            'prefix' => $prefix,
        ];
    }

    private static function testDb(array $db): void
    {
        $d = DB::makeDialect($db['driver']);
        if (!$d::available()) {
            throw new RuntimeException('当前 PHP 没有安装 pdo_' . $db['driver'] . ' 扩展');
        }
        try {
            if ($db['driver'] === 'mysql') {
                // 优先直连目标数据库（适配无全局建库权限的虚拟主机 / 宝塔 / 云 RDS 账号）
                try {
                    $pdo = $d->connect($db);
                } catch (PDOException $connectErr) {
                    if (strpos($connectErr->getMessage(), '1049') === false) {
                        throw $connectErr;
                    }
                    // 仅当目标库确实不存在 (1049) 时，才尝试不带库名连接并自动建库
                    $pdo = $d->connect(array_merge($db, ['name' => '']));
                    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['name']) . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                $isMaria = stripos($ver, 'mariadb') !== false;
                $num = preg_replace('/[^0-9.].*$/', '', $ver);
                if (($isMaria && version_compare($num, '10.3', '<')) || (!$isMaria && version_compare($num, '5.7', '<'))) {
                    throw new RuntimeException('数据库版本过低（' . $ver . '），需要 MySQL 5.7+ 或 MariaDB 10.3+');
                }
            }
            DB::connect($db);
            if ($db['driver'] === 'sqlite') {
                $ver = (string) DB::val('SELECT sqlite_version()');
                if (version_compare($ver, '3.24', '<')) {
                    throw new RuntimeException('SQLite 版本过低（' . $ver . '），需要 3.24+');
                }
            }
            $exists = (int) DB::val(
                $db['driver'] === 'sqlite'
                    ? "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?"
                    : 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$db['prefix'] . 'users']
            );
            if ($exists > 0 && empty($_POST['overwrite'])) {
                throw new RuntimeException('该数据库中已存在岁月博客的数据表（前缀 ' . $db['prefix'] . '）。如需保留，请更换表前缀；如需覆盖，请勾选「清空已有数据表」。');
            }
            $_SESSION['install_overwrite'] = $exists > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('数据库连接失败：' . self::friendlyPdoError($e));
        }
    }

    private static function friendlyPdoError(PDOException $e): string
    {
        $msg = $e->getMessage();
        if (strpos($msg, '1045') !== false) {
            return '用户名或密码错误';
        }
        if (strpos($msg, '2002') !== false || stripos($msg, 'refused') !== false) {
            return '无法连接数据库服务器，请检查主机和端口';
        }
        if (strpos($msg, '1044') !== false || strpos($msg, '1049') !== false) {
            return '数据库不存在，且该用户没有建库权限，请先在主机面板中创建数据库';
        }
        if (stripos($msg, 'unable to open') !== false) {
            return 'SQLite 文件无法创建，请检查 data/ 目录是否可写';
        }
        return $msg;
    }

    private static function collectSite(): array
    {
        $title = Request::str('blog_title');
        $user = Request::str('username');
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password2'] ?? '');
        $tz = Request::str('timezone', 'Asia/Shanghai');
        if ($title === '' || mb_strlen($title) > 50) {
            throw new RuntimeException('请填写博客标题（50 字以内）');
        }
        if (!preg_match('/^[\w\-\.@]{3,30}$/u', $user)) {
            throw new RuntimeException('用户名为 3–30 位字母、数字、下划线');
        }
        if (mb_strlen($pass, 'UTF-8') < 8) {
            throw new RuntimeException('密码至少 8 位');
        }
        if ($pass !== $pass2) {
            throw new RuntimeException('两次输入的密码不一致');
        }
        if (!in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'Asia/Shanghai';
        }
        return [
            'blog_title' => $title,
            'username'   => $user,
            'password'   => $pass,
            'timezone'   => $tz,
        ];
    }

    private static function install(array $db, array $site): void
    {
        if (empty($db)) {
            throw new RuntimeException('请先完成数据库配置');
        }
        $pdo = DB::connect($db);
        $d = DB::dialect();
        $prefix = $db['prefix'];

        if (!empty($_SESSION['install_overwrite'])) {
            foreach (array_keys(Schema::tables()) as $t) {
                $pdo->exec('DROP TABLE IF EXISTS ' . $d->quote($prefix . $t));
            }
        }
        foreach (Schema::sql($d, $prefix) as $sql) {
            $pdo->exec($sql);
        }

        DB::tx(function () use ($site) {
            $installedAt = now();
            DB::insert('users', [
                'username'      => $site['username'],
                'password_hash' => password_hash($site['password'], PASSWORD_DEFAULT),
                'created_at'    => $installedAt,
                'updated_at'    => $installedAt,
            ]);
            $settings = Settings::defaults();
            $settings['blog_title'] = $site['blog_title'];
            $settings['seo_title'] = $site['blog_title'];
            $settings['timezone'] = $site['timezone'];
            $settings['installed_at'] = $installedAt;
            $settings['db_version'] = (string) Schema::VERSION;
            $settings['backup_cron_key'] = bin2hex(random_bytes(16));
            $settings['vault_migrated'] = '1';
            foreach ($settings as $k => $v) {
                DB::insert('settings', ['name' => $k, 'value' => (string) $v]);
            }
            // 默认存储：本机 uploads/，文章、相册、网盘、备份都先指向它
            $sid = DB::insert('storages', [
                'name' => '本机存储', 'type' => 'local', 'config' => '{}', 'root' => '/uploads/',
                'status' => 'online', 'remark' => '安装时自动创建', 'created_at' => $installedAt, 'updated_at' => $installedAt,
            ]);
            foreach (['post' => '/posts/', 'album' => '/albums/', 'drive' => '/drive/', 'backup' => '/backup/'] as $biz => $root) {
                DB::insert('storage_bindings', ['business' => $biz, 'storage_id' => $sid, 'root' => $root]);
            }
        });

        $config = [
            'db'       => $db,
            'app_key'  => bin2hex(random_bytes(32)),
            'debug'    => false,
        ];
        self::writeConfig($config);
        self::protectDirs();
        if (@file_put_contents(SY_DATA . '/install.lock', date('c') . "\n") === false) {
            throw new RuntimeException('无法写入 data/install.lock，请检查 data/ 目录权限');
        }
    }

    private static function writeConfig(array $config): void
    {
        $php = "<?php\n/**\n * 岁月博客配置文件（安装时生成）\n * 请勿泄露：包含数据库密码与加密密钥\n */\nreturn " . var_export($config, true) . ";\n";
        if (@file_put_contents(SY_ROOT . '/config.php', $php, LOCK_EX) === false) {
            throw new RuntimeException('无法写入 config.php，请检查网站根目录权限');
        }
        @chmod(SY_ROOT . '/config.php', 0640);
    }

    /** Apache 下禁止直接访问 data/、vault/、tmp/ 与 uploads/backup/，并禁止 uploads/ 执行脚本及同源 HTML/SVG */
    private static function protectDirs(): void
    {
        App::ensureProtectedDirs();
    }

    private static function view(string $name, array $data = []): void
    {
        $data['name'] = $name;
        extract($data, EXTR_SKIP);
        include SY_ROOT . '/app/views/install/layout.php';
    }
}
