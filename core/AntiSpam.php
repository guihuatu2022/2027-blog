<?php
/**
 * 防垃圾评论
 *  1. 陷阱字段：页面上隐藏的输入框，正常人看不到也不会填，机器人会填
 *  2. 填写时间：表单打开不到 3 秒就提交，判定为机器
 *  3. 频率限制：同一 IP 30 秒内只能发 1 条，1 小时最多 10 条
 *  4. 数学验证码：后台可开关
 *  5. 黑名单：关键词、IP、邮箱（后台设置，每行一个，IP 支持前缀如 192.168.）
 *  6. 链接过多：超过 3 个链接直接进入待审核
 *  7. 审核：后台可设为“所有评论先审核再显示”
 */
final class AntiSpam
{
    /** 打开页面时生成的表单令牌：记录时间，并携带验证码题目 */
    public static function issue(): array
    {
        $t = time();
        $sig = hash_hmac('sha256', (string) $t, self::key());
        $out = ['ts' => $t . '.' . substr($sig, 0, 16), 'question' => ''];
        if (Settings::get('comment_captcha', '0') === '1') {
            $a = random_int(1, 9);
            $b = random_int(1, 9);
            $_SESSION['captcha'] = $a + $b;
            $out['question'] = $a . ' + ' . $b . ' = ?';
        }
        return $out;
    }

    /**
     * 校验提交，返回 [是否通过, 提示语, 应设置的状态]
     * 状态：approved / pending / spam
     */
    public static function check(array $in, string $ip, string $email): array
    {
        if (!empty($in['website'])) {
            return [false, '投递失败', 'spam'];
        }
        $ts = (string) ($in['ts'] ?? '');
        if (!preg_match('/^(\d+)\.([a-f0-9]{16})$/', $ts, $m)
            || !hash_equals(substr(hash_hmac('sha256', $m[1], self::key()), 0, 16), $m[2])) {
            return [false, '页面已过期，请刷新后再写', 'spam'];
        }
        $elapsed = time() - (int) $m[1];
        if ($elapsed < 3) {
            return [false, '写得太快啦，请稍候再寄出', 'spam'];
        }
        if ($elapsed > 86400 * 2) {
            return [false, '页面停留太久已过期，请刷新后再写', 'spam'];
        }
        if (Settings::get('comment_captcha', '0') === '1') {
            $ans = trim((string) ($in['captcha'] ?? ''));
            $ok = isset($_SESSION['captcha']) && $ans !== '' && (int) $ans === (int) $_SESSION['captcha'];
            unset($_SESSION['captcha']);
            if (!$ok) {
                return [false, '验证题答错了', 'spam'];
            }
        }

        $t = DB::t('comments');
        $recent = (int) DB::val("SELECT COUNT(*) FROM {$t} WHERE ip = ? AND is_admin = 0 AND created_at > ?", [$ip, gmdate('Y-m-d H:i:s', time() - 30)]);
        if ($recent > 0) {
            return [false, '寄得太勤了，请 30 秒后再试', 'spam'];
        }
        $hour = (int) DB::val("SELECT COUNT(*) FROM {$t} WHERE ip = ? AND is_admin = 0 AND created_at > ?", [$ip, gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($hour >= 10) {
            return [false, '今天的信寄得够多了，请稍后再来', 'spam'];
        }

        $content = (string) ($in['content'] ?? '');
        foreach (self::lines('comment_block_ips') as $bad) {
            if ($ip === $bad || (substr($bad, -1) === '.' && strpos($ip, $bad) === 0)) {
                return [false, '投递失败', 'spam'];
            }
        }
        if ($email !== '') {
            foreach (self::lines('comment_block_emails') as $bad) {
                if (strcasecmp($email, $bad) === 0 || ($bad[0] === '@' && stripos($email, $bad) !== false)) {
                    return [false, '投递失败', 'spam'];
                }
            }
        }
        $status = Settings::get('comment_moderation', '0') === '1' ? 'pending' : 'approved';
        foreach (self::lines('comment_block_words') as $word) {
            if (mb_stripos($content . ' ' . ($in['author'] ?? ''), $word) !== false) {
                $status = 'pending';
                break;
            }
        }
        if (preg_match_all('#https?://#i', $content) > 3) {
            $status = 'pending';
        }
        return [true, '', $status];
    }

    private static function lines(string $key): array
    {
        $raw = (string) Settings::get($key, '');
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $raw)), 'strlen'));
    }

    private static function key(): string
    {
        return (string) App::config('app_key', 'suiyue');
    }
}
