<?php
/**
 * 模板渲染
 * 页面模板在 app/views/，布局在 app/views/layouts/，公共片段在 app/views/partials/
 */
final class View
{
    /**
     * @param string $view   例如 front/home
     * @param array  $data   传给模板的变量
     * @param string|null $layout front / admin / install / null（不用布局）
     */
    public static function render(string $view, array $data = [], ?string $layout = 'front'): void
    {
        $content = self::capture($view, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        $data['content'] = $content;
        if ($layout === 'admin') {
            $data['chrome'] = AdminController::layoutData();
        }
        echo self::capture('layouts/' . $layout, $data);
    }

    public static function capture(string $view, array $data = []): string
    {
        $__tpl = SY_ROOT . '/app/views/' . $view . '.php';
        if (!is_file($__tpl)) {
            throw new RuntimeException('模板不存在：' . $view);
        }
        unset($view);
        // 模板变量和内部变量隔离，避免同名变量互相覆盖
        extract($data, EXTR_SKIP);
        unset($data);
        ob_start();
        try {
            include $__tpl;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** @var array 模板片段：页面模板可以往布局里的指定位置塞内容（如弹窗） */
    private static $sections = [];
    /** @var array */
    private static $stack = [];

    public static function start(string $name): void
    {
        self::$stack[] = $name;
        ob_start();
    }

    public static function end(): void
    {
        $name = array_pop(self::$stack);
        self::$sections[$name] = (self::$sections[$name] ?? '') . (string) ob_get_clean();
    }

    public static function section(string $name): string
    {
        return self::$sections[$name] ?? '';
    }

    public static function partial(string $name, array $data = []): void
    {
        echo self::capture('partials/' . $name, $data);
    }

    /** 页面标题：「页面名 - 站点名」/「页面名 · 后台」 */
    public static function title(string $page = '', bool $admin = false): string
    {
        $site = (string) setting('blog_title', '岁月博客');
        if ($admin) {
            return $page . ' · 后台';
        }
        if ($page === '') {
            $seoTitle = trim((string) setting('seo_title', ''));
            return $seoTitle !== '' ? $seoTitle : $site;
        }
        return $page . ' - ' . $site;
    }

    public static function notFound(): void
    {
        http_response_code(404);
        self::render('front/404', ['title' => self::title('页面不存在'), 'active' => '', 'page' => '404', 'meta' => []]);
    }
}
