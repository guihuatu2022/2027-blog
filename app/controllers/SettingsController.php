<?php
/**
 * 系统设置：基础 / SEO / 安全 / 时区（存储、备份在第 5、6 阶段接入）
 */
final class SettingsController
{
    public static function page(): void
    {
        Auth::requireAdmin();
        $user = DB::one('SELECT username FROM ' . DB::t('users') . ' WHERE id = ?', [Auth::id()]);
        View::render('admin/settings', [
            'title'    => View::title('系统设置', true),
            'page'     => 'admin/settings',
            'active'   => 'admin/settings',
            'meta'     => FrontController::meta()['admin/settings'],
            's'        => Settings::all(),
            'username' => $user['username'] ?? '',
            'storages' => Storage::all(),
            'backups'  => DB::all('SELECT * FROM ' . DB::t('backups') . ' ORDER BY created_at DESC, id DESC LIMIT 50'),
            'bindings' => Storage::bindings(),
        ], 'admin');
    }

    /** 允许通过接口修改的设置项 => 校验规则 */
    private static function rules(): array
    {
        return [
            'basic' => [
                'blog_title'     => ['str', 1, 50],
                'subtitle'       => ['str', 0, 50],
                'footer_text'    => ['str', 0, 100],
                'copyright'      => ['str', 0, 100],
                'site_seal_text' => ['str', 0, 1],
                'epigraph'       => ['str', 0, 2000],
                'drive_lyrics_api_enabled' => ['enum', ['0', '1']],
            ],
            'url' => [
                'url_rewrite' => ['enum', ['0', '1']],
            ],
            'seo' => [
                'seo_title'       => ['str', 0, 100],
                'seo_keywords'    => ['str', 0, 200],
                'seo_description' => ['str', 0, 300],
            ],
            'timezone' => [
                'timezone'    => ['enum', array_keys(Time::zones())],
                'date_format' => ['enum', array_keys(Time::dateFormats())],
                'time_format' => ['enum', array_keys(Time::timeFormats())],
                'week_start'  => ['enum', ['1', '0', '6']],
            ],
            'session' => [
                'remember_login'  => ['enum', ['0', '1']],
                'session_days'    => ['enum', ['3', '7', '30', '0']],
                'todo_public'     => ['enum', ['0', '1']],
                'trusted_proxies' => ['str', 0, 500],
            ],
            'turnstile' => [
                'turnstile_enabled'    => ['enum', ['0', '1']],
                'turnstile_site_key'   => ['str', 0, 200],
                'turnstile_secret_key' => ['str', 0, 200],
            ],
            'nav_labels' => [
                'nav_label_home'      => ['str', 0, 12],
                'nav_label_posts'     => ['str', 0, 12],
                'nav_label_albums'    => ['str', 0, 12],
                'nav_label_drive'     => ['str', 0, 12],
                'nav_label_nav'       => ['str', 0, 12],
                'nav_label_archive'   => ['str', 0, 12],
                'nav_label_guestbook' => ['str', 0, 12],
                'nav_label_todo'      => ['str', 0, 12],
                'nav_sub_posts'       => ['str', 0, 40],
                'nav_sub_albums'      => ['str', 0, 40],
                'nav_sub_drive'       => ['str', 0, 40],
                'nav_sub_nav'         => ['str', 0, 40],
                'nav_sub_archive'     => ['str', 0, 40],
                'nav_sub_guestbook'   => ['str', 0, 40],
                'nav_sub_todo'        => ['str', 0, 40],
            ],
            'ai' => [
                'ai_enabled'     => ['enum', ['0', '1']],
                'ai_provider'    => ['enum', ['gemini', 'cloudflare', 'openai']],
                'ai_base_url'    => ['str', 0, 300],
                'ai_account_id'  => ['str', 0, 100],
                'ai_model'       => ['str', 0, 120],
                'ai_api_key_enc' => ['str', 0, 500],
            ],
        ];
    }

