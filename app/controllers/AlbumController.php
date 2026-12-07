<?php
/**
 * 前台相册 + 媒体输出
 */
final class AlbumController
{
    public static function index(array $params = []): void
    {
        $cats = Category::list('album');
        $slug = (string) ($params['slug'] ?? '');
        $current = null;
        foreach ($cats as $c) {
            if ($c['slug'] === $slug) {
                $current = $c;
            }
        }
        if ($slug !== '' && !$current) {
            // /albums/xxx 不是分类时，可能是旧版相册网址，交给相册详情
            if (Album::findBySlug($slug)) {
                redirect(url('album', ['slug' => $slug]), 301);
            }
            View::notFound();
            return;
        }
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $keep = http_build_query(array_filter(['q' => $q, 'page' => $page > 1 ? $page : null]));
        Url::canonical($current ? url('albums.cat', ['slug' => $current['slug']], $keep) : url('albums', [], $keep));
        $result = Album::paginateFront($page, $current ? (int) $current['id'] : null, $q);
        View::render('front/albums', [
            'title'   => View::title($q !== '' ? '检索「' . $q . '」' : ($current ? $current['name'] : module_name('albums'))),
            'page'    => 'albums',
            'active'  => 'albums',
            'meta'    => FrontController::meta()['albums'],
            'cats'    => $cats,
            'current' => $current,
            'q'       => $q,
            'result'  => $result,
            'years'   => $result['years'],
            'volumes' => $result['volumes'],
        ], 'front');
    }

    public static function show(array $p): void
    {
        $a = Url::findAlbum($p);
        if (!$a || !Album::canView($a)) {
            // /album/xxx 不是相册时，可能是旧版分类网址
            if (!empty($p['slug']) && Category::findBySlug('album', (string) $p['slug'])) {
                redirect(url('albums.cat', ['slug' => $p['slug']]), 301);
            }
            View::notFound();
            return;
        }
        Url::canonical(url('album', $a));
        $unlocked = Access::unlocked('album', $a);
        $photos = $unlocked ? Album::photos((int) $a['id']) : [];
        $visibleCount = $unlocked ? count($photos) : Album::visiblePhotoCount((int) $a['id']);
        View::render('front/album', [
            'title' => View::title($a['title']), 'page' => 'album', 'active' => 'albums',
            'meta' => FrontController::meta()['album'], 'album' => $a, 'unlocked' => $unlocked,
            'photos' => $photos, 'visibleCount' => $visibleCount,
            'cat' => $a['category_id'] ? Category::find((int) $a['category_id'], 'album') : null,
        ], 'front');
    }

    public static function unlock(array $p): void
    {
        Api::csrf();
        $a = Album::find((int) $p['id']);
        if (!$a || !Album::canView($a) || $a['visibility'] !== 'password') {
            Api::fail('相册不存在', 404);
        }
        Access::unlock('album', $a, (string) ($_POST['password'] ?? ''));
        Api::ok(['url' => url('album', ['slug' => $a['slug']])], '启封成功');
    }

    /** 照片输出：size=thumb 缩略图 / full 原图；公开相册直接跳转到存储直链，其余由服务器校验后中转 */
    public static function photo(array $p): void
    {
        $photo = DB::one('SELECT * FROM ' . DB::t('photos') . ' WHERE id = ?', [(int) $p['id']]);
        $album = $photo ? Album::photoAccess($photo) : null;
        if (!$photo || !$album) {
            http_response_code(404);
            exit;
        }
        $thumb = (string) $photo['thumb_path'];
        // 旧版本把缩略图放在 .thumbs/ 目录，很多服务器禁止访问点开头的目录，这种情况直接用原图
        $path = ($_GET['size'] ?? 'thumb') === 'full' || $thumb === '' || strpos($thumb, '/.thumbs/') !== false ? $photo['path'] : $thumb;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // 让同一页面的多张图片可以并行加载
        }
        try {
            Storage::serve((int) $photo['storage_id'], (string) $path, $album['visibility'] === 'public', basename((string) $path), true);
        } catch (Throwable $e) {
            App::log('照片输出失败 #' . $photo['id'] . '：' . $e->getMessage());
            http_response_code(502);
            exit;
        }
    }
}
