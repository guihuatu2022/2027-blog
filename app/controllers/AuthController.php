<?php
final class AuthController
{
    public static function login(): void
    {
        if (!Csrf::check()) {
            json_out(['ok' => false, 'msg' => '页面已过期，请刷新后重试'], 419);
        }
        $turnstileOn = Auth::turnstileActive();
        if ($turnstileOn) {
            $token = (string) ($_POST['turnstile_token'] ?? ($_POST['cf-turnstile-response'] ?? ''));
            $cf = Auth::verifyTurnstile($token);
            if (!$cf['ok']) {
                json_out(['ok' => false, 'msg' => $cf['msg'], 'turnstile_reset' => true, 'csrf' => Csrf::token()], 400);
            }
        }
        $res = Auth::attempt(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''));
        $extra = ['csrf' => Csrf::token()];
        if (!$res['ok'] && $turnstileOn) {
            $extra['turnstile_reset'] = true;
        }
        json_out($res + $extra, $res['ok'] ? 200 : 401);
    }

    public static function logout(): void
    {
        if (!Csrf::check()) {
            json_out(['ok' => false, 'msg' => '页面已过期，请刷新后重试'], 419);
        }
        Auth::logout();
        json_out(['ok' => true, 'msg' => '已收起私印', 'csrf' => Csrf::token()]);
    }
}
