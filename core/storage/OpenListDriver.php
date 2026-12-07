<?php
/**
 * OpenList（AList v3 兼容）驱动
 * 配置：url 站点地址（如 https://pan.example.com，不要带 /api）
 *       token（推荐，在 OpenList「设置 → 其他」里复制）或 username + password（自动登录换取 token）
 *       root 实例根目录（OpenList 里的挂载路径，如 /本地存储/blog）
 */
final class OpenListDriver implements StorageInterface
{
    private $url;
    private $token;
    private $username;
    private $password;
    private $root;
    private $id;

    public function __construct(array $cfg, string $root, int $id = 0)
    {
        $this->url = rtrim(preg_replace('#/api/?$#', '', trim((string) ($cfg['url'] ?? ''))), '/');
        if (!preg_match('#^https?://#i', $this->url)) {
            throw new RuntimeException('OpenList 地址需以 http:// 或 https:// 开头');
        }
        $this->token = (string) ($cfg['token'] ?? '');
        $this->username = (string) ($cfg['username'] ?? '');
        $this->password = (string) ($cfg['password'] ?? '');
        $this->root = StoragePath::clean($root === '' ? '/' : $root);
        $this->id = $id;
    }

    private function full(string $path): string
    {
        return StoragePath::join($this->root, $path);
    }

    /** 取 token：优先用配置的 token；否则用账号密码登录，并缓存 24 小时 */
    private function token(bool $refresh = false): string
    {
        if ($this->token !== '') {
            return $this->token;
        }
        if ($this->username === '') {
            throw new RuntimeException('请填写 OpenList 的 Token，或填写用户名和密码');
        }
        $cacheFile = SY_DATA . '/cache/openlist-' . $this->id . '-' . substr(md5($this->url . $this->username), 0, 8) . '.php';
        if (!$refresh && is_file($cacheFile)) {
            $c = @include $cacheFile;
            if (is_array($c) && ($c['exp'] ?? 0) > time()) {
                return (string) $c['token'];
            }
        }
        $res = $this->raw('POST', '/api/auth/login', ['username' => $this->username, 'password' => $this->password], false);
        $token = (string) ($res['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('OpenList 登录失败：未返回 token');
        }
        @mkdir(dirname($cacheFile), 0700, true);
        @file_put_contents($cacheFile, '<?php return ' . var_export(['token' => $token, 'exp' => time() + 86400], true) . ';');
        return $token;
    }

    /** 调用 API，返回 data 部分 */
    private function raw(string $method, string $api, ?array $json, bool $auth = true, array $extraHeaders = [], ?string $inFile = null, int $timeout = 30)
    {
        $headers = $extraHeaders + ['Accept' => 'application/json'];
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($auth) {
            $headers['Authorization'] = $this->token();
        }
        $r = Http::request($method, $this->url . $api, $headers, $json !== null ? json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $timeout, $inFile);
        $data = json_decode($r['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('OpenList 返回异常（HTTP ' . $r['status'] . '），请检查地址是否正确');
        }
        $code = (int) ($data['code'] ?? 0);
        if ($code === 401 && $auth && $this->token === '' && empty($extraHeaders['X-Retry'])) {
            // 缓存的 token 过期：重新登录再试一次
            $this->token(true);
            return $this->raw($method, $api, $json, true, $extraHeaders + ['X-Retry' => '1'], $inFile, $timeout);
        }
        if ($code !== 200) {
            throw new RuntimeException('OpenList：' . ($data['message'] ?? ('错误码 ' . $code)));
        }
        return $data['data'] ?? null;
    }

    public function test(): string
    {
        $d = $this->raw('POST', '/api/fs/list', ['path' => $this->root, 'page' => 1, 'per_page' => 1, 'refresh' => false]);
        return '连接成功，根目录下共 ' . (int) ($d['total'] ?? 0) . ' 项' . (empty($d['write']) ? '（注意：该账号对此目录没有写入权限）' : '');
    }

    public function list(string $dir): array
    {
        $out = [];
        $seen = [];
        $page = 1;
        $perPage = 200;
        $guard = 0;
        do {
            try {
                $d = $this->raw('POST', '/api/fs/list', ['path' => $this->full($dir), 'page' => $page, 'per_page' => $perPage, 'refresh' => false]);
            } catch (RuntimeException $e) {
                $msg = $e->getMessage();
                if ($page === 1 && preg_match('/not found|does not exist|no such file|不存在/i', $msg)) {
                    return [];
                }
                throw $e;
            }
            $content = $d['content'] ?? [];
            if (!is_array($content) || !$content) {
                break;
            }
            foreach ($content as $it) {
                $name = (string) ($it['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $isDir = !empty($it['is_dir']);
                $key = ($isDir ? 'D:' : 'F:') . $name;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = [
                    'name'     => $name,
                    'dir'      => $isDir,
                    'size'     => (int) ($it['size'] ?? 0),
                    'modified' => isset($it['modified']) ? gmdate('Y-m-d H:i:s', strtotime((string) $it['modified'])) : '',
                ];
            }
            $total = (int) ($d['total'] ?? 0);
            $page++;
            $guard++;
        } while ($total > 0 && count($seen) < $total && $guard < 100);
        return Storage::sortList($out);
    }

    /** 递归扫描目录下的所有文件（含安全上限防止超时） */
    public function listRecursive(string $dir, int $maxItems = 2000): array
    {
        $base = StoragePath::dir($dir);
        $queue = [$base];
        $files = [];
        $visitedDirs = 0;
        while ($queue && count($files) < $maxItems && $visitedDirs < 200) {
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
        $this->raw('POST', '/api/fs/mkdir', ['path' => $this->full($dir)]);
    }

    public function put(string $path, string $localFile, string $mime = 'application/octet-stream', bool $overwrite = false): void
    {
        $full = $this->full($path);
        // 流式上传：PUT /api/fs/put，路径放在 File-Path 头里（需 URL 编码）；目录会由 OpenList 自动创建
        $this->raw('PUT', '/api/fs/put', null, true, [
            'File-Path'      => rawurlencode($full),
            'Content-Type'   => 'application/octet-stream',
            'Content-Length' => (string) filesize($localFile),
            'Overwrite'      => $overwrite ? 'true' : 'false',
        ], $localFile, 0);
    }

    public function exists(string $path): bool
    {
        try {
            $this->raw('POST', '/api/fs/get', ['path' => $this->full($path)]);
            return true;
        } catch (RuntimeException $e) {
            return false;
        }
    }

    public function delete(string $path): void
    {
        $full = $this->full($path);
        $this->raw('POST', '/api/fs/remove', ['dir' => dirname($full), 'names' => [basename($full)]]);
    }

    /**
     * OpenList 的下载地址是 /d/路径?sign=签名
     * 签名由 OpenList 生成，有效期取决于 OpenList 后台「签名有效期」设置
     */
    public function url(string $path, int $expire = 0): ?string
    {
        $full = $this->full($path);
        $d = $this->raw('POST', '/api/fs/get', ['path' => $full]);
        $segs = array_map('rawurlencode', array_filter(explode('/', $full), 'strlen'));
        $u = $this->url . '/d/' . implode('/', $segs);
        $sign = (string) ($d['sign'] ?? '');
        return $sign !== '' ? $u . '?sign=' . rawurlencode($sign) : $u;
    }

    public function stream(string $path): void
    {
        Http::passthru((string) $this->url($path, 600), [], basename($path));
    }
}
