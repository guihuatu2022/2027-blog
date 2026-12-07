<?php
final class DashboardController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $v = function (string $sql, array $p = []) { return (int) DB::val($sql, $p); };
        $P = DB::t('posts');
        $C = DB::t('comments');
        $monthStart = Time::toUtc(date('Y-m-01 00:00'));
        $stats = [
            'posts'       => $v("SELECT COUNT(*) FROM {$P}"),
            'posts_month' => $v("SELECT COUNT(*) FROM {$P} WHERE created_at >= ?", [$monthStart]),
            'drafts'      => $v("SELECT COUNT(*) FROM {$P} WHERE status = 'draft'"),
            'pinned'      => $v("SELECT COUNT(*) FROM {$P} WHERE is_pinned = 1"),
            'views'       => $v("SELECT COALESCE(SUM(views),0) FROM {$P}"),
            'albums'      => $v('SELECT COUNT(*) FROM ' . DB::t('albums')),
            'photos'      => $v('SELECT COUNT(*) FROM ' . DB::t('photos')),
            'album_priv'  => $v('SELECT COUNT(*) FROM ' . DB::t('albums') . " WHERE visibility = 'private'"),
            'album_enc'   => $v('SELECT COUNT(*) FROM ' . DB::t('albums') . " WHERE visibility = 'password'"),
            'files'       => $v('SELECT COUNT(*) FROM ' . DB::t('drive_files')),
            'file_size'   => $v('SELECT COALESCE(SUM(size),0) FROM ' . DB::t('drive_files')),
            'downloads'   => $v('SELECT COALESCE(SUM(downloads),0) FROM ' . DB::t('drive_files')),
            'drive_cats'  => $v('SELECT COUNT(*) FROM ' . DB::t('categories') . " WHERE type = 'drive'"),
            'unread'      => $v("SELECT COUNT(*) FROM {$C} WHERE is_read = 0 AND is_admin = 0 AND status <> 'spam'"),
            'review'      => $v("SELECT COUNT(*) FROM {$C} WHERE status = 'pending'"),
            'msgs'        => $v("SELECT COUNT(*) FROM {$C} WHERE target_type = 'guestbook' AND parent_id = 0 AND is_admin = 0 AND status <> 'spam'"),
            'cmts'        => $v("SELECT COUNT(*) FROM {$C} WHERE target_type <> 'guestbook' AND parent_id = 0 AND is_admin = 0 AND status <> 'spam'"),
            'todo'          => ($todoSt = Todo::stats())['todo'],
            'todo_done'     => $todoSt['todo_done'],
            'todo_pending'  => $todoSt['todo_pending'],
            'todo_overdue'  => $todoSt['todo_overdue'],
            'todo_due_soon' => $todoSt['todo_due_soon'],
            'todo_stale'    => $todoSt['todo_stale'],
        ];
        $storages = [];
        $total = 0;
        foreach (Storage::all() as $st) {
            $u = Storage::usage((int) $st['id']);
            $total += $u;
            $storages[] = $st + ['usage' => $u];
        }
        View::render('admin/dashboard', [
            'title' => View::title('管理仪表盘', true), 'page' => 'admin/dashboard', 'active' => 'admin/dashboard',
            'meta' => FrontController::meta()['admin/dashboard'], 'st' => $stats, 'storages' => $storages, 'usage' => $total,
            'recent' => DB::all("SELECT p.id, p.title, p.status, p.published_at, c.name AS category_name FROM {$P} p LEFT JOIN " . DB::t('categories') . ' c ON c.id = p.category_id ORDER BY p.updated_at DESC LIMIT 4'),
            'comments' => DB::all("SELECT * FROM {$C} WHERE is_admin = 0 AND status <> 'spam' ORDER BY created_at DESC LIMIT 4"),
            'env' => ['php' => PHP_VERSION, 'db' => DB::driver(), 'version' => SY_VERSION, 'gd' => extension_loaded('gd') || extension_loaded('imagick'), 'exif' => function_exists('exif_read_data'), 'curl' => function_exists('curl_init'), 'upload' => Storage::human(Upload::maxBytes())],
            'lastBackup' => ['at' => (string) setting('backup_last_at', ''), 'msg' => (string) setting('backup_last_msg', '')],
        ], 'admin');
    }
}
