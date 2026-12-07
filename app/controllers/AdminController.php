<?php
final class AdminController
{
    /**
     * 后台布局（侧栏等）需要的公共数据，由 View::render 在使用 admin 布局时统一注入，
     * 模板里不再直接写 SQL
     */
    public static function layoutData(): array
    {
        $unread = 0;
        if (Auth::check()) {
            $unread = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('comments') . " WHERE is_read = 0 AND is_admin = 0 AND status <> 'spam'");
        }
        return ['unread' => $unread];
    }

    public static function page(string $name): void
    {
        Auth::requireAdmin();
        $meta = FrontController::meta()[$name];
        View::render($name, [
            'title'  => View::title($meta['title'], true),
            'page'   => $name,
            'active' => $meta['active'],
            'meta'   => $meta,
        ], 'admin');
    }
}
