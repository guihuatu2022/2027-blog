<?php
/**
 * 本机存储：文件放在网站目录下（默认 uploads/），由 Web 服务器直接访问
 * 配置：root（相对网站根目录，如 /uploads/）
 */
final class LocalDriver implements StorageInterface
{
    /** @var string 公开可直链路径，不带结尾 / */
    private $base;
    /** @var string 私有/备份隔离路径（位于 data/vault，禁止 Web 直接访问） */
    private $vault;
    /** @var string 对应的网址前缀 */
    private $webBase;

    public function __construct(array $cfg, string $root)
    {
        $rel = StoragePath::clean($root === '' ? '/uploads/' : $root);
        if ($rel === '/' || preg_match('#^/(core|app|data|assets|tools)(/|$)#', $rel)) {
            throw new RuntimeException('本机存储的根目录不能是网站根目录或程序目录，建议使用 /uploads/');
        }
        $this->base = SY_ROOT . $rel;
        $dataDir = defined('SY_DATA') ? SY_DATA : (SY_ROOT . '/data');
        $this->vault = $dataDir . '/vault' . $rel;
        $this->webBase = rtrim(App::basePath(), '/') . $rel;
    }

    private function pubAbs(string $path): string
    {
        return $this->base . StoragePath::clean($path);
    }

    private function vaultAbs(string $path): string
    {
        return $this->vault . StoragePath::clean($path);
    }

    private function isVaultOnlyPath(string $path): bool
    {
        $clean = StoragePath::clean($path);
        if (preg_match('#^/(backup|_private)(/|$)#i', $clean)) {
            return true;
        }
        return Upload::isHighRisk(basename($clean), '');
    }

    /** 返回本机可读真实文件绝对路径（优先隔离库） */
    public function localFile(string $path): ?string
    {
        $v = $this->vaultAbs($path);
        if (is_file($v)) {
            return $v;
        }
        $p = $this->pubAbs($path);
        return is_file($p) ? $p : null;
    }

    /** 在公开目录（uploads）与私有隔离库（data/vault）间迁移文件 */
    public function setPrivate(string $path, bool $private): void
    {
        $pub = $this->pubAbs($path);
        $vault = $this->vaultAbs($path);
        if ($private || $this->isVaultOnlyPath($path)) {
            if (is_file($pub)) {
                $dir = dirname($vault);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
                if (@rename($pub, $vault) || (@copy($pub, $vault) && @unlink($pub))) {
                    @chmod($vault, 0640);
                }
            }
            return;
        }
        if (is_file($vault)) {
            $dir = dirname($pub);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (@rename($vault, $pub) || (@copy($vault, $pub) && @unlink($vault))) {
                @chmod($pub, 0644);
            }
        }
    }

    public function test(): string
    {
        if (!is_dir($this->base) && !@mkdir($this->base, 0755, true)) {
            throw new RuntimeException('目录不存在且无法创建：' . $this->base);
        }
        if (!is_writable($this->base)) {
            throw new RuntimeException('目录不可写：' . $this->base . '（请把权限设为 755，宝塔用户请设为 www 所有）');
        }
        $probe = $this->base . '/.sy-probe-' . bin2hex(random_bytes(3));
        if (@file_put_contents($probe, 'ok') === false) {
            throw new RuntimeException('写入测试失败');
        }
        @unlink($probe);
        $free = @disk_free_space($this->base);
        return '可读写' . ($free ? '，剩余空间 ' . Storage::human((int) $free) : '');
    }

    public function list(string $dir): array
    {
        clearstatcache();
        $map = [];
        foreach ([$this->pubAbs($dir), $this->vaultAbs($dir)] as $abs) {
            if (!is_dir($abs)) {
                continue;
            }
            foreach (scandir($abs) ?: [] as $name) {
                if ($name === '.' || $name === '..' || $name[0] === '.') {
                    continue;
                }
                $full = $abs . '/' . $name;
                $isDir = is_dir($full);
                if (!isset($map[$name])) {
                    $map[$name] = [
                        'name'     => $name,
                        'dir'      => $isDir,
                        'size'     => $isDir ? 0 : (int) @filesize($full),
                        'modified' => gmdate('Y-m-d H:i:s', (int) @filemtime($full)),
                    ];
                }
            }
        }
        return Storage::sortList(array_values($map));
    }

