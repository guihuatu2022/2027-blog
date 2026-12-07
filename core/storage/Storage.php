<?php
/**
 * 存储管理
 * - 实例：storages 表，每个实例一种类型（local / openlist / s3），配置中的密钥加密保存
 * - 业务绑定：storage_bindings 表，post 文章 / album 相册 / drive 网盘 / backup 备份 各选一个实例和根目录
 * - 文件记录里保存「实例 id + 实例内完整路径」，所以更换绑定不影响旧文件
 */
final class Storage
{
    const TYPES = ['local' => '本机存储', 'openlist' => 'OpenList', 's3' => 'S3 兼容'];
    const BUSINESS = ['post' => '文章', 'album' => '相册', 'drive' => '网盘', 'backup' => '备份'];
    /** 各类型需要加密保存的字段 */
    const SECRET_FIELDS = ['openlist' => ['token', 'password'], 's3' => ['secret_key']];

    /** @var array 已创建的驱动缓存 */
    private static $drivers = [];

    public static function resetCache(): void
    {
        self::$drivers = [];
    }

    public static function all(): array
    {
        return DB::all('SELECT * FROM ' . DB::t('storages') . ' ORDER BY id ASC');
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM ' . DB::t('storages') . ' WHERE id = ?', [$id]);
    }

    /** 解密后的配置 */
    public static function config(array $row): array
    {
        $cfg = json_decode((string) $row['config'], true) ?: [];
        foreach (self::SECRET_FIELDS[$row['type']] ?? [] as $f) {
            if (isset($cfg[$f])) {
                $cfg[$f] = Secret::decrypt((string) $cfg[$f]);
            }
        }
        return $cfg;
    }

    /** 给后台表单用：密钥字段不回显，只告诉“已设置” */
    public static function publicConfig(array $row): array
    {
        $cfg = json_decode((string) $row['config'], true) ?: [];
        foreach (self::SECRET_FIELDS[$row['type']] ?? [] as $f) {
            $cfg[$f . '_set'] = !empty($cfg[$f]);
            unset($cfg[$f]);
        }
        return $cfg;
    }

    public static function make(string $type, array $cfg, string $root, int $id = 0): StorageInterface
    {
        switch ($type) {
            case 'local':
                return new LocalDriver($cfg, $root);
            case 'openlist':
                return new OpenListDriver($cfg, $root, $id);
            case 's3':
                return new S3Driver($cfg, $root);
        }
        throw new RuntimeException('未知存储类型：' . $type);
    }

    public static function driver(int $id): StorageInterface
    {
        if (!isset(self::$drivers[$id])) {
            $row = self::find($id);
            if (!$row) {
                throw new RuntimeException('存储实例 #' . $id . ' 不存在');
            }
            self::$drivers[$id] = self::make($row['type'], self::config($row), (string) $row['root'], $id);
        }
        return self::$drivers[$id];
    }

    // ---------- 业务绑定 ----------

    public static function bindings(): array
    {
        $out = [];
        foreach (DB::all('SELECT * FROM ' . DB::t('storage_bindings')) as $b) {
            $out[$b['business']] = $b;
        }
        return $out;
    }

    /** 某业务当前使用的 [实例行, 根目录]；实例被禁用或离线时拒绝写入 */
    public static function forBusiness(string $biz, bool $forWrite = true): array
    {
        $b = self::bindings()[$biz] ?? null;
        if (!$b) {
            throw new RuntimeException('「' . (self::BUSINESS[$biz] ?? $biz) . '」还没有配置存储，请到「系统设置 → 存储设置 → 业务配置」中选择');
        }
        $row = self::find((int) $b['storage_id']);
        if (!$row) {
            throw new RuntimeException('「' . self::BUSINESS[$biz] . '」绑定的存储实例已被删除，请重新选择');
        }
        if ($forWrite && $row['status'] !== 'online') {
            throw new RuntimeException('存储「' . $row['name'] . '」当前' . ($row['status'] === 'disabled' ? '已禁用' : '离线') . '，只能读取旧文件，不能上传新文件');
        }
        return [$row, StoragePath::dir((string) $b['root'])];
    }

