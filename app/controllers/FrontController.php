<?php
final class FrontController
{
    /** 页面元信息：模板名 => [标题, 侧栏高亮项, 是否有专属样式, 是否有专属脚本(pre/post)] */
    public static function meta(): array
    {
        $meta = require SY_ROOT . '/app/pages.php';
        $map = [
            'posts'      => 'posts',
            'post'       => 'posts',
            'archive'    => 'archive',
            'albums'     => 'albums',
            'album'      => 'albums',
            'drive'      => 'drive',
            'drive-file' => 'drive',
            'guestbook'  => 'guestbook',
            'nav'        => 'nav',
            'todo'       => 'todo',
        ];
        foreach ($map as $pageKey => $modKey) {
            if (isset($meta[$pageKey])) {
                $meta[$pageKey]['title'] = Settings::moduleName($modKey);
            }
        }
        return $meta;
    }

    public static function page(string $name, array $params = []): void
    {
        $meta = self::meta()[$name];
        View::render('front/' . $name, [
            'title'  => View::title($meta['title']),
            'page'   => $name,
            'active' => $meta['active'],
            'meta'   => $meta,
            'params' => $params,
        ], 'front');
    }

    /** 待办：只有博主可编辑；访客能否查看由「todo_public」设置决定 */
    public static function todo(): void
    {
        if (!is_admin() && setting('todo_public', '0') !== '1') {
            View::notFound();
            return;
        }
        self::page('todo');
    }
}
