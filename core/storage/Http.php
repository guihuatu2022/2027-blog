<?php
/**
 * 极简安全 HTTP 客户端（curl）：
 * 统一限制 HTTP/HTTPS 协议、公网/私网校验、DNS 固定防重绑定，以及安全重定向跟随
 */
final class Http
{
    /** 判断单个 IPv4/IPv6 是否为公网单播地址（屏蔽回环、私网、CGNAT、链路本地与保留段） */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 16) {
            // IPv4-mapped IPv6（如 ::ffff:127.0.0.1 / ::ffff:169.254.169.254）
            if (substr($bin, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
                $v4 = @inet_ntop(substr($bin, 12, 4));
                return $v4 !== false && self::isPublicIp($v4);
            }
            $hi = unpack('n', substr($bin, 0, 2))[1];
            // 拒绝未指定(::)、回环(::1)、ULA(fc00::/7)、链路本地(fe80::/10)、站内(fec0::/10)、多播(ff00::/8)
            if ($bin === str_repeat("\x00", 16) || $bin === str_repeat("\x00", 15) . "\x01") {
                return false;
            }
            if (($hi & 0xFE00) === 0xFC00 || ($hi & 0xFFC0) === 0xFE80 || ($hi & 0xFFC0) === 0xFEC0 || ($hi & 0xFF00) === 0xFF00) {
                return false;
            }
            if (substr($bin, 0, 4) === "\x20\x01\x0d\xb8") {
                return false;
            }
            return true;
        }
        $long = unpack('N', $bin)[1];
        $blockedCidrs = [
            [0x00000000, 0xFF000000], // 0.0.0.0/8
            [0x0A000000, 0xFF000000], // 10.0.0.0/8
            [0x64400000, 0xFFC00000], // 100.64.0.0/10（CGNAT / 部分云内网与元数据 100.100.100.200）
            [0x7F000000, 0xFF000000], // 127.0.0.0/8
            [0xA9FE0000, 0xFFFF0000], // 169.254.0.0/16（链路本地 / 云元数据 169.254.169.254）
            [0xAC100000, 0xFFF00000], // 172.16.0.0/12
            [0xC0000000, 0xFFFFFF00], // 192.0.0.0/24
            [0xC0000200, 0xFFFFFF00], // 192.0.2.0/24
            [0xC0A80000, 0xFFFF0000], // 192.168.0.0/16
            [0xC6120000, 0xFFFE0000], // 198.18.0.0/15
            [0xC6336400, 0xFFFFFF00], // 198.51.100.0/24
            [0xCB007100, 0xFFFFFF00], // 203.0.113.0/24
            [0xE0000000, 0xE0000000], // 224.0.0.0/3（多播与保留）
        ];
        foreach ($blockedCidrs as $cidr) {
            if (($long & $cidr[1]) === $cidr[0]) {
                return false;
            }
        }
        return true;
    }

    /** 检查目标域名/IP（含 IPv4 / IPv6）是否全部解析为公网地址，并返回固定解析 IP 防 DNS 重绑定 */
    public static function resolvePublicIp(string $host): ?string
    {
        $host = trim($host, "[] \t\r\n");
        if ($host === '') {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host) ? $host : null;
        }
        $ips = [];
        if (function_exists('dns_get_record')) {
            $recs = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($recs)) {
                foreach ($recs as $r) {
                    if (!empty($r['ip'])) {
                        $ips[] = $r['ip'];
                    } elseif (!empty($r['ipv6'])) {
                        $ips[] = $r['ipv6'];
                    }
                }
            }
        }
        if (!$ips) {
            $ips = @gethostbynamel($host) ?: [];
        }
        if (!$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp((string) $ip)) {
                return null;
            }
        }
        return (string) $ips[0];
    }

    public static function pinOpt(string $host, int $port, string $ip): array
    {
        $cleanHost = trim($host, '[]');
        if ($cleanHost === '' || filter_var($cleanHost, FILTER_VALIDATE_IP) || !defined('CURLOPT_RESOLVE')) {
            return [];
        }
        return [CURLOPT_RESOLVE => ["{$cleanHost}:{$port}:{$ip}"]];
    }

    /** 校验外部 URL 必须为合法 HTTP/HTTPS 且全部解析为公网地址 */
    public static function assertPublicUrl(string $url): array
    {
        if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('网址格式无效，仅支持 http:// 或 https://');
        }
        $p = parse_url($url);
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $host = trim((string) ($p['host'] ?? ''), '[]');
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            throw new RuntimeException('网址缺少有效主机名');
        }
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
        $ip = self::resolvePublicIp($host);
        if ($ip === null) {
            throw new RuntimeException('出于安全限制，禁止访问本机回环、内网或保留地址');
        }
        return [
            'url'       => $url,
            'scheme'    => $scheme,
            'host'      => $host,
            'port'      => $port,
            'ip'        => $ip,
            'curl_opts' => self::pinOpt($host, $port, $ip),
        ];
    }

    public static function protoOpts(): array
    {
        $opts = [];
        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        return $opts;
    }

    private static function assertHttpUrl(string $url): void
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('仅支持 HTTP/HTTPS 协议地址');
        }
        $p = parse_url($url);
        if (empty($p['host'])) {
            throw new RuntimeException('请求地址缺少有效主机名');
        }
    }

    /** 解析并校验跳转目标：跨主机跳转必须为公网地址，同主机跳转禁止跨越非常规协议 */
    private static function resolveRedirectTarget(string $currentUrl, string $location, string $originAuthority): array
    {
        $location = trim($location);
        $cur = parse_url($currentUrl);
        $curScheme = strtolower((string) ($cur['scheme'] ?? 'https'));
        $curHostRaw = (string) ($cur['host'] ?? '');
        $curAuthority = strtolower($curHostRaw . (isset($cur['port']) ? ':' . $cur['port'] : ''));

        if (strpos($location, '//') === 0) {
            $nextUrl = $curScheme . ':' . $location;
        } elseif (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $location)) {
            $nextUrl = $location;
        } else {
            $prefix = $curScheme . '://' . $curHostRaw . (isset($cur['port']) ? ':' . $cur['port'] : '');
            if ($location !== '' && $location[0] === '/') {
                $nextUrl = $prefix . $location;
            } else {
                $baseDir = preg_replace('#/[^/]*$#', '/', (string) ($cur['path'] ?? '/'));
                $nextUrl = $prefix . $baseDir . ltrim($location, '/');
            }
        }

        self::assertHttpUrl($nextUrl);
        $np = parse_url($nextUrl);
        $nextAuthority = strtolower((string) ($np['host'] ?? '') . (isset($np['port']) ? ':' . $np['port'] : ''));
        if ($nextAuthority !== $originAuthority && $nextAuthority !== $curAuthority) {
            $safe = self::assertPublicUrl($nextUrl);
            return ['url' => $nextUrl, 'curl_opts' => $safe['curl_opts']];
        }
        return ['url' => $nextUrl, 'curl_opts' => []];
    }

    /**
     * @return array{status:int, headers:array, body:string}
     */
    public static function request(string $method, string $url, array $headers = [], $body = null, int $timeout = 30, ?string $inFile = null, array $extraOpts = []): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('当前 PHP 未安装 curl 扩展，无法连接远程服务');
        }
        self::assertHttpUrl($url);
        $ch = curl_init($url);
        $respHeaders = [];
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        $opts = self::protoOpts() + [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $h,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $respHeaders[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
        ];
        if ($method === 'HEAD') {
            $opts[CURLOPT_NOBODY] = true;
        }
        if ($inFile !== null) {
            // 大文件用流式上传，不读进内存
            $fp = fopen($inFile, 'rb');
            $opts[CURLOPT_UPLOAD] = true;
            $opts[CURLOPT_INFILE] = $fp;
            $opts[CURLOPT_INFILESIZE] = filesize($inFile);
            $opts[CURLOPT_CUSTOMREQUEST] = $method;
        } elseif ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        foreach ($extraOpts as $k => $v) {
            $opts[$k] = $v;
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (isset($fp) && is_resource($fp)) {
            fclose($fp);
        }
        if ($resp === false) {
            throw new RuntimeException('无法连接：' . ($err ?: '未知网络错误'));
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => (string) $resp];
    }

    /** 受限字节内拉取远程文本/小文件（用于歌词/Markdown 在线读取，手工校验 3xx 跳转） */
    public static function fetchLimited(string $url, int $maxBytes, int $timeout = 12): ?string
    {
        if (!function_exists('curl_init') || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        $p0 = parse_url($url);
        $originAuthority = strtolower((string) ($p0['host'] ?? '') . (isset($p0['port']) ? ':' . $p0['port'] : ''));
        $curUrl = $url;
        $pinOpts = [];
        for ($hop = 0; $hop <= 3; $hop++) {
            $buf = '';
            $overflow = false;
            $status = 0;
            $location = '';
            $ch = curl_init($curUrl);
            $opts = self::protoOpts() + $pinOpts + [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$status, &$location) {
                    if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                        $status = (int) $m[1];
                        $location = '';
                    } elseif (stripos($line, 'location:') === 0) {
                        $location = trim(substr($line, 9));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buf, &$overflow, &$status, $maxBytes) {
                    if ($status >= 300 && $status < 400) {
                        return 0;
                    }
                    if (strlen($buf) + strlen($chunk) > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $buf .= $chunk;
                    return strlen($chunk);
                },
            ];
            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code >= 300 && $code < 400 && $location !== '' && $hop < 3) {
                try {
                    $next = self::resolveRedirectTarget($curUrl, $location, $originAuthority);
                    $curUrl = $next['url'];
                    $pinOpts = $next['curl_opts'];
                    continue;
                } catch (Throwable $e) {
                    return null;
                }
            }
            if (!$ok || $overflow || $code < 200 || $code >= 300) {
                return null;
            }
            return $buf;
        }
        return null;
    }

    /** 拉取远程文件头部字节（用于媒体元数据探测，手工校验 3xx 跳转） */
    public static function fetchHead(string $url, int $bytes = 131072): ?array
    {
        if (!function_exists('curl_init') || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        $p0 = parse_url($url);
        $originAuthority = strtolower((string) ($p0['host'] ?? '') . (isset($p0['port']) ? ':' . $p0['port'] : ''));
        $curUrl = $url;
        $pinOpts = [];
        $limit = max(1024, $bytes);
        $hardCap = $limit * 4;
        for ($hop = 0; $hop <= 3; $hop++) {
            $buf = '';
            $totalSize = null;
            $status = 0;
            $location = '';
            $ch = curl_init($curUrl);
            $opts = self::protoOpts() + $pinOpts + [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => ['Range: bytes=0-' . ($limit - 1)],
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$totalSize, &$status, &$location) {
                    if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                        $status = (int) $m[1];
                        $location = '';
                        $totalSize = null;
                    } elseif (stripos($line, 'location:') === 0) {
                        $location = trim(substr($line, 9));
                    } elseif (preg_match('#^content-range:\s*bytes\s+\d+-\d+/(\d+)#i', $line, $m)) {
                        $totalSize = (int) $m[1];
                    } elseif ($totalSize === null && preg_match('#^content-length:\s*(\d+)#i', $line, $m)) {
                        $totalSize = (int) $m[1];
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buf, &$status, $hardCap) {
                    if ($status >= 300 && $status < 400) {
                        return 0;
                    }
                    $need = $hardCap - strlen($buf);
                    if ($need <= 0) {
                        return 0;
                    }
                    $buf .= substr($chunk, 0, $need);
                    return strlen($chunk);
                },
            ];
            curl_setopt_array($ch, $opts);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code >= 300 && $code < 400 && $location !== '' && $hop < 3) {
                try {
                    $next = self::resolveRedirectTarget($curUrl, $location, $originAuthority);
                    $curUrl = $next['url'];
                    $pinOpts = $next['curl_opts'];
                    continue;
                } catch (Throwable $e) {
                    return null;
                }
            }
            if ($buf === '' || ($code !== 200 && $code !== 206)) {
                return null;
            }
            return ['data' => substr($buf, 0, $limit), 'total_size' => $totalSize];
        }
        return null;
    }

    /** 将远程文件安全下载到本地目标文件（限制协议、限制跨主机私网跳转，可选上限字节） */
    public static function downloadToFile(string $url, string $dest, int $timeout = 180, int $maxBytes = 0): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('当前 PHP 未安装 curl 扩展，无法下载远程文件');
        }
        self::assertHttpUrl($url);
        $p0 = parse_url($url);
        $originAuthority = strtolower((string) ($p0['host'] ?? '') . (isset($p0['port']) ? ':' . $p0['port'] : ''));
        $curUrl = $url;
        $pinOpts = [];
        for ($hop = 0; $hop <= 3; $hop++) {
            $fp = @fopen($dest, 'wb');
            if (!$fp) {
                throw new RuntimeException('无法创建下载临时文件');
            }
            $written = 0;
            $overflow = false;
            $status = 0;
            $location = '';
            $ch = curl_init($curUrl);
            $opts = self::protoOpts() + $pinOpts + [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$status, &$location) {
                    if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                        $status = (int) $m[1];
                        $location = '';
                    } elseif (stripos($line, 'location:') === 0) {
                        $location = trim(substr($line, 9));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use ($fp, &$written, &$overflow, &$status, $maxBytes) {
                    if ($status >= 300 && $status < 400) {
                        return 0;
                    }
                    $len = strlen($chunk);
                    if ($maxBytes > 0 && $written + $len > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $written += $len;
                    fwrite($fp, $chunk);
                    return $len;
                },
            ];
            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            fclose($fp);

            if ($code >= 300 && $code < 400 && $location !== '' && $hop < 3) {
                @unlink($dest);
                $next = self::resolveRedirectTarget($curUrl, $location, $originAuthority);
                $curUrl = $next['url'];
                $pinOpts = $next['curl_opts'];
                continue;
            }
            if ($overflow) {
                @unlink($dest);
                throw new RuntimeException('远程文件超出大小限制');
            }
            if (!$ok || $code < 200 || $code >= 300) {
                @unlink($dest);
                throw new RuntimeException('从远程下载失败' . ($code > 0 ? '（HTTP ' . $code . '）' : ($err !== '' ? '：' . $err : '')));
            }
            return;
        }
        @unlink($dest);
        throw new RuntimeException('远程下载跳转次数过多');
    }

    /** 把远程地址的内容边下载边输出给浏览器（服务器中转，手工校验跨主机跳转防 SSRF） */
    public static function passthru(string $url, array $headers, string $filename): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('当前 PHP 未安装 curl 扩展');
        }
        self::assertHttpUrl($url);
        while (ob_get_level()) {
            ob_end_clean();
        }
        $baseHeaders = [];
        foreach ($headers as $k => $v) {
            $baseHeaders[] = $k . ': ' . $v;
        }
        if (!empty($_SERVER['HTTP_RANGE'])) {
            $baseHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        }
        $p0 = parse_url($url);
        $originAuthority = strtolower((string) ($p0['host'] ?? '') . (isset($p0['port']) ? ':' . $p0['port'] : ''));
        $curUrl = $url;
        $pinOpts = [];
        for ($hop = 0; $hop <= 3; $hop++) {
            $sent = false;
            $status = 0;
            $location = '';
            $hdrQueue = [];
            $isRedirect = false;
            $ch = curl_init($curUrl);
            $opts = self::protoOpts() + $pinOpts + [
                CURLOPT_HTTPHEADER     => $baseHeaders,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 3600,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$sent, &$status, &$location, &$hdrQueue, &$isRedirect, $filename, $hop) {
                    if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                        $status = (int) $m[1];
                        $location = '';
                        $hdrQueue = [];
                        $isRedirect = ($status >= 300 && $status < 400 && $hop < 3);
                        return strlen($line);
                    }
                    $p = strpos($line, ':');
                    if ($p !== false) {
                        $k = strtolower(trim(substr($line, 0, $p)));
                        $val = trim(substr($line, $p + 1));
                        if ($k === 'location') {
                            $location = $val;
                        } elseif ($k === 'content-type') {
                            if (Storage::$forceTextPlain) {
                                $hdrQueue[] = 'Content-Type: text/plain; charset=utf-8';
                            } elseif (Upload::isHighRisk($filename, $val)) {
                                $hdrQueue[] = 'Content-Type: application/octet-stream';
                            } else {
                                $hdrQueue[] = trim($line);
                            }
                        } elseif (in_array($k, ['content-length', 'content-range', 'accept-ranges', 'last-modified', 'etag'], true)) {
                            $hdrQueue[] = trim($line);
                        }
                    }
                    if (trim($line) === '' && !$sent) {
                        if ($isRedirect && $location !== '') {
                            return strlen($line);
                        }
                        $sent = true;
                        if ($status > 0) {
                            http_response_code($status);
                        }
                        foreach ($hdrQueue as $hLine) {
                            header($hLine);
                        }
                        if (Storage::$forceTextPlain) {
                            header('Content-Type: text/plain; charset=utf-8', true);
                        }
                        $useInline = Storage::$inline && (Storage::$forceTextPlain || !Upload::isHighRisk($filename, ''));
                        header('Content-Disposition: ' . ($useInline ? 'inline' : Storage::disposition($filename)));
                        header('X-Content-Type-Options: nosniff');
                        if (!$useInline) {
                            header("Content-Security-Policy: default-src 'none'; sandbox");
                        }
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $data) use (&$isRedirect, &$location) {
                    if ($isRedirect && $location !== '') {
                        return 0;
                    }
                    echo $data;
                    flush();
                    return strlen($data);
                },
            ];
            curl_setopt_array($ch, $opts);
            curl_exec($ch);
            curl_close($ch);
            if ($isRedirect && $location !== '') {
                try {
                    $next = self::resolveRedirectTarget($curUrl, $location, $originAuthority);
                    $curUrl = $next['url'];
                    $pinOpts = $next['curl_opts'];
                    continue;
                } catch (Throwable $e) {
                    http_response_code(502);
                    exit('存储跳转目标受限，已拒绝访问');
                }
            }
            exit;
        }
        http_response_code(502);
        exit('存储重定向次数过多');
    }
}
