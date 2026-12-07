<?php
/**
 * S3 兼容存储驱动（AWS S3 / Cloudflare R2 / 阿里云 OSS / 腾讯云 COS / 七牛 Kodo / MinIO 等）
 * 自行实现 AWS Signature V4，不依赖 SDK
 *
 * 配置：
 *   endpoint    服务地址，如 https://<账号ID>.r2.cloudflarestorage.com、https://oss-cn-hangzhou.aliyuncs.com
 *   region      区域，R2 填 auto，其他按服务商文档（如 cn-hangzhou、ap-guangzhou、us-east-1）
 *   bucket      存储桶名
 *   access_key / secret_key
 *   path_style  1 = 路径风格 endpoint/bucket/key（R2、MinIO 用）；0 = 虚拟主机风格 bucket.endpoint/key（OSS、COS 用）
 *   public_url  可选：公开访问域名 / CDN 域名（如 https://img.example.com），填了以后公开文件直接用它访问
 *   root        桶内前缀，如 /blog/
 */
final class S3Driver implements StorageInterface
{
    private $endpoint;
    private $host;
    private $scheme;
    private $region;
    private $bucket;
    private $ak;
    private $sk;
    private $pathStyle;
    private $publicUrl;
    private $root;

    public function __construct(array $cfg, string $root)
    {
        $ep = rtrim(trim((string) ($cfg['endpoint'] ?? '')), '/');
        if (!preg_match('#^(https?)://([^/]+)$#i', $ep, $m)) {
            throw new RuntimeException('Endpoint 格式应为 https://域名（不要带路径和桶名）');
        }
        $this->scheme = strtolower($m[1]);
        $this->endpoint = $m[2];
        $this->region = trim((string) ($cfg['region'] ?? '')) ?: 'auto';
        $this->bucket = trim((string) ($cfg['bucket'] ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9.\-]{1,62}$/', $this->bucket)) {
            throw new RuntimeException('存储桶名称不正确');
        }
        $this->ak = trim((string) ($cfg['access_key'] ?? ''));
        $this->sk = trim((string) ($cfg['secret_key'] ?? ''));
        if ($this->ak === '' || $this->sk === '') {
            throw new RuntimeException('请填写 AccessKey 和 SecretKey');
        }
        $this->pathStyle = !isset($cfg['path_style']) || (string) $cfg['path_style'] === '1';
        $this->host = $this->pathStyle ? $this->endpoint : $this->bucket . '.' . $this->endpoint;
        $this->publicUrl = rtrim(trim((string) ($cfg['public_url'] ?? '')), '/');
        $this->root = trim(StoragePath::clean($root === '' ? '/' : $root), '/');
    }

    /** 实例内路径 → 对象 key（不以 / 开头） */
    private function key(string $path): string
    {
        $p = trim(StoragePath::clean($path), '/');
        return ltrim(($this->root !== '' ? $this->root . '/' : '') . $p, '/');
    }

    private static function enc(string $s): string
    {
        return str_replace('%7E', '~', rawurlencode($s));
    }

    private function uriFor(string $key): string
    {
        $k = implode('/', array_map([self::class, 'enc'], explode('/', $key)));
        return ($this->pathStyle ? '/' . $this->bucket : '') . '/' . $k;
    }