    /** 实例被哪些业务使用 */
    public static function usedBy(int $id): array
    {
        $out = [];
        foreach (self::bindings() as $biz => $b) {
            if ((int) $b['storage_id'] === $id) {
                $out[] = self::BUSINESS[$biz] ?? $biz;
            }
        }
        return $out;
    }

    /** 实例被多少条文件记录引用（决定能否删除） */
    public static function refCount(int $id): int
    {
        $n = 0;
        foreach (['attachments', 'photos', 'drive_files', 'backups'] as $t) {
            $n += (int) DB::val('SELECT COUNT(*) FROM ' . DB::t($t) . ' WHERE storage_id = ?', [$id]);
        }
        return $n;
    }

    /** 实例统计用量（按数据库中的文件大小统计，不去远程逐个计算） */
    public static function usage(int $id): int
    {
        $n = 0;
        foreach (['attachments', 'photos', 'drive_files', 'backups'] as $t) {
            $n += (int) DB::val('SELECT COALESCE(SUM(size), 0) FROM ' . DB::t($t) . ' WHERE storage_id = ?', [$id]);
        }
        return $n;
    }

    /**
     * 上传到业务存储，返回 [storage_id, path, final_name]
     * $subdir：业务根目录下的子目录；同名文件自动改名（a.jpg → a(1).jpg）
     */
    public static function upload(string $biz, string $subdir, string $localFile, string $name, string $mime): array
    {
        list($row, $root) = self::forBusiness($biz);
        $drv = self::driver((int) $row['id']);
        $dir = StoragePath::dir($root . '/' . $subdir);
        $name = StoragePath::filename($name);
        $final = $name;
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $base = pathinfo($name, PATHINFO_FILENAME);
        for ($i = 1; $drv->exists($dir . $final); $i++) {
            $final = $base . '(' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
            if ($i > 50) {
                $final = $base . '-' . bin2hex(random_bytes(3)) . ($ext !== '' ? '.' . $ext : '');
                break;
            }
        }
        $drv->put($dir . $final, $localFile, $mime);
        return [(int) $row['id'], $dir . $final, $final];
    }

    /**
     * 输出文件给浏览器
     * $public = true：能直链就 302 跳转（省服务器流量）；否则私有文件走签名链接或服务器中转
     */
    /** @var bool 中转输出时用 inline（在页面里直接显示）还是 attachment（下载） */
    public static $inline = false;
    /** @var bool 文本预览时强制按 text/plain 输出，防止 xml/html 触发脚本执行 */
    public static $forceTextPlain = false;

    public static function serve(int $storageId, string $path, bool $public, string $downloadName = '', bool $inline = false): void
    {
        self::$inline = $inline;
        $drv = self::driver($storageId);
        // 私有/加密内容：只有 S3 能签发短时签名地址；Local 与 OpenList 一律走受控中转，避免暴露长期直链
        if ($public || $drv instanceof S3Driver) {
            $url = $drv->url($path, $public ? 0 : 600);
            if ($url !== null) {
                header('Cache-Control: ' . ($public ? 'public, max-age=86400' : 'private, no-store'));
                redirect($url, 302);
            }
        }
        if (!$public) {
            header('Cache-Control: private, no-store');
        }
        $drv->stream($path);
    }

    /** 同源中转输出（不走 302 跳转，避免前端 fetch() 跨域拦截） */
    public static function streamDirect(int $storageId, string $path, bool $public, bool $inline = false): void
    {
        self::$inline = $inline;
        $drv = self::driver($storageId);
        header('Cache-Control: ' . ($public ? 'public, max-age=3600' : 'private, no-store'));
        $drv->stream($path);
    }

    /** 获取仅适用于公开远程存储（如 S3 / R2）的外部直链，本机或未配置直链返回 null */
    public static function publicRemoteUrl(int $storageId, string $path): ?string
    {
        $row = self::find($storageId);
        if (!$row || ($row['type'] ?? '') !== 's3') {
            return null;
        }
        try {
            $url = self::driver($storageId)->url($path, 0);
            if ($url !== null && preg_match('#^https?://#i', $url)) {
                return $url;
            }
        } catch (Throwable $e) {
            App::log('获取远程直链失败 #' . $storageId . '：' . $e->getMessage());
        }
        return null;
    }

