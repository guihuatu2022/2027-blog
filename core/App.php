<?php
/**
 * 应用主类：读取配置、错误处理、启动会话、分发路由
 */
final class App
{
    /** @var array */
    private static $config = [];

    public static function run(): void
    {
        if (!self::installed()) {
            redirect(self::basePath() . 'install.php');
        }
        self::$config = require SY_ROOT . '/config.php';
        self::initErrors();
        if (!defined('SY_A')) {
            define('SY_A', self::basePath() . 'assets/');
        }

        $tz = (string) Settings::get('timezone', 'Asia/Shanghai');
        if (!in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'Asia/Shanghai';
        }
        date_default_timezone_set($tz);

        if ((int) Settings::get('db_version', '1') < Schema::VERSION) {
            Schema::migrate();
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        $router = new Router();
        require SY_ROOT . '/app/routes.php';
        $path = Request::path();
        $isIndexEntry = Url::entry() === 'index';
        $isProbeOrSeo = $isIndexEntry && in_array($path, ['/favicon.svg', '/robots.txt', '/sitemap.xml', '/sy-rewrite-test'], true);
        $isCron = $isIndexEntry && $path === '/cron/backup';
        $hasSessCookie = !empty($_COOKIE['SYSESS']) || !empty($_COOKIE[Auth::REMEMBER_COOKIE]);
        $isAnonMedia = $isIndexEntry && !$hasSessCookie && (bool) preg_match('#^/media/(photo|attachment)/\d+$#', $path);

        if (!$isProbeOrSeo && !$isCron && !$isAnonMedia) {
            Session::start();
            Auth::boot();
        }
        if (!$isProbeOrSeo) {
            self::selfHeal();
        }
        // 后台页面和后台接口只能从 admin.php 进入；前台入口访问后台网址时跳转过去（旧书签也能用）
        $isAdminPath = $path === '/admin' || strpos($path, '/admin/') === 0 || strpos($path, '/api/admin/') === 0;
        if ($isAdminPath && Url::entry() !== 'admin') {
            if (Request::method() === 'GET') {
                $_GET = [];
                foreach (Router::names() as $name => $pattern) {
                    if ($pattern === $path) {
                        redirect(url($name), 301);
                    }
                }
            }
            View::notFound();
            return;
        }
        $router->dispatch(Request::method(), $path);
    }

    /**
     * 生成 Apache 目录禁访与上传区禁脚本规则，供安装器与运行时自愈共用
     */
    public static function ensureProtectedDirs(): void
    {
        $noExec = "<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh|html?|xhtml|mhtml|svgz?|hta|swf)$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Deny from all\n  </IfModule>\n</FilesMatch>\n";
        $uploadsDir = SY_ROOT . '/uploads';
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0755, true);
        }
        $f = $uploadsDir . '/.htaccess';
        if (is_dir($uploadsDir) && trim((string) @file_get_contents($f)) !== trim($noExec)) {
            @file_put_contents($f, $noExec);
        }