    public static function save(): void
    {
        Api::admin();
        $groups = array_filter(explode(',', (string) ($_POST['groups'] ?? '')));
        $rules = self::rules();
        $changes = [];
        foreach ($groups as $g) {
            if (!isset($rules[$g])) {
                Api::fail('未知设置分组：' . $g);
            }
            foreach ($rules[$g] as $key => $rule) {
                if (!array_key_exists($key, $_POST)) {
                    continue;
                }
                $v = is_string($_POST[$key]) ? trim($_POST[$key]) : '';
                if ($g === 'nav_labels' && starts_with($key, 'nav_label_')) {
                    $modErr = Settings::checkModuleLabel($v);
                    if ($modErr !== null) {
                        Api::fail(self::label($key) . '：' . $modErr);
                    }
                }
                if ($rule[0] === 'str') {
                    $len = mb_strlen($v, 'UTF-8');
                    if ($len < $rule[1] || $len > $rule[2]) {
                        Api::fail(self::label($key) . ($rule[1] > 0 ? '不能为空，且' : '') . '不能超过 ' . $rule[2] . ' 字');
                    }
                } elseif ($rule[0] === 'int') {
                    if (!ctype_digit($v) || (int) $v < $rule[1] || (int) $v > $rule[2]) {
                        Api::fail(self::label($key) . '需在 ' . $rule[1] . '–' . $rule[2] . ' 之间');
                    }
                } elseif ($rule[0] === 'enum' && !in_array($v, $rule[1], true)) {
                    Api::fail(self::label($key) . '的值无效');
                }
                $changes[$key] = $v;
            }
        }
        if (!$changes) {
            Api::fail('没有需要保存的内容');
        }
        if (isset($changes['trusted_proxies']) && $changes['trusted_proxies'] !== '') {
            $tokens = array_values(array_filter(preg_split('/[\s,;]+/', $changes['trusted_proxies']) ?: [], 'strlen'));
            foreach ($tokens as $tk) {
                if ($tk === '*') {
                    continue;
                }
                if (strpos($tk, '/') !== false) {
                    list($net, $bits) = explode('/', $tk, 2);
                    $isV4 = filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
                    $isV6 = filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
                    if ((!$isV4 && !$isV6) || !ctype_digit($bits) || (int) $bits < 0 || (int) $bits > ($isV6 ? 128 : 32)) {
                        Api::fail('可信代理网段格式无效：' . $tk);
                    }
                } elseif (!filter_var($tk, FILTER_VALIDATE_IP)) {
                    Api::fail('可信代理 IP 格式无效：' . $tk);
                }
            }
            $changes['trusted_proxies'] = implode(', ', $tokens);
        }
        if (in_array('turnstile', $groups, true)) {
            $rawSubmittedSec = trim((string) ($changes['turnstile_secret_key'] ?? ''));
            if (!empty($_POST['turnstile_secret_clear']) && $rawSubmittedSec === '') {
                $changes['turnstile_secret_key'] = '';
            } elseif (isset($changes['turnstile_secret_key'])) {
                if ($changes['turnstile_secret_key'] === '') {
                    unset($changes['turnstile_secret_key']);   // 留空表示保留原 Secret Key
                } else {
                    try {
                        $changes['turnstile_secret_key'] = Secret::encrypt($changes['turnstile_secret_key']);
                    } catch (Throwable $e) {
                        Api::fail('Secret Key 加密保存失败：' . $e->getMessage());
                    }
                }
            }
            $nextEnabled = ($changes['turnstile_enabled'] ?? Settings::get('turnstile_enabled', '0')) === '1';
            $nextSite = trim((string) ($changes['turnstile_site_key'] ?? Settings::get('turnstile_site_key', '')));
            $nextRawSec = array_key_exists('turnstile_secret_key', $changes)
                ? (string) $changes['turnstile_secret_key']
                : trim((string) Settings::get('turnstile_secret_key', ''));
            $nextSecPlain = $nextRawSec !== '' ? trim(Secret::decrypt($nextRawSec)) : '';
            if ($nextEnabled && Settings::get('turnstile_enabled', '0') !== '1' && $nextSite !== '' && $nextSecPlain !== '' && empty($_POST['force'])) {
                list($tsOk, $tsMsg) = Auth::probeTurnstile();
                if (!$tsOk) {
                    // 先持久化已填密钥（保持禁用），防止弹窗取消后丢失表单输入
                    $preSave = $changes;
                    $preSave['turnstile_enabled'] = '0';
                    DB::tx(function () use ($preSave) {
                        foreach ($preSave as $k => $v) {
                            Settings::set($k, $v);
                        }
                    });
                    $tc = Auth::turnstileConfig();
                    json_out([
                        'ok'        => false,
                        'confirm'   => true,
                        'msg'       => '密钥已先保存（暂保持未启用）。' . $tsMsg,
                        'turnstile' => ['enabled' => $tc['enabled'], 'active' => $tc['active'], 'secret_set' => $tc['secret_set']],
                    ]);
                }
            }
        }
        if (in_array('ai', $groups, true)) {
            $baseUrl = trim((string) ($changes['ai_base_url'] ?? Settings::get('ai_base_url', '')));
            $urlErr = AiClient::validateBaseUrl($baseUrl);
            if ($urlErr !== null) {
                Api::fail($urlErr);
            }
            $rawAiKey = trim((string) ($changes['ai_api_key_enc'] ?? ''));
            if (!empty($_POST['ai_api_key_clear']) && $rawAiKey === '') {
                $changes['ai_api_key_enc'] = '';
            } elseif (isset($changes['ai_api_key_enc'])) {
                if ($changes['ai_api_key_enc'] === '') {
                    unset($changes['ai_api_key_enc']);   // 留空表示保留原 API Key
                } else {
                    try {
                        $changes['ai_api_key_enc'] = Secret::encrypt($changes['ai_api_key_enc']);
                    } catch (Throwable $e) {
                        Api::fail('API Key 加密保存失败：' . $e->getMessage());
                    }
                }
            }
            $nextAiEnabled = ($changes['ai_enabled'] ?? Settings::get('ai_enabled', '0')) === '1';
            $nextProvider = (string) ($changes['ai_provider'] ?? Settings::get('ai_provider', 'gemini'));
            $nextAccId = trim((string) ($changes['ai_account_id'] ?? Settings::get('ai_account_id', '')));
            $nextEnc = array_key_exists('ai_api_key_enc', $changes)
                ? (string) $changes['ai_api_key_enc']
                : trim((string) Settings::get('ai_api_key_enc', ''));
            $nextPlainKey = $nextEnc !== '' ? trim(Secret::decrypt($nextEnc)) : '';
            if ($nextAiEnabled && $nextPlainKey === '') {
                Api::fail('启用 AI 写作助手前请先填写 API Key');
            }
            if ($nextAiEnabled && $nextProvider === 'cloudflare' && strpos($baseUrl, '/v1') === false && $nextAccId === '') {
                Api::fail('使用 Cloudflare Workers AI 原生接口时请填写 Account ID');
            }
        }
        $prevRewrite = (string) setting('url_rewrite', '0');
        $rewriteChanged = isset($changes['url_rewrite']) && $changes['url_rewrite'] !== $prevRewrite;
        // 开启伪静态前先检测，检测不通过不开启，避免网站打不开
        if (($changes['url_rewrite'] ?? '') === '1' && $prevRewrite !== '1' && empty($_POST['force'])) {
            list($ok, $msg) = Url::probe();
            if ($ok !== true) {
                json_out(['ok' => false, 'confirm' => $ok === null, 'rewrite_error' => true, 'msg' => $msg]);
            }
        }
        DB::tx(function () use ($changes) {
            foreach ($changes as $k => $v) {
                Settings::set($k, $v);
            }
        });
        if ($rewriteChanged) {
            // 换了网址格式，跳回本页（新格式下的后台地址不变）
            Api::ok(['saved' => array_keys($changes), 'go' => url('admin/settings')], $changes['url_rewrite'] === '1' ? '已保存并开启简洁网址' : '已保存并改回默认网址');
        }
        $extra = ['saved' => array_keys($changes)];
        if (in_array('basic', $groups, true)) {
            $extra['favicon'] = Seo::faviconUrl();
        }
        if (in_array('turnstile', $groups, true)) {
            $tc = Auth::turnstileConfig();
            $extra['turnstile'] = ['enabled' => $tc['enabled'], 'active' => $tc['active'], 'secret_set' => $tc['secret_set']];
        }
        if (in_array('session', $groups, true)) {
            $extra['trusted_proxies'] = (string) Settings::get('trusted_proxies', '');
        }
        if (in_array('ai', $groups, true)) {
            $aiEnc = trim((string) Settings::get('ai_api_key_enc', ''));
            $extra['ai'] = [
                'enabled' => Settings::get('ai_enabled', '0') === '1',
                'ready'   => AiClient::isReady(),
                'key_set' => $aiEnc !== '',
            ];
        }
        Api::ok($extra, '设置已保存');
    }

