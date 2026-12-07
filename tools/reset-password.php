<?php
/**
 * 忘记密码时使用：仅限在服务器命令行（CLI）执行
 *   php tools/reset-password.php 新密码
 * （宝塔可在「终端」中执行，重置后会自动作废旧登录会话与记住登录令牌）
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("出于安全考虑，密码重置工具仅允许在服务器命令行（CLI）下执行。\n");
}

define('SY_ROOT', dirname(__DIR__));
require SY_ROOT . '/core/bootstrap.php';

$pass = (string) ($argv[1] ?? '');
if (mb_strlen($pass, 'UTF-8') < 8) {
    exit("用法：php tools/reset-password.php 新密码（至少 8 位）\n");
}
if (!App::installed()) {
    exit("尚未安装\n");
}
App::setConfig(require SY_ROOT . '/config.php');
DB::update('users', [
    'password_hash'  => password_hash($pass, PASSWORD_DEFAULT),
    'remember_token' => null,
    'updated_at'     => now(),
], '1 = 1');
DB::delete('login_attempts', '1 = 1');
foreach (glob(SY_DATA . '/sessions/sess_*') ?: [] as $sf) {
    @unlink($sf);
}
echo "密码已重置，旧登录态已全部作废，请用新密码登录。\n";
