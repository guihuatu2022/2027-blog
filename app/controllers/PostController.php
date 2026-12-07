<?php
/**
 * 前台：首页、日志列表、日志详情、归档、搜索、加密文章解锁
 */
final class PostController
{
    private static function meta(string $name): array
    {
        return FrontController::meta()[$name];
    }

    public static function home(): void
    {
        View::render('front/home', [
            'title'  => View::title(''),
            'page'   => 'home',
            'active' => 'home',
            'meta'   => self::meta('home'),
            'posts'  => Post::recent(2),
        ], 'front');
    }

    public static function index(array $params = []): void
    {
        $cats = Category::list('post');
        $catSlug = (string) ($params['slug'] ?? '');
        $current = null;
        if ($catSlug === 'uncategorized') {
            $current = ['id' => 0, 'name' => '未分类', 'slug' => 'uncategorized'];
        } else {
            foreach ($cats as $c) {
                if ($c['slug'] === $catSlug) {
                    $current = $c;
                }
            }
        }
        if ($catSlug !== '' && $current === null) {
            View::notFound();
            return;
        }
        list($vw, $vp) = Post::visibleWhere('p');
        $hasUncat = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('posts') . " p WHERE {$vw} AND p.category_id = 0", $vp) > 0;

        $q = trim((string) ($_GET['q'] ?? ''));
        $q = mb_substr($q, 0, 50);
        $tag = trim((string) ($_GET['tag'] ?? ''));
        $tag = mb_substr($tag, 0, 50);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        // 旧版网址打开时跳到新网址
        $keep = http_build_query(array_filter(['q' => $q, 'tag' => $tag, 'page' => $page > 1 ? $page : null]));
        Url::canonical($current ? url('posts.cat', ['slug' => $current['slug']], $keep) : url('posts', [], $keep));
        $result = Post::paginateFront($page, $current !== null ? (int) $current['id'] : null, $q, 5, $tag);

        $pageHeading = $q !== ''
            ? '检索「' . $q . '」'
            : ($tag !== '' ? '标签「' . $tag . '」' : ($current ? $current['name'] : module_name('posts')));

