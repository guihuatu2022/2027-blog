<?php
/**
 * 留言板：最新的留言在最上面，每页 20 封
 */
final class GuestbookController
{
    const PER_PAGE = 20;

    public static function index(): void
    {
        list($thread, $total) = Comment::thread('guestbook', 0);
        $thread = array_reverse($thread);   // 新留言在上，楼层号保持不变
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
        View::render('front/guestbook', [
            'title'  => View::title(module_name('guestbook')),
            'page'   => 'guestbook',
            'active' => 'guestbook',
            'meta'   => FrontController::meta()['guestbook'],
            'thread' => array_slice($thread, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'total'  => $total,
            'pager'  => ['page' => $page, 'pages' => $pages],
        ], 'front');
    }
}
