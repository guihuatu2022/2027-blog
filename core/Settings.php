<?php
/**
 * 站点设置（存放在 settings 表，键值对）
 */
final class Settings
{
    /** @var array|null */
    private static $cache = null;

    public static function defaults(): array
    {
        return [
            'blog_title'         => '三十而立',
            'subtitle'           => '记录 · 沉淀 · 回忆',
            'footer_text'        => '朝花夕拾 · 岁月静好',
            'copyright'          => '© 2024 - 2064',
            'site_seal_text'     => '岁',
            'per_page'           => '10',
            'epigraph'           => "欢迎来到我的数字庭院。\n这里没有算法推荐，没有红点通知，只有我三十岁以后的生活琐碎。我把这里当作一本泛黄的旧书，希望当你偶然翻开时，能闻到一点时间的味道。",
            'seo_title'          => '',
            'seo_keywords'       => '',
            'seo_description'    => '记录三十岁以后的生活琐碎。没有算法推荐，没有红点通知，只有一方安静的岁月自留地。',
            'timezone'           => 'Asia/Shanghai',
            'date_format'        => 'Y-m-d',
            'time_format'        => 'H:i',
            'week_start'         => '1',
            'font_mode'          => 'local',
            'font_cdn'           => '',
            'url_rewrite'        => '0',
            'comment_moderation' => '0',
            'comment_captcha'    => '0',
            'comment_block_words'  => '',
            'comment_block_ips'    => '',
            'comment_block_emails' => '',
            'host_message'       => "来者皆是客，不必拘礼。\n留下一言半语，便是缘分。",
            'host_signature'     => '博主敬上',
            'todo_public'        => '0',
            'session_days'       => '7',
            'remember_login'     => '1',
            'trusted_proxies'    => '',
            'turnstile_enabled'    => '0',
            'turnstile_site_key'   => '',
            'turnstile_secret_key' => '',
            'vault_migrated'       => '0',
            'backup_enabled'     => '1',
            'backup_frequency'   => 'daily',
            'backup_time'        => '03:00',
            'backup_keep'        => '7',
            'backup_with_config' => '1',
            'backup_with_local'  => '0',
            'backup_remote_path' => '',
            'backup_last_at'     => '',
            'backup_last_msg'    => '',
            'backup_cron_key'    => '',
            'mail_enabled'       => '0',
            'mail_to'            => '',
            'smtp_host'          => '',
            'smtp_port'          => '465',
            'smtp_secure'        => 'ssl',
            'smtp_user'          => '',
            'smtp_pass'          => '',
            'smtp_from'          => '',
            'nav_label_home'      => '',
            'nav_label_posts'     => '',
            'nav_label_albums'    => '',
            'nav_label_drive'     => '',
            'nav_label_nav'       => '',
            'nav_label_archive'   => '',
            'nav_label_guestbook' => '',
            'nav_label_todo'      => '',
            'nav_sub_posts'       => '',
            'nav_sub_albums'      => '',
            'nav_sub_drive'       => '',
            'nav_sub_nav'         => '',
            'nav_sub_archive'     => '',
            'nav_sub_guestbook'   => '',
            'nav_sub_todo'        => '',
            'ai_enabled'         => '0',
            'ai_provider'        => 'gemini',
            'ai_base_url'        => '',
            'ai_account_id'      => '',
            'ai_model'           => '',
            'ai_api_key_enc'     => '',
            'drive_lyrics_api_enabled' => '1',
            'installed_at'       => '',
            'db_version'         => '1',
        ];
    }

    /** 书脊与前台模块默认名称映射 */
    public static function moduleDefaults(): array
    {
        return [
            'home'      => '博客首页',
            'posts'     => '岁月日志',
            'albums'    => '生活相册',
            'drive'     => '个人网盘',
            'nav'       => '常用导航',
            'archive'   => '文章归档',
            'guestbook' => '访客留言',
            'todo'      => '我的待办',
        ];
    }

    /** 前台各列表页默认英文副标题映射 */
    public static function moduleSubDefaults(): array
    {
        return [
            'posts'     => 'Journal & Essays',
            'albums'    => 'Moments & Memories',
            'drive'     => 'Files & Archives',
            'nav'       => 'Links & Bookmarks',
            'archive'   => 'Chronicle & Timeline',
            'guestbook' => 'Guestbook & Letters',
            'todo'      => 'Focus & Reflections',
        ];
    }

    /** 读取展示层模块名称（留空自动回退默认名） */
    public static function moduleName(string $key): string
    {
        $defs = self::moduleDefaults();
        $fallback = $defs[$key] ?? '';
        $custom = trim((string) self::get('nav_label_' . $key, ''));
        if ($custom === '') {
            return $fallback;
        }
        return $custom;
    }

    /** 读取列表页顶部英文副标题（留空自动回退默认英文副标题） */
    public static function moduleSubtitle(string $key): string
    {
        $defs = self::moduleSubDefaults();
        $fallback = $defs[$key] ?? '';
        $custom = trim((string) self::get('nav_sub_' . $key, ''));
        if ($custom === '') {
            return $fallback;
        }
        return $custom;
    }

    /** 校验自定义模块名宽度（留空有效；非空需至少 2 字，且不超 6 汉字 / 12 英文宽度） */
    public static function checkModuleLabel(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value, 'UTF-8') < 2) {
            return '至少 2 个字符（留空可恢复默认）';
        }
        $width = function_exists('mb_strwidth') ? mb_strwidth($value, 'UTF-8') : strlen($value);
        if ($width > 12) {
            return '最多 6 个汉字或 12 个英文字符（防撑破书脊排版）';
        }
        return null;
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::defaults();
            try {
                foreach (DB::all('SELECT name, value FROM ' . DB::t('settings')) as $row) {
                    self::$cache[$row['name']] = (string) $row['value'];
                }
            } catch (Throwable $e) {
                App::log('读取设置失败：' . $e->getMessage());
            }
        }
        return self::$cache;
    }

    public static function get(string $key, $default = null)
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** 还原数据后重新读取 */
    public static function reload(): void
    {
        self::$cache = null;
    }

    public static function set(string $key, $value): void
    {
        $value = is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        $exists = DB::val('SELECT COUNT(*) FROM ' . DB::t('settings') . ' WHERE name = ?', [$key]);
        if ((int) $exists > 0) {
            DB::update('settings', ['value' => $value], 'name = ?', [$key]);
        } else {
            DB::insert('settings', ['name' => $key, 'value' => $value]);
        }
        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }
}
