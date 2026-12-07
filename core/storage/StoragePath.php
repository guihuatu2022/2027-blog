<?php
/**
 * 路径工具：统一成 /a/b/c 形式，拒绝 .. 等越界写法
 */
final class StoragePath
{
    public static function clean(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $parts = [];
        foreach (explode('/', $path) as $seg) {
            $seg = trim($seg);
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                throw new RuntimeException('路径不能包含 ..');
            }
            if (preg_match('/[\x00-\x1f<>:"|?*]/', $seg)) {
                throw new RuntimeException('路径包含非法字符：' . $seg);
            }
            $parts[] = $seg;
        }
        return '/' . implode('/', $parts);
    }

    /** 统一路径哈希，兼容 MySQL utf8mb4 767B 索引限制 */
    public static function hash(string $path): string
    {
        try {
            $norm = self::clean($path);
        } catch (Throwable $e) {
            $norm = '/' . ltrim(str_replace('\\', '/', trim($path)), '/');
        }
        return hash('sha256', $norm);
    }

    /** 目录形式：以 / 结尾 */
    public static function dir(string $path): string
    {
        $p = self::clean($path);
        return $p === '/' ? '/' : $p . '/';
    }

    public static function join(string ...$parts): string
    {
        return self::clean(implode('/', $parts));
    }

    /** 安全文件名：保留中文，去掉特殊字符，空了就用随机名 */
    public static function filename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1f<>:"\/\\\\|?*#%&{}$!\'@+`=]+/u', '_', $name);
        $name = trim($name, " .\t");
        if ($name === '' || $name[0] === '.') {
            $name = bin2hex(random_bytes(4)) . $name;
        }
        if (mb_strlen($name) > 120) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 100) . ($ext !== '' ? '.' . $ext : '');
        }
        return $name;
    }

    public static function slugSegment(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9\-_]+/', '-', $s);
        return trim($s, '-');
    }

    /** 站点私有临时目录（优先 data/tmp，适配 open_basedir 受限虚拟主机） */
    public static function tempDir(): string
    {
        if (defined('SY_DATA')) {
            $dir = SY_DATA . '/tmp';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
                @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
            }
            if (is_dir($dir) && is_writable($dir)) {
                if (mt_rand(1, 25) === 1) {
                    $expire = time() - 3600;
                    foreach (glob($dir . '/sy*') ?: [] as $f) {
                        if (is_file($f) && (int) @filemtime($f) < $expire) {
                            @unlink($f);
                        }
                    }
                }
                return $dir;
            }
        }
        return sys_get_temp_dir();
    }

    /** 创建唯一临时文件 */
    public static function tempFile(string $prefix = 'sy'): string
    {
        $tmp = @tempnam(self::tempDir(), $prefix);
        if ($tmp === false) {
            throw new RuntimeException('无法创建临时文件，请检查 data/tmp 或系统临时目录权限');
        }
        return $tmp;
    }
}