    /** AI 写作助手连通性测试（释放 session 锁，支持测试表单尚未保存的配置） */
    public static function aiTest(): void
    {
        Api::admin();
        $overrides = [];
        foreach (['provider', 'base_url', 'account_id', 'model', 'api_key'] as $k) {
            if (isset($_POST[$k])) {
                $overrides[$k] = trim((string) $_POST[$k]);
            }
        }
        $cfg = AiClient::fromSettings($overrides);
        $urlErr = AiClient::validateBaseUrl((string) $cfg['base_url']);
        if ($urlErr !== null) {
            Api::fail($urlErr);
        }
        session_write_close();
        @set_time_limit(45);
        $res = AiClient::test($cfg);
        if (!$res['ok']) {
            Api::fail($res['msg']);
        }
        Api::ok(['model' => $res['model'], 'reply' => $res['reply']], $res['msg']);
    }

    /** 获取当前 AI 服务商可用模型列表（释放 session 锁，支持读取表单临时参数） */
    public static function aiModels(): void
    {
        Api::admin();
        $overrides = [];
        foreach (['provider', 'base_url', 'account_id', 'api_key'] as $k) {
            if (isset($_POST[$k])) {
                $overrides[$k] = trim((string) $_POST[$k]);
            }
        }
        $cfg = AiClient::fromSettings($overrides);
        $urlErr = AiClient::validateBaseUrl((string) $cfg['base_url']);
        if ($urlErr !== null) {
            Api::fail($urlErr);
        }
        session_write_close();
        @set_time_limit(25);
        $res = AiClient::listModels($cfg);
        if (!$res['ok']) {
            Api::fail($res['msg']);
        }
        $models = (array) ($res['models'] ?? []);
        if (!$models) {
            Api::fail('连接成功，但接口未返回可用文本模型');
        }
        Api::ok(['models' => $models], '已获取 ' . count($models) . ' 个可用模型');
    }

