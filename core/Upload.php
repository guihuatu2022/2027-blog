<?php
/**
 * 上传文件校验：扩展名白名单 + 真实类型检测，拒绝可执行脚本
 */
final class Upload
{
    const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'bmp'];
    /** 网盘允许任意类型，但这些扩展名一律拒绝（即使存到远程也可能被误执行） */
    const DENY_EXT = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'asp', 'aspx', 'jsp', 'sh', 'htaccess', 'shtml'];
    /** 高危网页/矢量脚本扩展名与 MIME：拒绝上传及严禁同源内联渲染 */
    const HIGH_RISK_EXT = ['html', 'htm', 'xhtml', 'mhtml', 'mht', 'svg', 'svgz', 'hta', 'swf'];
    const HIGH_RISK_MIME = ['text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/x-shockwave-flash', 'text/javascript', 'application/javascript'];
    const INLINE_SAFE_TXT_EXT = [
        'txt', 'md', 'markdown', 'lrc', 'log', 'csv', 'tsv', 'json', 'ini', 'yaml', 'yml', 'toml', 'conf', 'xml',
        'sql', 'css', 'scss', 'less', 'js', 'mjs', 'cjs', 'ts', 'tsx', 'jsx', 'py', 'go', 'rs', 'java',
        'c', 'cpp', 'cc', 'h', 'hpp', 'cs', 'rb', 'vue', 'svelte', 'diff', 'patch',
    ];
    const OFFICE_PREVIEW_EXT = ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];

    /**
     * 取出 $_FILES 中的一个或多个文件，统一成列表
     * @return array [['name','tmp','size','error'], ...]
     */
    public static function files(string $field): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [['name' => $f['name'], 'tmp' => $f['tmp_name'], 'size' => (int) $f['size'], 'error' => (int) $f['error']]];
        }
        $out = [];
        foreach ($f['name'] as $i => $n) {
            $out[] = ['name' => $n, 'tmp' => $f['tmp_name'][$i], 'size' => (int) $f['size'][$i], 'error' => (int) $f['error'][$i]];
        }
        return $out;
    }

    /** 校验单个文件，返回 [ext, mime]；失败抛异常 */
    public static function check(array $file, bool $imageOnly = false): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(self::errorText($file['error']));
        }
        if (!is_uploaded_file($file['tmp'])) {
            throw new RuntimeException('非法上传');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $name = strtolower((string) $file['name']);
        foreach (self::DENY_EXT as $d) {
            if ($ext === $d || strpos($name, '.' . $d . '.') !== false) {
                throw new RuntimeException('出于安全考虑，不允许上传 .' . $d . ' 文件');
            }
        }
        $mime = self::mime($file['tmp']);
        if ($imageOnly) {
            if (!in_array($ext, self::IMAGE_EXT, true) || strpos($mime, 'image/') !== 0) {
                throw new RuntimeException('「' . $file['name'] . '」不是图片');
            }
            if ($mime === 'image/svg+xml') {
                throw new RuntimeException('不支持 SVG 图片（可能包含脚本）');
            }
        }
        return [$ext, $mime];
    }

    /** 校验文件名（含双扩展名）与 MIME 是否包含 HTML/SVG/Flash 等高危网页可执行内容 */
    public static function checkWebSafe(string $name, string $mime = ''): void
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $low = strtolower($name);
        foreach (array_merge(self::DENY_EXT, self::HIGH_RISK_EXT) as $d) {
            if ($ext === $d || strpos($low, '.' . $d . '.') !== false) {
                throw new RuntimeException('出于安全考虑，不允许上传 .' . $d . ' 文件');
            }
        }
        $m = strtolower(trim(explode(';', $mime, 2)[0]));
        if ($m !== '' && in_array($m, self::HIGH_RISK_MIME, true)) {
            throw new RuntimeException('不支持 HTML / SVG / 脚本类网页文件（可能包含脚本）');
        }
    }

    public static function isHighRisk(string $name, string $mime = ''): bool
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, array_merge(self::DENY_EXT, self::HIGH_RISK_EXT), true)) {
            return true;
        }
        $m = strtolower(trim(explode(';', $mime, 2)[0]));
        return $m !== '' && in_array($m, self::HIGH_RISK_MIME, true);
    }

    /** 网盘在线预览白名单：严格禁止 HTML/SVG/JS 等可执行富文档走 inline 预览 */
    public static function isSafeInline(string $ext, string $mime, string $kind): bool
    {
        $ext = strtolower($ext);
        $m = strtolower(trim(explode(';', $mime, 2)[0]));
        if (self::isHighRisk('x.' . $ext, $m)) {
            return false;
        }
        $generic = ($m === '' || $m === 'application/octet-stream');
        switch ($kind) {
            case 'image':
                return in_array($ext, self::IMAGE_EXT, true)
                    && ($generic || in_array($m, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-ms-bmp'], true));
            case 'video':
                return in_array($ext, ['mp4', 'webm', 'ogv', 'mov', 'mkv', 'avi', 'm4v'], true)
                    && ($generic || strpos($m, 'video/') === 0 || $m === 'application/ogg' || $m === 'application/x-matroska');
            case 'audio':
                return in_array($ext, ['mp3', 'flac', 'wav', 'm4a', 'ogg', 'aac'], true)
                    && ($generic || strpos($m, 'audio/') === 0 || $m === 'application/ogg' || $m === 'video/mp4');
            case 'pdf':
                return $ext === 'pdf' && ($generic || $m === 'application/pdf');
            case 'txt':
                return in_array($ext, self::INLINE_SAFE_TXT_EXT, true);
        }
        return false;
    }

    /** 网盘详情页展卷台支持的预览模式，不支持返回 null */
    public static function previewMode(string $ext, string $mime = '', string $kind = ''): ?string
    {
        $ext = strtolower($ext);
        if (self::isHighRisk('x.' . $ext, $mime)) {
            return null;
        }
        if ($kind === '') {
            $kind = self::kind($ext, $mime);
        }
        if ($kind === 'image' && self::isSafeInline($ext, $mime, 'image')) {
            return 'image';
        }
        if ($kind === 'video' && self::isSafeInline($ext, $mime, 'video')) {
            return 'video';
        }
        if ($kind === 'audio' && self::isSafeInline($ext, $mime, 'audio')) {
            return 'audio';
        }
        if ($kind === 'pdf' && self::isSafeInline($ext, $mime, 'pdf')) {
            return 'pdf';
        }
        if ($ext === 'md' || $ext === 'markdown') {
            return 'md';
        }
        if ($ext === 'csv' || $ext === 'tsv') {
            return 'csv';
        }
        if (in_array($ext, self::INLINE_SAFE_TXT_EXT, true)) {
            return 'txt';
        }
        if (in_array($ext, self::OFFICE_PREVIEW_EXT, true)) {
            return 'office';
        }
        return null;
    }

    public static function mime(string $file): string
    {
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $m = finfo_file($fi, $file);
            finfo_close($fi);
            if ($m) {
                return $m;
            }
        }
        $info = @getimagesize($file);
        return $info['mime'] ?? 'application/octet-stream';
    }

    public static function errorText(int $code): string
    {
        switch ($code) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return '文件超过服务器允许的大小（当前上限 ' . ini_get('upload_max_filesize') . '，可在 PHP 设置中调大 upload_max_filesize 和 post_max_size）';
            case UPLOAD_ERR_PARTIAL:
                return '文件只上传了一部分，请重试';
            case UPLOAD_ERR_NO_FILE:
                return '没有选择文件';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
                return '服务器临时目录不可写';
        }
        return '上传失败（错误码 ' . $code . '）';
    }

    /** 服务器允许的单次上传上限（字节） */
    public static function maxBytes(): int
    {
        $toBytes = function ($v) {
            $v = trim((string) $v);
            $n = (int) $v;
            switch (strtolower(substr($v, -1))) {
                case 'g': $n *= 1024;
                // no break
                case 'm': $n *= 1024;
                // no break
                case 'k': $n *= 1024;
            }
            return $n;
        };
        $a = $toBytes(ini_get('upload_max_filesize'));
        $b = $toBytes(ini_get('post_max_size'));
        return (int) min($a ?: PHP_INT_MAX, $b ?: PHP_INT_MAX);
    }

    /** 网盘文件类型（用于图标与预览） */
    public static function kind(string $ext, string $mime = ''): string
    {
        $ext = strtolower($ext);
        if (self::isHighRisk('x.' . $ext, $mime)) {
            return 'file';
        }
        if (in_array($ext, self::IMAGE_EXT, true) || strpos($mime, 'image/') === 0) {
            return 'image';
        }
        if (in_array($ext, ['mp4', 'webm', 'ogv', 'mov', 'mkv', 'avi', 'm4v'], true) || strpos($mime, 'video/') === 0) {
            return 'video';
        }
        if (in_array($ext, ['mp3', 'flac', 'wav', 'm4a', 'ogg', 'aac'], true) || strpos($mime, 'audio/') === 0) {
            return 'audio';
        }
        if ($ext === 'pdf') {
            return 'pdf';
        }
        if (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'iso', 'dmg'], true)) {
            return 'zip';
        }
        if (in_array($ext, self::INLINE_SAFE_TXT_EXT, true)) {
            return 'txt';
        }
        if (in_array($ext, ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'epub', 'pages', 'numbers', 'key'], true)) {
            return 'doc';
        }
        if (in_array($ext, ['exe', 'msi', 'apk', 'deb', 'rpm', 'appimage', 'pkg'], true)) {
            return 'app';
        }
        return 'file';
    }

    public static function icon(string $kind): string
    {
        $map = ['image' => 'ph-file-image', 'video' => 'ph-file-video', 'audio' => 'ph-file-audio', 'pdf' => 'ph-file-pdf',
            'zip' => 'ph-file-archive', 'txt' => 'ph-file-text', 'doc' => 'ph-file-doc', 'app' => 'ph-package', 'file' => 'ph-file'];
        return $map[$kind] ?? 'ph-file';
    }
}