    /** 获取可直接公开访问的静态 URL（本机 /uploads/... 或 S3/R2 public_url），绕过 PHP 中转 */
    public static function publicDirectUrl(int $storageId, string $path): ?string
    {
        if ($storageId <= 0 || trim($path) === '') {
            return null;
        }
        try {
            $drv = self::driver($storageId);
            if ($drv instanceof LocalDriver) {
                return $drv->url($path, 0);
            }
            if ($drv instanceof S3Driver) {
                return $drv->publicDirectUrl($path);
            }
        } catch (Throwable $e) {
            App::log('生成公开直链失败 #' . $storageId . '：' . $e->getMessage());
        }
        return null;
    }

    /** 服务端安全读取文本/小文件内容（严格限制最大字节数） */
    public static function readLimited(int $storageId, string $path, int $maxBytes): ?string
    {
        $drv = self::driver($storageId);
        if ($drv instanceof LocalDriver) {
            $abs = $drv->localFile($path);
            if ($abs === null || !is_file($abs) || (int) @filesize($abs) > $maxBytes) {
                return null;
            }
            $data = @file_get_contents($abs);
            return $data === false ? null : $data;
        }
        $url = $drv->url($path, 120);
        if ($url === null) {
            return null;
        }
        return Http::fetchLimited($url, $maxBytes);
    }

    /** 将文件下载/复制到受限临时文件（供 ZipArchive 解析 DOCX/XLSX，调用方负责 unlink） */
    public static function readToTempFile(int $storageId, string $path, int $maxBytes): ?string
    {
        $drv = self::driver($storageId);
        $tmp = StoragePath::tempFile('syview');
        if ($drv instanceof LocalDriver) {
            $abs = $drv->localFile($path);
            if ($abs === null || !is_file($abs) || (int) @filesize($abs) > $maxBytes || !@copy($abs, $tmp)) {
                @unlink($tmp);
                return null;
            }
            return $tmp;
        }
        $url = $drv->url($path, 120);
        if ($url === null || !preg_match('#^https?://#i', $url)) {
            @unlink($tmp);
            return null;
        }
        try {
            Http::downloadToFile($url, $tmp, 20, $maxBytes);
            return $tmp;
        } catch (Throwable $e) {
            @unlink($tmp);
            return null;
        }
    }

    /** 递归列举存储目录下的全部文件 */
    public static function listRecursive(int $storageId, string $dir, int $maxItems = 2000): array
    {
        $drv = self::driver($storageId);
        if (method_exists($drv, 'listRecursive')) {
            return $drv->listRecursive($dir, $maxItems);
        }
        return [];
    }

    /** 用 HTTP Range: bytes=0-(N-1) 拉取文件头部字节（默认 128KB），同时回传总大小 */
    public static function readHead(int $storageId, string $path, int $bytes = 131072): ?array
    {
        $drv = self::driver($storageId);
        if ($drv instanceof LocalDriver) {
            $abs = $drv->localFile($path);
            if ($abs === null || !is_file($abs)) {
                return null;
            }
            $fp = @fopen($abs, 'rb');
            if (!$fp) {
                return null;
            }
            $data = (string) fread($fp, $bytes);
            fclose($fp);
            return ['data' => $data, 'total_size' => (int) @filesize($abs)];
        }
        $url = $drv->url($path, 120);
        if ($url === null) {
            return null;
        }
        return Http::fetchHead($url, $bytes);
    }

    /** 覆盖写入指定路径（用于可选清理 GPS 等场景） */
    public static function overwrite(int $storageId, string $path, string $localFile, string $mime = 'application/octet-stream'): void
    {
        $drv = self::driver($storageId);
        if ($drv instanceof OpenListDriver) {
            $drv->put($path, $localFile, $mime, true);
        } else {
            $drv->put($path, $localFile, $mime);
        }
    }

