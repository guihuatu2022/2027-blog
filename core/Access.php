<?php
/**
 * 加密内容的解锁状态（相册、网盘文件共用；文章沿用 Post 里的逻辑）
 * 解锁结果存在会话里，密码改了以后旧的解锁自动失效
 */
final class Access
{
    public static function key(string $type, array $row): string
    {
        return $type . ':' . $row['id'] . ':' . substr(hash('sha256', (string) ($row['password_hash'] ?? '')), 0, 12);
    }

    public static function unlocked(string $type, array $row): bool
    {
        if (($row['visibility'] ?? '') !== 'password' || is_admin()) {
            return true;
        }
        return !empty($_SESSION['unlocked'][self::key($type, $row)]);
    }

    /** 生成带作用域的限流键，截断基础 IP 长度以防止拼接后超出列宽 */
    public static function attemptKey(string $scope, ?string $ip = null): string
    {
        $rawIp = $ip !== null ? $ip : Request::ip();
        $cleanScope = substr(preg_replace('/[^a-z0-9_-]/i', '', $scope), 0, 12);
        $suffix = $cleanScope !== '' ? '#' . $cleanScope : '';
        $maxIpLen = max(1, 64 - strlen($suffix));
        return substr($rawIp, 0, $maxIpLen) . $suffix;
    }

    /** 校验口令（带防暴力猜测），成功则清理失败计数并记住解锁状态 */
    public static function unlock(string $type, array $row, string $password): void
    {
        $ipKey = self::attemptKey($type);
        $since = gmdate('Y-m-d H:i:s', time() - Auth::LOCK_SECONDS);
        $fails = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('login_attempts') . ' WHERE ip = ? AND created_at > ?', [$ipKey, $since]);
        if ($fails >= 10) {
            Api::fail('尝试次数过多，请 15 分钟后再试', 200);
        }
        if ($password === '' || empty($row['password_hash']) || !password_verify($password, (string) $row['password_hash'])) {
            DB::insert('login_attempts', ['ip' => $ipKey, 'created_at' => now()]);
            Api::fail('口令错误，请重新输入', 200);
        }
        DB::delete('login_attempts', 'ip = ?', [$ipKey]);
        $_SESSION['unlocked'][self::key($type, $row)] = true;
    }

    /** 后台表单里的权限字段 → [visibility, password_hash] */
    public static function fromForm(?array $old, int $minLen = 4): array
    {
        $vis = (string) ($_POST['visibility'] ?? 'public');
        $vis = in_array($vis, ['public', 'password', 'private'], true) ? $vis : 'public';
        $pw = (string) ($_POST['password'] ?? '');
        $hash = $old['password_hash'] ?? null;
        if ($vis === 'password') {
            if ($pw !== '') {
                if (mb_strlen($pw) < $minLen) {
                    Api::fail('密码至少 ' . $minLen . ' 位');
                }
                $hash = password_hash($pw, PASSWORD_DEFAULT);
            } elseif (!$hash) {
                Api::fail('加密需要设置密码');
            }
        } else {
            $hash = null;
        }
        return [$vis, $hash];
    }
}
