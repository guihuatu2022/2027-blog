<?php
/**
 * 登录认证（单用户）
 * - 密码使用 password_hash 存储
 * - 同一 IP 15 分钟内失败 5 次即锁定
 */
final class Auth
{
    const MAX_ATTEMPTS = 5;
    const LOCK_SECONDS = 900;

    const REMEMBER_COOKIE = 'SYREM';

    public static function check(): bool
    {
        return !empty($_SESSION['uid']);
    }

    /**
     * 每次请求调用：
     * 1. 会话超时：超过设置的天数没有操作，自动退出
     * 2. 记住登录：会话丢失（关闭浏览器）时，用记住令牌恢复登录
     */
    public static function boot(): void
    {
        $days = (int) Settings::get('session_days', '7');
        if (self::check()) {
            $last = (int) ($_SESSION['last_seen'] ?? time());
            if ($days > 0 && time() - $last > $days * 86400) {
                self::logout();
                return;
            }
            $_SESSION['last_seen'] = time();
            return;
        }
        $cookie = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($cookie === '' || Settings::get('remember_login', '1') !== '1' || !preg_match('/^(\d+):([a-f0-9]{64})$/', $cookie, $m)) {
            return;
        }
        $user = DB::one('SELECT id, remember_token FROM ' . DB::t('users') . ' WHERE id = ?', [(int) $m[1]]);
        if ($user && $user['remember_token'] && hash_equals((string) $user['remember_token'], hash('sha256', $m[2]))) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int) $user['id'];
            $_SESSION['last_seen'] = time();
            self::remember((int) $user['id']);   // 令牌轮换，被盗用的旧令牌立即失效
        } else {
            self::forget();
        }
    }

    /** 下发记住登录的 Cookie（数据库只存令牌的哈希） */
    private static function remember(int $uid): void
    {
        $days = (int) Settings::get('session_days', '7');
        $days = $days > 0 ? $days : 365;
        $token = bin2hex(random_bytes(32));
        DB::update('users', ['remember_token' => hash('sha256', $token)], 'id = ?', [$uid]);
        setcookie(self::REMEMBER_COOKIE, $uid . ':' . $token, [
            'expires'  => time() + $days * 86400,
            'path'     => App::basePath(),
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function forget(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => App::basePath()]);
        }
    }

    public static function id(): int
    {
        return (int) ($_SESSION['uid'] ?? 0);
    }

    /** 未登录访问后台时，回到首页并自动弹出印泥登录框 */
    public static function requireAdmin(): void
    {
        if (!self::check()) {
            redirect(url('home', [], 'login=1'));
        }
    }

    /** @return array{ok:bool,msg:string} */
    public static function attempt(string $username, string $password): array
    {
        $ip = Request::ip();
        $since = gmdate('Y-m-d H:i:s', time() - self::LOCK_SECONDS);
        $table = DB::t('login_attempts');

        if (mt_rand(1, 50) === 1) {
            DB::q("DELETE FROM {$table} WHERE created_at < ?", [$since]);
        }

        $fails = (int) DB::val("SELECT COUNT(*) FROM {$table} WHERE ip = ? AND created_at > ?", [$ip, $since]);
        if ($fails >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'msg' => '尝试次数过多，请 15 分钟后再试'];
        }

        $user = $username === '' ? null : DB::one('SELECT * FROM ' . DB::t('users') . ' WHERE username = ?', [$username]);
        // 用户名不存在时也做一次哈希校验，避免通过响应时间猜出用户名
        $hash = $user ? (string) $user['password_hash'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $ok = password_verify($password, $hash);
        if ($password === '' || !$user || !$ok) {
            DB::insert('login_attempts', ['ip' => $ip, 'created_at' => now()]);
            $left = self::MAX_ATTEMPTS - $fails - 1;
            return ['ok' => false, 'msg' => $left > 0 ? "用户名或印泥不对，还可再试 {$left} 次" : '尝试次数过多，请 15 分钟后再试'];
        }

        DB::delete('login_attempts', 'ip = ?', [$ip]);
        $update = ['last_login_at' => now()];
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $update['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        DB::update('users', $update, 'id = ?', [$user['id']]);

        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['last_seen'] = time();
        if (Settings::get('remember_login', '1') === '1') {
            self::remember((int) $user['id']);
        }
        return ['ok' => true, 'msg' => '印泥正确，欢迎主人归来'];
    }

    public static function logout(): void
    {
        if (self::check()) {
            DB::update('users', ['remember_token' => null], 'id = ?', [self::id()]);
        }
        self::forget();
        unset(
            $_SESSION['uid'],
            $_SESSION['last_seen'],
            $_SESSION['unlocked'],
            $_SESSION['unlocked_posts'],
            $_SESSION['my_comments'],
            $_SESSION['mp'],
            $_SESSION['captcha']
        );
        session_regenerate_id(true);
    }

    /** 读取 Turnstile 人机验证配置（仅「已启用」且双密钥均非空时才激活；Secret Key 自动解密） */
    public static function turnstileConfig(): array
    {
        $enabled = Settings::get('turnstile_enabled', '0') === '1';
        $siteKey = trim((string) Settings::get('turnstile_site_key', ''));
        $rawSecret = trim((string) Settings::get('turnstile_secret_key', ''));
        $secretKey = $rawSecret !== '' ? trim(Secret::decrypt($rawSecret)) : '';
        return [
            'enabled'    => $enabled,
            'site_key'   => $siteKey,
            'secret_key' => $secretKey,
            'secret_set' => $secretKey !== '',
            'active'     => $enabled && $siteKey !== '' && $secretKey !== '',
        ];
    }

    /** 探测服务器能否连接 Cloudflare Turnstile 接口，防止无出站网络时误锁后台 */
    public static function probeTurnstile(): array
    {
        $res = self::postTurnstileInfo('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret'   => 'probe',
            'response' => 'probe',
        ]);
        if ($res['body'] === null || $res['body'] === '') {
            $detail = $res['error'] !== ''
                ? $res['error']
                : ($res['code'] > 0 ? 'HTTP ' . $res['code'] : '缺少 curl / allow_url_fopen');
            return [false, '服务器无法连接 challenges.cloudflare.com（' . $detail . '），强行开启可能导致管理员无法登录。'];
        }
        return [true, '连通性正常'];
    }

    public static function turnstileActive(): bool
    {
        return self::turnstileConfig()['active'];
    }

    /**
     * 向 Cloudflare Turnstile siteverify 接口校验前端令牌
     * 未启用或未配齐密钥时直接放行，不阻断正常登录
     * @return array{ok:bool,msg:string}
     */
    public static function verifyTurnstile(string $token, ?string $remoteIp = null, ?callable $httpPost = null): array
    {
        $cfg = self::turnstileConfig();
        if (!$cfg['active']) {
            return ['ok' => true, 'msg' => ''];
        }
        $token = trim($token);
        if ($token === '') {
            return ['ok' => false, 'msg' => '请先完成人机验证'];
        }
        $payload = [
            'secret'   => $cfg['secret_key'],
            'response' => $token,
            'remoteip' => $remoteIp !== null ? $remoteIp : Request::ip(),
        ];
        $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $raw = $httpPost
            ? $httpPost($url, $payload)
            : self::postTurnstile($url, $payload);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'msg' => '人机验证服务连接失败，请稍后重试'];
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'msg' => '人机验证响应异常，请重试'];
        }
        if (!empty($json['success'])) {
            return ['ok' => true, 'msg' => ''];
        }
        $codes = is_array($json['error-codes'] ?? null) ? $json['error-codes'] : [];
        if (in_array('timeout-or-duplicate', $codes, true)) {
            return ['ok' => false, 'msg' => '人机验证已过期，请重新完成验证'];
        }
        return ['ok' => false, 'msg' => '人机验证未通过，请重试'];
    }

    private static function postTurnstile(string $url, array $payload): ?string
    {
        return self::postTurnstileInfo($url, $payload)['body'];
    }

    /** @return array{body:?string,code:int,error:string} */
    private static function postTurnstileInfo(string $url, array $payload): array
    {
        $body = http_build_query($payload, '', '&', PHP_QUERY_RFC3986);
        if (function_exists('curl_init')) {
            try {
                $safe = Http::assertPublicUrl($url);
                $r = Http::request('POST', $url, [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept'       => 'application/json',
                ], $body, 8, null, $safe['curl_opts'] + [CURLOPT_CONNECTTIMEOUT => 6]);
                $ok = $r['status'] >= 200 && $r['status'] < 500;
                return ['body' => $ok ? $r['body'] : null, 'code' => $r['status'], 'error' => ''];
            } catch (Throwable $e) {
                return ['body' => null, 'code' => 0, 'error' => $e->getMessage()];
            }
        }
        if (!ini_get('allow_url_fopen')) {
            return ['body' => null, 'code' => 0, 'error' => '未启用 curl 与 allow_url_fopen'];
        }
        $ctx = stream_context_create([
            'http' => [
                'method'          => 'POST',
                'header'          => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                'content'         => $body,
                'timeout'         => 8,
                'follow_location' => 0,
                'ignore_errors'   => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        return ['body' => is_string($resp) ? $resp : null, 'code' => 0, 'error' => is_string($resp) ? '' : '请求失败'];
    }
}