    /** 仅当没有任何数据库记录引用该 (storage_id, path_hash) 时才删除物理文件 */
    public static function deleteIfUnused(int $storageId, string $path): bool
    {
        if ($storageId <= 0 || trim($path) === '') {
            return false;
        }
        $hash = StoragePath::hash($path);
        $refs = 0;
        $refs += (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('drive_files') . ' WHERE storage_id = ? AND path_hash = ?', [$storageId, $hash]);
        $refs += (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('photos') . ' WHERE storage_id = ? AND path_hash = ?', [$storageId, $hash]);
        $refs += (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('attachments') . ' WHERE storage_id = ? AND path = ?', [$storageId, $path]);
        if ($refs > 0) {
            return false;
        }
        try {
            self::driver($storageId)->delete($path);
            return true;
        } catch (Throwable $e) {
            App::log('删除存储文件失败 #' . $storageId . ' (' . $path . ')：' . $e->getMessage());
            return false;
        }
    }

    /** 仅对本机存储生效：将文件按私密/公开状态在 uploads 与 data/vault 间同步移动 */
    public static function syncPrivacy(int $storageId, string $path, bool $private): void
    {
        if ($storageId <= 0 || $path === '') {
            return;
        }
        try {
            $drv = self::driver($storageId);
            if ($drv instanceof LocalDriver) {
                $drv->setPrivate($path, $private);
            }
        } catch (Throwable $e) {
            App::log('同步文件隔离状态失败 #' . $storageId . ' (' . $path . ')：' . $e->getMessage());
        }
    }

    // ---------- 工具 ----------

    public static function sortList(array $list): array
    {
        usort($list, function ($a, $b) {
            if ($a['dir'] !== $b['dir']) {
                return $a['dir'] ? -1 : 1;
            }
            return strnatcasecmp($a['name'], $b['name']);
        });
        return $list;
    }

    public static function human(int $bytes): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $v = (float) $bytes;
        while ($v >= 1024 && $i < 4) {
            $v /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) (int) $v : number_format($v, $v < 10 ? 1 : 0)) . ' ' . $u[$i];
    }

    /** 文件类型：优先 fileinfo（仅本地存在文件时探测），没有就按扩展名判断 */
    public static function mimeOf(string $abs): string
    {
        if (is_file($abs) && function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $m = finfo_file($fi, $abs);
            finfo_close($fi);
            if ($m && $m !== 'application/octet-stream') {
                return $m;
            }
        }
        $map = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'avif' => 'image/avif', 'bmp' => 'image/bmp', 'heic' => 'image/heic',
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'mov' => 'video/quicktime', 'mkv' => 'video/x-matroska', 'avi' => 'video/x-msvideo', 'm4v' => 'video/mp4',
            'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'flac' => 'audio/flac', 'aac' => 'audio/aac',
            'pdf' => 'application/pdf', 'txt' => 'text/plain; charset=utf-8', 'md' => 'text/markdown; charset=utf-8', 'markdown' => 'text/markdown; charset=utf-8',
            'lrc' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8', 'json' => 'application/json; charset=utf-8',
            'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'gz' => 'application/gzip', 'zip' => 'application/zip',
        ];
        return $map[strtolower(pathinfo($abs, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }

    public static function disposition(string $name): string
    {
        $fallback = preg_replace('/[^\x20-\x7e]|["\\\\]/', '_', $name);
        return 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** 本机文件输出，支持断点续传（Range） */
    public static function sendFile(string $abs, string $name, bool $inline = false): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $size = filesize($abs);
        $mime = self::mimeOf($abs);
        $useInline = $inline || self::$inline;
        if (self::$forceTextPlain) {
            $mime = 'text/plain; charset=utf-8';
        } elseif (Upload::isHighRisk($name !== '' ? $name : basename($abs), $mime)) {
            $useInline = false;
            $mime = 'application/octet-stream';
        }
        $start = 0;
        $end = $size - 1;
        if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
            $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $end = $m[1] !== '' && $m[2] !== '' ? min((int) $m[2], $size - 1) : $end;
            if ($start > $end) {
                http_response_code(416);
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . ($end - $start + 1));
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($useInline ? 'inline' : self::disposition($name)));
        if (!$useInline) {
            header("Content-Security-Policy: default-src 'none'; sandbox");
        }
        $fp = fopen($abs, 'rb');
        fseek($fp, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fp)) {
            $chunk = fread($fp, (int) min(1048576, $left));
            echo $chunk;
            flush();
            $left -= strlen($chunk);
        }
        fclose($fp);
        exit;
    }
}