    public static function password(): void
    {
        Api::admin();
        $cur = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        $user = DB::one('SELECT * FROM ' . DB::t('users') . ' WHERE id = ?', [Auth::id()]);
        if (!$user || !password_verify($cur, (string) $user['password_hash'])) {
            Api::fail('当前密码不正确');
        }
        if (mb_strlen($new, 'UTF-8') < 8) {
            Api::fail('新密码至少 8 位');
        }
        if ($new !== $confirm) {
            Api::fail('两次输入的新密码不一致');
        }
        DB::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'remember_token' => null, 'updated_at' => now()], 'id = ?', [$user['id']]);
        Auth::logout();
        Api::ok(['url' => url('home', [], 'login=1')], '密码已修改，请用新密码重新登录');
    }

    private static function label(string $key): string
    {
        $map = [
            'blog_title' => '博客标题', 'subtitle' => '副标题', 'footer_text' => '网站底部文字',
            'copyright' => '版权文字', 'site_seal_text' => '网站印章图标文字', 'epigraph' => '题记', 'seo_title' => '页面标题', 'seo_keywords' => '关键词',
            'seo_description' => '页面描述', 'timezone' => '时区', 'date_format' => '日期格式', 'time_format' => '时间格式',
            'week_start' => '每周第一天', 'remember_login' => '记住登录', 'session_days' => '会话超时', 'todo_public' => '待办公开', 'trusted_proxies' => '可信反向代理',
            'turnstile_enabled' => '登录人机验证', 'turnstile_site_key' => 'Site Key', 'turnstile_secret_key' => 'Secret Key',
            'nav_label_home' => '首页名称', 'nav_label_posts' => '日志模块名称', 'nav_label_albums' => '相册模块名称',
            'nav_label_drive' => '网盘模块名称', 'nav_label_nav' => '导航模块名称', 'nav_label_archive' => '归档模块名称',
            'nav_label_guestbook' => '留言模块名称', 'nav_label_todo' => '待办模块名称',
            'nav_sub_posts' => '日志页英文副标题', 'nav_sub_albums' => '相册页英文副标题', 'nav_sub_drive' => '网盘页英文副标题',
            'nav_sub_nav' => '导航页英文副标题', 'nav_sub_archive' => '归档页英文副标题', 'nav_sub_guestbook' => '留言页英文副标题',
            'nav_sub_todo' => '待办页英文副标题',
            'ai_enabled' => 'AI 助手开关', 'ai_provider' => 'AI 服务商', 'ai_base_url' => 'AI Base URL',
            'ai_account_id' => 'Cloudflare Account ID', 'ai_model' => 'AI 模型名称', 'ai_api_key_enc' => 'AI API Key',
            'drive_lyrics_api_enabled' => '网盘联网歌词',
        ];
        return $map[$key] ?? $key;
    }
}