    /**
     * 发起签名请求
     * @param array $query 查询参数
     */
    private function send(string $method, string $key, array $query = [], array $headers = [], ?string $body = null, ?string $inFile = null, int $timeout = 60): array
    {
        $uri = $key === '' ? ($this->pathStyle ? '/' . $this->bucket . '/' : '/') : $this->uriFor($key);
        $payloadHash = $inFile !== null ? 'UNSIGNED-PAYLOAD' : hash('sha256', (string) $body);
        $amz = gmdate('Ymd\THis\Z');
        $date = substr($amz, 0, 8);
        $headers = array_change_key_case($headers, CASE_LOWER) + [
            'host'                 => $this->host,
            'x-amz-date'           => $amz,
            'x-amz-content-sha256' => $payloadHash,
        ];
        ksort($headers);
        $canonHeaders = '';
        foreach ($headers as $k => $v) {
            $canonHeaders .= $k . ':' . trim((string) $v) . "\n";
        }
        $signed = implode(';', array_keys($headers));
        $qs = self::canonicalQuery($query);
        $canonical = implode("\n", [$method, $uri, $qs, $canonHeaders, $signed, $payloadHash]);
        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $toSign = "AWS4-HMAC-SHA256\n{$amz}\n{$scope}\n" . hash('sha256', $canonical);
        $sig = hash_hmac('sha256', $toSign, $this->signingKey($date));
        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->ak}/{$scope}, SignedHeaders={$signed}, Signature={$sig}";
        unset($headers['host']);
        $url = $this->scheme . '://' . $this->host . $uri . ($qs !== '' ? '?' . $qs : '');
        return Http::request($method, $url, $headers, $body, $timeout, $inFile);
    }

    private static function canonicalQuery(array $q): string
    {
        ksort($q);
        $parts = [];
        foreach ($q as $k => $v) {
            $parts[] = self::enc((string) $k) . '=' . self::enc((string) $v);
        }
        return implode('&', $parts);
    }

    private function signingKey(string $date): string
    {
        $k = hash_hmac('sha256', $date, 'AWS4' . $this->sk, true);
        $k = hash_hmac('sha256', $this->region, $k, true);
        $k = hash_hmac('sha256', 's3', $k, true);
        return hash_hmac('sha256', 'aws4_request', $k, true);
    }

    private static function error(array $r, string $action): RuntimeException
    {
        $msg = '';
        if (preg_match('#<Code>(.*?)</Code>#s', $r['body'], $m)) {
            $msg = $m[1];
            if (preg_match('#<Message>(.*?)</Message>#s', $r['body'], $m2)) {
                $msg .= '：' . $m2[1];
            }
        }
        $hint = [
            'SignatureDoesNotMatch' => '（SecretKey 不对，或区域 region 填错）',
            'InvalidAccessKeyId'    => '（AccessKey 不对）',
            'NoSuchBucket'          => '（存储桶不存在，检查桶名和 Endpoint）',
            'AccessDenied'          => '（密钥没有这个桶的读写权限）',
            'AuthorizationHeaderMalformed' => '（区域 region 填错）',
        ];
        foreach ($hint as $code => $h) {
            if (strpos($msg, $code) === 0) {
                $msg .= $h;
            }
        }
        return new RuntimeException($action . '失败（HTTP ' . $r['status'] . '）' . ($msg !== '' ? '：' . $msg : ''));
    }

    public function test(): string
    {
        $r = $this->send('GET', '', ['list-type' => '2', 'max-keys' => '1', 'prefix' => $this->root !== '' ? $this->root . '/' : '']);
        if ($r['status'] !== 200) {
            throw self::error($r, '连接');
        }
        // 再写一个小文件确认有写权限
        $probe = ($this->root !== '' ? $this->root . '/' : '') . '.sy-probe';
        $w = $this->send('PUT', $probe, [], ['content-type' => 'text/plain'], 'ok');
        if ($w['status'] !== 200) {
            throw self::error($w, '写入测试');
        }
        $this->send('DELETE', $probe);
        return '连接成功，可读写';
    }

    /** S3 没有真正的目录：按 / 分组，把公共前缀当作文件夹显示 */
    public function list(string $dir): array
    {
        $prefix = $this->key($dir);
        $prefix = $prefix === '' ? '' : rtrim($prefix, '/') . '/';
        $out = [];
        $token = null;
        $guard = 0;
        do {
            $q = ['list-type' => '2', 'delimiter' => '/', 'prefix' => $prefix, 'max-keys' => '1000'];
            if ($token) {
                $q['continuation-token'] = $token;
            }
            $r = $this->send('GET', '', $q);
            if ($r['status'] !== 200) {
                throw self::error($r, '列目录');
            }
            $xml = @simplexml_load_string($r['body']);
            if (!$xml) {
                throw new RuntimeException('列目录失败：返回内容无法解析');
            }
            foreach ($xml->CommonPrefixes as $cp) {
                $name = rtrim(substr((string) $cp->Prefix, strlen($prefix)), '/');
                if ($name !== '') {
                    $out[] = ['name' => $name, 'dir' => true, 'size' => 0, 'modified' => ''];
                }
            }
            foreach ($xml->Contents as $c) {
                $name = substr((string) $c->Key, strlen($prefix));
                if ($name === '' || substr($name, -1) === '/' || $name[0] === '.') {
                    continue;   // 跳过目录占位对象和隐藏文件
                }
                $out[] = ['name' => $name, 'dir' => false, 'size' => (int) $c->Size, 'modified' => gmdate('Y-m-d H:i:s', strtotime((string) $c->LastModified))];
            }
            $token = (string) $xml->IsTruncated === 'true' ? (string) $xml->NextContinuationToken : null;
        } while ($token && ++$guard < 20);
        return Storage::sortList($out);
    }

    /** 递归扫描前缀下所有对象（无 delimiter 一次批量列举） */
    public function listRecursive(string $dir, int $maxItems = 2000): array
    {
        $base = StoragePath::dir($dir);
        $prefix = $this->key($base);
        $prefix = $prefix === '' ? '' : rtrim($prefix, '/') . '/';
        $files = [];
        $token = null;
        $guard = 0;
        do {
            $q = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => '1000'];
            if ($token) {
                $q['continuation-token'] = $token;
            }
            $r = $this->send('GET', '', $q);
            if ($r['status'] !== 200) {
                throw self::error($r, '递归列目录');
            }
            $xml = @simplexml_load_string($r['body']);
            if (!$xml) {
                throw new RuntimeException('列目录失败：返回内容无法解析');
            }
            foreach ($xml->Contents as $c) {
                $rel = substr((string) $c->Key, strlen($prefix));
                if ($rel === '' || substr($rel, -1) === '/') {
                    continue;
                }
                $name = basename($rel);
                if ($name === '' || $name[0] === '.') {
                    continue;
                }
                $fullPath = StoragePath::clean($base . '/' . $rel);
                $files[] = [
                    'name'     => $name,
                    'path'     => $fullPath,
                    'rel'      => ltrim($rel, '/'),
                    'size'     => (int) $c->Size,
                    'modified' => gmdate('Y-m-d H:i:s', strtotime((string) $c->LastModified)),
                ];
                if (count($files) >= $maxItems) {
                    break 2;
                }
            }
            $token = (string) $xml->IsTruncated === 'true' ? (string) $xml->NextContinuationToken : null;
        } while ($token && ++$guard < 20);
        return $files;
    }

    /** 建一个以 / 结尾的空对象作为目录占位，这样空目录在列表里也能看到 */
    public function mkdir(string $dir): void
    {
        $key = rtrim($this->key($dir), '/') . '/';
        if ($key === '/') {
            return;
        }
        $r = $this->send('PUT', $key, [], ['content-type' => 'application/x-directory'], '');
        if ($r['status'] !== 200) {
            throw self::error($r, '创建目录');
        }
    }

    public function put(string $path, string $localFile, string $mime = 'application/octet-stream'): void
    {
        $r = $this->send('PUT', $this->key($path), [], ['content-type' => $mime], null, $localFile, 0);
        if ($r['status'] !== 200) {
            throw self::error($r, '上传');
        }
    }

    public function exists(string $path): bool
    {
        return $this->send('HEAD', $this->key($path))['status'] === 200;
    }

    public function delete(string $path): void
    {
        $r = $this->send('DELETE', $this->key($path));
        if (!in_array($r['status'], [200, 204, 404], true)) {
            throw self::error($r, '删除');
        }
    }

    /** 仅当配置了 public_url 时返回永久公开直链（不生成会过期的预签名 URL） */
    public function publicDirectUrl(string $path): ?string
    {
        if ($this->publicUrl === '') {
            return null;
        }
        $key = $this->key($path);
        return $this->publicUrl . '/' . implode('/', array_map([self::class, 'enc'], explode('/', $key)));
    }

    /**
     * $expire = 0 且配置了公开域名：返回 公开域名/key（适合公开图片，走 CDN）
     * 否则生成预签名链接（最长 7 天）
     */
    public function url(string $path, int $expire = 0): ?string
    {
        if ($expire <= 0) {
            $pub = $this->publicDirectUrl($path);
            if ($pub !== null) {
                return $pub;
            }
        }
        return $this->presign('GET', $this->key($path), $expire > 0 ? $expire : 3600);
    }

    /** 预签名地址：浏览器直接访问对象（私有桶也能读），也用于前端直传 */
    public function presign(string $method, string $key, int $expire, array $extraQuery = []): string
    {
        $expire = max(60, min(604800, $expire));
        $amz = gmdate('Ymd\THis\Z');
        $date = substr($amz, 0, 8);
        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $uri = $this->uriFor($key);
        $q = $extraQuery + [
            'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential'    => $this->ak . '/' . $scope,
            'X-Amz-Date'          => $amz,
            'X-Amz-Expires'       => (string) $expire,
            'X-Amz-SignedHeaders' => 'host',
        ];
        $qs = self::canonicalQuery($q);
        $canonical = implode("\n", [$method, $uri, $qs, 'host:' . $this->host . "\n", 'host', 'UNSIGNED-PAYLOAD']);
        $toSign = "AWS4-HMAC-SHA256\n{$amz}\n{$scope}\n" . hash('sha256', $canonical);
        $sig = hash_hmac('sha256', $toSign, $this->signingKey($date));
        return $this->scheme . '://' . $this->host . $uri . '?' . $qs . '&X-Amz-Signature=' . $sig;
    }

    public function stream(string $path): void
    {
        Http::passthru($this->presign('GET', $this->key($path), 600), [], basename($path));
    }

    // ---------- 分片上传（网盘大文件，由浏览器直传，第 5b 阶段使用）----------

    public function multipartInit(string $path, string $mime): string
    {
        $r = $this->send('POST', $this->key($path), ['uploads' => ''], ['content-type' => $mime], '');
        if ($r['status'] !== 200 || !preg_match('#<UploadId>(.*?)</UploadId>#', $r['body'], $m)) {
            throw self::error($r, '初始化分片上传');
        }
        return $m[1];
    }

    public function multipartPartUrl(string $path, string $uploadId, int $part, int $expire = 3600): string
    {
        return $this->presign('PUT', $this->key($path), $expire, ['partNumber' => (string) $part, 'uploadId' => $uploadId]);
    }

    /** @param array $parts [partNumber => ETag] */
    public function multipartComplete(string $path, string $uploadId, array $parts): void
    {
        ksort($parts);
        $xml = '<CompleteMultipartUpload>';
        foreach ($parts as $n => $etag) {
            $xml .= '<Part><PartNumber>' . (int) $n . '</PartNumber><ETag>' . htmlspecialchars($etag, ENT_XML1) . '</ETag></Part>';
        }
        $xml .= '</CompleteMultipartUpload>';
        $r = $this->send('POST', $this->key($path), ['uploadId' => $uploadId], ['content-type' => 'application/xml'], $xml, null, 120);
        if ($r['status'] !== 200 || strpos($r['body'], '<Error>') !== false) {
            throw self::error($r, '合并分片');
        }
    }

    public function multipartAbort(string $path, string $uploadId): void
    {
        $this->send('DELETE', $this->key($path), ['uploadId' => $uploadId]);
    }
}
