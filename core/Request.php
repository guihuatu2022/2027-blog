<?php
/**
 * 请求信息
 * 网址格式见 core/Url.php（参数式：/?p=1、/admin.php?m=posts）
 */
final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function path(): string
    {
        static $path = null;
        return $path ?? ($path = Url::path());
    }

    public static function ip(): string
    {
        $remote = self::normalizeIpCandidate((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote === '') {
            $remote = '0.0.0.0';
        }
        if (!self::isTrustedProxy($remote)) {
            return $remote;
        }
        $fallback = '';
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_EO_CONNECTING_IP', 'HTTP_ALI_CDN_REAL_IP', 'HTTP_X_REAL_IP'] as $h) {
            $cand = self::normalizeIpCandidate((string) ($_SERVER[$h] ?? ''));
            if ($cand === '') {
                continue;
            }
            if ($fallback === '') {
                $fallback = $cand;
            }
            if (!self::isTrustedProxy($cand)) {
                return $cand;
            }
        }
        $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff !== '') {
            $cands = [];
            foreach (explode(',', $xff) as $part) {
                $cand = self::normalizeIpCandidate($part);
                if ($cand !== '') {
                    $cands[] = $cand;
                }
            }
            for ($i = count($cands) - 1; $i >= 0; $i--) {
                if (!self::isTrustedProxy($cands[$i])) {
                    return $cands[$i];
                }
            }
            if ($cands) {
                return $cands[0];
            }
        }
        return $fallback !== '' ? $fallback : $remote;
    }

    /** 清洗代理头里的 IP（去除空白、引号、方括号与端口）并校验合法性 */
    private static function normalizeIpCandidate(string $raw): string
    {
        $v = trim($raw, " \t\n\r\0\x0B\"'");
        if ($v === '') {
            return '';
        }
        if ($v[0] === '[') {
            if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $v, $m)) {
                $v = $m[1];
            }
        } elseif (substr_count($v, ':') === 1 && preg_match('/^([^:]+):(\d+)$/', $v, $m)) {
            if (filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $v = $m[1];
            }
        }
        return filter_var($v, FILTER_VALIDATE_IP) !== false ? $v : '';
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $remote = self::normalizeIpCandidate((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote !== '' && self::isTrustedProxy($remote)) {
            if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
                return true;
            }
            if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
                return true;
            }
            $cfVisitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
            if ($cfVisitor !== '' && stripos($cfVisitor, '"https"') !== false) {
                return true;
            }
        }
        return false;
    }

    /** 默认信任的本机回环及内网反代网关段（公网直连客户端无法伪造此类 REMOTE_ADDR） */
    private static function isInternalProxyIp(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
            $v4 = @inet_ntop(substr($bin, 12, 4));
            if ($v4 !== false) {
                $ip = $v4;
            }
        }
        foreach ([
            '127.0.0.0/8',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '100.64.0.0/10',
            '::1',
            'fc00::/7',
            'fe80::/10',
        ] as $cidr) {
            if (self::ipInRange($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    /** 判断直连来源是否属于可信反向代理（默认含本机回环与内网网关 + 后台额外配置） */
    public static function isTrustedProxy(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (self::isInternalProxyIp($ip)) {
            return true;
        }
        $rules = [];
        $cfg = App::config('trusted_proxies', []);
        if (is_string($cfg)) {
            $rules = array_merge($rules, preg_split('/[\s,;]+/', $cfg) ?: []);
        } elseif (is_array($cfg)) {
            $rules = array_merge($rules, $cfg);
        }
        if (App::installed() && class_exists('Settings', true)) {
            try {
                $set = (string) Settings::get('trusted_proxies', '');
                if ($set !== '') {
                    $rules = array_merge($rules, preg_split('/[\s,;]+/', $set) ?: []);
                }
            } catch (Throwable $e) {
            }
        }
        foreach ($rules as $rule) {
            $rule = trim((string) $rule);
            if ($rule === '') {
                continue;
            }
            if ($rule === '*') {
                return true;
            }
            if (self::ipInRange($ip, $rule)) {
                return true;
            }
        }
        return false;
    }

    private static function ipInRange(string $ip, string $range): bool
    {
        if (strpos($range, '/') === false) {
            $a = @inet_pton($ip);
            $b = @inet_pton($range);
            return $a !== false && $b !== false && $a === $b;
        }
        list($net, $bits) = explode('/', $range, 2);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin) || !is_numeric($bits)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        $bits = (int) $bits;
        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        if ($rem > 0) {
            $mask = (0xFF << (8 - $rem)) & 0xFF;
            return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
        }
        return true;
    }

    public static function post(string $key, $default = null)
    {
        return $_POST[$key] ?? $default;
    }

    public static function str(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }
}
