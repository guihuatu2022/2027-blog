<?php
/**
 * 会话：存放在 data/sessions（避免虚拟主机公共目录被清理或被他人读取）
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $days = (int) (class_exists('Settings', false) && App::installed() ? Settings::get('session_days', 7) : 7);
        $lifetime = $days > 0 ? $days * 86400 : 365 * 86400;

        $dir = SY_DATA . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        ini_set('session.use_strict_mode', '1');

        session_name('SYSESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => App::basePath(),
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