        View::render('front/posts', [
            'title'    => View::title($pageHeading),
            'page'     => 'posts',
            'active'   => 'posts',
            'meta'     => self::meta('posts'),
            'cats'     => $cats,
            'hasUncat' => $hasUncat,
            'current'  => $current,
            'q'        => $q,
            'tag'      => $tag,
            'result'   => $result,
            'groups'   => $result['groups'],
            'counts'   => $result['counts'],
            'volumes'  => $result['volumes'],
        ], 'front');
    }

    public static function show(array $params): void
    {
        $post = Url::findPost($params);
        if (!$post || !Post::canView($post)) {
            View::notFound();
            return;
        }
        // 用旧格式网址访问时，301 跳转到当前规则的网址（对搜索引擎友好）
        Url::canonical(url('post', ['id' => $post['id']] + $post));
        $unlocked = Post::unlocked($post);
        if ($unlocked) {
            Post::addView((int) $post['id']);
        }
        $cat = $post['category_id'] ? Category::find((int) $post['category_id']) : null;
        list($prev, $next) = Post::neighbors($post);
        $prepared = $unlocked ? Post::prepareArticle((string) $post['content_html']) : ['html' => '', 'toc' => [], 'words' => 0, 'minutes' => 0, 'dropcap' => true];

        View::render('front/post', [
            'title'    => View::title($post['title']),
            'page'     => 'post',
            'active'   => 'posts',
            'meta'     => self::meta('post'),
            'post'     => $post,
            'cat'      => $cat,
            'unlocked' => $unlocked,
            'html'     => $prepared['html'],
            'toc'      => $prepared['toc'],
            'words'    => $prepared['words'],
            'minutes'  => $prepared['minutes'],
            'dropcap'  => $prepared['dropcap'],
            'prev'     => $prev,
            'next'     => $next,
        ], 'front');
    }

    public static function archive(): void
    {
        $posts = Post::archive();
        $albums = Album::archive();
        $years = [];
        $yearStats = [];

        foreach ($posts as $r) {
            $dt = Time::local($r['published_at']);
            if (!$dt) {
                continue;
            }
            $y = (int) $dt->format('Y');
            $mon = (int) $dt->format('n');
            $day = (int) $dt->format('j');
            $key = sprintf('%02d-%02d', $mon, $day);
            $r['_type'] = 'post';
            $r['_hour'] = (int) $dt->format('G');
            $r['_time'] = $dt->format('H:i');
            $r['_has_time'] = true;
            $r['_ts'] = $dt->getTimestamp();
            $years[$y][$key]['type'] = 'dated';
            $years[$y][$key]['month'] = $mon;
            $years[$y][$key]['day'] = $day;
            $years[$y][$key]['items'][] = $r;
            if (!isset($yearStats[$y])) {
                $yearStats[$y] = ['posts' => 0, 'albums' => 0];
            }
            $yearStats[$y]['posts']++;
        }

        foreach ($albums as $a) {
            $di = Album::dateInfo($a);
            $y = (int) $di['year'];
            $mon = (int) $di['month'];
            if ($y <= 0 || $mon <= 0) {
                continue;
            }
            $hasDay = !empty($di['has_day']);
            $day = $hasDay ? (int) $di['day'] : 0;
            $key = sprintf('%02d-%02d', $mon, $day);
            $a['_type'] = 'album';
            $a['_hour'] = (int) $di['hour'];
            $a['_time'] = (string) $di['time'];
            $a['_has_time'] = !empty($di['has_time']);
            $a['_ts'] = (int) $di['ts'];
            $years[$y][$key]['type'] = $hasDay ? 'dated' : 'month_only';
            $years[$y][$key]['month'] = $mon;
            $years[$y][$key]['day'] = $day;
            $years[$y][$key]['items'][] = $a;
            if (!isset($yearStats[$y])) {
                $yearStats[$y] = ['posts' => 0, 'albums' => 0];
            }
            $yearStats[$y]['albums']++;
        }

        krsort($years, SORT_NUMERIC);
        foreach ($years as &$days) {
            krsort($days, SORT_STRING);
            foreach ($days as &$grp) {
                if (count($grp['items']) > 1) {
                    usort($grp['items'], static function (array $x, array $y): int {
                        $cmp = ($y['_ts'] ?? 0) <=> ($x['_ts'] ?? 0);
                        return $cmp !== 0 ? $cmp : ((int) ($y['id'] ?? 0) <=> (int) ($x['id'] ?? 0));
                    });
                }
            }
            unset($grp);
        }
        unset($days);

        View::render('front/archive', [
            'title'       => View::title(module_name('archive')),
            'page'        => 'archive',
            'active'      => 'archive',
            'meta'        => self::meta('archive'),
            'years'       => $years,
            'yearStats'   => $yearStats,
            'totalPosts'  => count($posts),
            'totalAlbums' => count($albums),
            'today'       => date('Y-m-d'),
        ], 'front');
    }

    /** 加密文章解锁：校验通过后在会话中记住 */
    public static function unlock(array $params): void
    {
        Api::csrf();
        $post = Post::find((int) $params['id']);
        if (!$post || !Post::canView($post) || $post['visibility'] !== 'password') {
            Api::fail('文章不存在', 404);
        }
        // 复用登录失败计数，防止暴力猜测文章密码
        $ipKey = Access::attemptKey('post');
        $since = gmdate('Y-m-d H:i:s', time() - Auth::LOCK_SECONDS);
        $fails = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('login_attempts') . ' WHERE ip = ? AND created_at > ?', [$ipKey, $since]);
        if ($fails >= 10) {
            Api::fail('尝试次数过多，请 15 分钟后再试', 200);
        }
        if (!Post::unlock($post, (string) ($_POST['password'] ?? ''))) {
            DB::insert('login_attempts', ['ip' => $ipKey, 'created_at' => now()]);
            Api::fail('口令错误，请重新输入', 200);
        }
        DB::delete('login_attempts', 'ip = ?', [$ipKey]);
        Api::ok(['url' => url('post', ['id' => $post['id']])], '启封成功');
    }
}
