<?php
/**
 * 存储密钥加密：AccessKey、Token 等写入数据库前用 config.php 里的 app_key 加密
 * 即使数据库泄露，没有 config.php 也解不开
 */
final class Secret
{
    const PREFIX = 'enc:v1:';

    public static function encrypt(string $plain): string
    {
        $k = (string) App::config('app_key', '');
        if ($k === '') {
            throw new RuntimeException('config.php 缺少 app_key');
        }
        return self::encryptWithKey($plain, $k);
    }

    public static function encryptWithKey(string $plain, string $appKey): string
    {
        if ($plain === '') {
            return '';
        }
        if ($appKey === '') {
            throw new RuntimeException('缺少加密密钥 app_key');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', $appKey, true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('密钥加密失败，请检查 openssl 扩展');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $value): string
    {
        $k = (string) App::config('app_key', '');
        if ($k === '') {
            throw new RuntimeException('config.php 缺少 app_key');
        }
        $plain = self::decryptWithKey($value, $k);
        return $plain === null ? '' : $plain;
    }

    /**
     * 使用指定 app_key 解密；密文认证失败返回 null（以区分明文空值 "" 与密钥不匹配）
     */
    public static function decryptWithKey(string $value, string $appKey): ?string
    {
        if ($value === '' || strpos($value, self::PREFIX) !== 0) {
            return $value;
        }
        if ($appKey === '') {
            return null;
        }
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(
            substr($raw, 28),
            'aes-256-gcm',
            hash('sha256', $appKey, true),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16)
        );
        return $plain === false ? null : $plain;
    }
}
