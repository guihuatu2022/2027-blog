<?php
/**
 * 接口公共处理：后台接口必须登录且带 CSRF 令牌
 */
final class Api
{
    public static function admin(): void
    {
        if (!Auth::check()) {
            json_out(['ok' => false, 'msg' => '登录已失效，请重新盖印'], 401);
        }
        self::csrf();
    }

    public static function csrf(): void
    {
        if (!Csrf::check()) {
            json_out(['ok' => false, 'msg' => '页面已过期，请刷新后重试'], 419);
        }
    }

    public static function ok(array $data = [], string $msg = '操作成功'): void
    {
        json_out(['ok' => true, 'msg' => $msg] + $data);
    }

    public static function fail(string $msg, int $status = 422): void
    {
        json_out(['ok' => false, 'msg' => $msg], $status);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = $_POST[$key] ?? $default;
        return is_numeric($v) ? (int) $v : $default;
    }

    /** 逗号分隔或数组形式的 id 列表 */
    public static function ids(string $key = 'ids'): array
    {
        $v = $_POST[$key] ?? '';
        $arr = is_array($v) ? $v : explode(',', (string) $v);
        $ids = array_values(array_unique(array_filter(array_map('intval', $arr), function ($x) {
            return $x > 0;
        })));
        return array_slice($ids, 0, 500);
    }

    /** 生成 IN (?,?,?) 占位符 */
    public static function in(array $ids): string
    {
        return implode(',', array_fill(0, max(1, count($ids)), '?'));
    }
}