        $deny = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n";
        $denyDirs = [
            SY_DATA,
            SY_DATA . '/sessions',
            SY_DATA . '/logs',
            SY_DATA . '/cache',
            SY_DATA . '/vault',
            SY_DATA . '/tmp',
            SY_ROOT . '/uploads/backup',
            SY_ROOT . '/uploads/_private',
        ];
        foreach ($denyDirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (!is_dir($dir)) {
                continue;
            }
            $ht = $dir . '/.htaccess';
            if (trim((string) @file_get_contents($ht)) !== trim($deny)) {
                @file_put_contents($ht, $deny);
            }
            $idx = $dir . '/index.html';
            if (!is_file($idx)) {
                @file_put_contents($idx, '');
            }
        }
    }

    /**
     * 自动修复与安全目录保护：
     * 1. 补全 data/ 敏感子目录、uploads/、uploads/backup/ 与 uploads/_private/ 的防直访和禁脚本规则
     * 2. 一次将历史本机备份、私有/加密/草稿文件迁移至受保护的 data/vault/ 隔离库
     */
    private static function selfHeal(): void
    {
        if (Settings::get('protected_dirs_ver', '') !== SY_VERSION || !is_dir(SY_DATA . '/vault')) {
            self::ensureProtectedDirs();
            Settings::set('protected_dirs_ver', SY_VERSION);
        }

        if (trim((string) Settings::get('installed_at', '')) === '') {
            Time::ensureInstalledAt();
        }
        if (Settings::get('vault_migrated', '0') !== '1') {
            self::migrateVaultFiles();
        }
    }

    /** 将本机旧备份与非公开内容从 webroot uploads/ 迁移到 data/vault/ 隔离区 */
    public static function migrateVaultFiles(): void
    {
        try {
            $oldBkDir = SY_ROOT . '/uploads/backup';
            $newBkDir = SY_DATA . '/vault/uploads/backup';
            if (is_dir($oldBkDir)) {
                if (!is_dir($newBkDir)) {
                    @mkdir($newBkDir, 0750, true);
                }
                foreach (scandir($oldBkDir) ?: [] as $item) {
                    if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === 'index.html') {
                        continue;
                    }
                    $src = $oldBkDir . '/' . $item;
                    $dst = $newBkDir . '/' . $item;
                    if (is_file($src) && !is_file($dst)) {
                        if (@rename($src, $dst) || (@copy($src, $dst) && @unlink($src))) {
                            @chmod($dst, 0640);
                        }
                    }
                }
            }

            foreach (DB::all('SELECT p.storage_id, p.path, p.thumb_path, a.visibility FROM ' . DB::t('photos') . ' p JOIN ' . DB::t('albums') . ' a ON a.id = p.album_id') as $ph) {
                $priv = ($ph['visibility'] ?? 'public') !== 'public';
                Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['path'], $priv);
                if (!empty($ph['thumb_path'])) {
                    Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['thumb_path'], $priv);
                }
            }

            foreach (DB::all('SELECT f.storage_id, f.path, f.visibility, COALESCE(c.visibility, \'public\') AS cat_vis FROM ' . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id') as $df) {
                $priv = ($df['cat_vis'] ?? 'public') === 'private' || ($df['visibility'] ?? 'public') !== 'public';
                Storage::syncPrivacy((int) $df['storage_id'], (string) $df['path'], $priv);
            }

            $nowUtc = now();
            foreach (DB::all('SELECT a.storage_id, a.path, p.status, p.visibility, p.published_at FROM ' . DB::t('attachments') . ' a JOIN ' . DB::t('posts') . " p ON p.id = a.owner_id WHERE a.owner_type = 'post'") as $att) {
                $pub = ($att['status'] ?? '') === 'publish' && ($att['visibility'] ?? '') === 'public' && (string) ($att['published_at'] ?? '') <= $nowUtc;
                Storage::syncPrivacy((int) $att['storage_id'], (string) $att['path'], !$pub);
            }

            Settings::set('vault_migrated', '1');
        } catch (Throwable $e) {
            App::log('隔离目录迁移失败：' . $e->getMessage());
        }
    }

    public static function installed(): bool
    {
        return is_file(SY_ROOT . '/config.php');
    }

    /** 读取配置，支持点号：App::config('db.driver') */
    public static function config(?string $key = null, $default = null)
    {
        if ($key === null) {
            return self::$config;
        }
        $value = self::$config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /** 安装时临时注入配置 */
    public static function setConfig(array $config): void
    {
        self::$config = $config;
    }

    /** 网站所在目录，例如 / 或 /blog/ */
    /**
     * 博客所在目录（根目录返回 "/"，子目录返回 "/blog/"）
     * 部分 Nginx 配置下 SCRIPT_NAME 会变成 /index.php/albums，这里只取 .php 文件之前的部分
     */
    public static function basePath(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        if (preg_match('#^(.*?/)[^/]+\.php#', $script, $m)) {
            $dir = $m[1];
        } else {
            $dir = rtrim(dirname($script), '/') . '/';
        }
        return $base = ($dir === '' ? '/' : $dir);
    }

    public static function log($message): void
    {
        $dir = SY_DATA . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $dir . '/error-' . date('Ym') . '.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    private static function initErrors(): void
    {
        $debug = !empty(self::$config['debug']);
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');

        set_error_handler(function ($severity, $message, $file, $line) {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(function ($e) use ($debug) {
            self::log((string) $e);
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
            $uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            $routePath = '';
            try {
                if (class_exists('Request', false)) {
                    $routePath = Request::path();
                }
            } catch (Throwable $ignored) {
            }
            $wantsJson = stripos($accept, 'application/json') !== false
                || !empty($_GET['api'])
                || strpos($routePath, '/api/') === 0
                || preg_match('#(?:^|/)api(?:/|$)#', $uriPath);

            if ($wantsJson) {
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'ok'  => false,
                    'msg' => $debug ? ('服务器异常：' . $e->getMessage()) : '服务器内部错误，请稍后重试或查看日志',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            if ($debug) {
                echo '<pre style="white-space:pre-wrap;padding:1rem">' . e((string) $e) . '</pre>';
            } else {
                echo '<!DOCTYPE html><meta charset="utf-8"><title>出错了</title>'
                    . '<p style="font-family:serif;padding:4rem 1rem;text-align:center;color:#5d5d5d">'
                    . '网站暂时出了点问题，请稍后再试。<br><small>（错误已记录到 data/logs）</small></p>';
            }
        });
    }
}