    /** 递归扫描目录下的所有文件 */
    public function listRecursive(string $dir, int $maxItems = 2000): array
    {
        $base = StoragePath::dir($dir);
        $queue = [$base];
        $files = [];
        $visitedDirs = 0;
        while ($queue && count($files) < $maxItems && $visitedDirs < 300) {
            $cur = array_shift($queue);
            $visitedDirs++;
            foreach ($this->list($cur) as $it) {
                $name = (string) $it['name'];
                if ($name === '' || $name[0] === '.') {
                    continue;
                }
                if (!empty($it['dir'])) {
                    $queue[] = StoragePath::dir($cur . '/' . $name);
                    continue;
                }
                $fullPath = StoragePath::clean($cur . '/' . $name);
                $rel = ltrim(substr($fullPath, strlen(rtrim($base, '/'))), '/');
                $files[] = [
                    'name'     => $name,
                    'path'     => $fullPath,
                    'rel'      => $rel,
                    'size'     => (int) ($it['size'] ?? 0),
                    'modified' => (string) ($it['modified'] ?? ''),
                ];
                if (count($files) >= $maxItems) {
                    break;
                }
            }
        }
        return $files;
    }

    public function mkdir(string $dir): void
    {
        $vaultOnly = $this->isVaultOnlyPath($dir);
        $abs = $vaultOnly ? $this->vaultAbs($dir) : $this->pubAbs($dir);
        $mode = $vaultOnly ? 0750 : 0755;
        if (!is_dir($abs) && !@mkdir($abs, $mode, true)) {
            throw new RuntimeException('创建目录失败：' . $dir);
        }
    }

    public function put(string $path, string $localFile, string $mime = 'application/octet-stream'): void
    {
        $vaultOnly = $this->isVaultOnlyPath($path);
        $abs = $vaultOnly ? $this->vaultAbs($path) : $this->pubAbs($path);
        $dir = dirname($abs);
        if (!is_dir($dir) && !@mkdir($dir, $vaultOnly ? 0750 : 0755, true)) {
            throw new RuntimeException('创建目录失败：' . dirname(StoragePath::clean($path)));
        }
        $ok = is_uploaded_file($localFile) ? @move_uploaded_file($localFile, $abs) : @copy($localFile, $abs);
        if (!$ok) {
            throw new RuntimeException('写入文件失败：' . $path);
        }
        @chmod($abs, $vaultOnly ? 0640 : 0644);
    }

    public function exists(string $path): bool
    {
        return is_file($this->vaultAbs($path)) || is_file($this->pubAbs($path));
    }

    public function delete(string $path): void
    {
        foreach ([$this->vaultAbs($path), $this->pubAbs($path)] as $abs) {
            if (is_file($abs) && !@unlink($abs)) {
                throw new RuntimeException('删除失败：' . $path);
            }
        }
    }

    public function url(string $path, int $expire = 0): ?string
    {
        // 本机文件仅在非私有/非隔离目录且明确存在公开副本时允许直链；私有/备份一律走 stream() 中转
        if ($expire > 0 || $this->isVaultOnlyPath($path) || is_file($this->vaultAbs($path)) || !is_file($this->pubAbs($path))) {
            return null;
        }
        $segs = array_map('rawurlencode', array_filter(explode('/', StoragePath::clean($path)), 'strlen'));
        return $this->webBase . '/' . implode('/', $segs);
    }

    public function stream(string $path): void
    {
        $abs = $this->localFile($path);
        if ($abs === null) {
            throw new RuntimeException('文件不存在');
        }
        Storage::sendFile($abs, basename($abs));
    }
}
