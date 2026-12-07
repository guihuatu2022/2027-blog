<?php
/**
 * 网址（方案 C：简洁参数式，不需要伪静态，任何服务器都能用）
 *
 * 前台入口 index.php（网址里省略不写）
 *   /                       首页
 *   /?s=posts               日志列表        &cat=essay 分类   &q=关键词  &page=2
 *   /?p=12                  日志详情
 *   /?s=archive             文章归档
 *   /?s=albums              相册列表        &cat=travel
 *   /?a=summer-trip         相册详情
 *   /?s=drive               网盘
 *   /?f=35                  文件详情        &dl=1 下载
 *   /?s=guestbook /?s=nav /?s=todo
 *   /?photo=8&size=thumb    照片            /?att=5 文章附件
 *   /?api=comment           前台接口（评论、登录）
 *
 * 后台入口 admin.php
 *   /admin.php              仪表盘
 *   /admin.php?m=posts      各版块（posts / post-edit / albums / drive / comments / nav / settings）
 *   /admin.php?api=post.save 后台接口
 *
 * 程序内部仍使用 /posts、/post/12 这样的“内部路径”做路由，
 * 本类负责：内部路径 ⇄ 参数网址 的互相转换。
 * 旧版网址（?r=/albums、/index.php/albums）依然能打开，并自动 301 跳到新网址。
 */
final class Url
{
    /**
     * 伪静态网址（系统设置 → 基础设置 → 网址格式 开启后使用）
     * 路由名 => 伪静态写法；没列出的（后台、接口、图片附件）始终用参数网址
     */
    const PRETTY = [
        'posts'          => '/posts',
        'posts.cat'      => '/posts/{slug}',
        'post'           => '/post/{id}.html',
        'archive'        => '/archive',
        'albums'         => '/albums',
        'albums.cat'     => '/albums/{slug}',
        'album'          => '/album/{slug}.html',
        'drive'          => '/drive',
        'drive.cat'      => '/drive/{slug}',
        'drive-file'     => '/file/{id}.html',
        'drive.download' => '/file/{id}/download',
        'drive.lyrics'   => '/file/{id}/lyrics',
        'drive.preview'  => '/file/{id}/preview',
        'guestbook'      => '/guestbook',
        'nav'            => '/nav',
        'todo'           => '/todo',
    ];
    /** 可以把 &page=N 写进路径的列表页（/posts/page/2） */
    const PAGED = ['posts', 'posts.cat', 'albums', 'albums.cat', 'drive', 'drive.cat', 'guestbook'];

    public static function rewrite(): bool
    {
        return (string) Settings::get('url_rewrite', '0') === '1';
    }

    /** 前台：路由名 => [固定参数, 变量参数（占位符 => 网址参数名）] */
    const FRONT = [
        'home'             => [[], []],
        'posts'            => [['s' => 'posts'], []],
        'posts.cat'        => [['s' => 'posts'], ['slug' => 'cat']],
        'post'             => [[], ['id' => 'p']],
        'post.unlock'      => [['do' => 'unlock'], ['id' => 'p']],
        'archive'          => [['s' => 'archive'], []],
        'albums'           => [['s' => 'albums'], []],
        'albums.cat'       => [['s' => 'albums'], ['slug' => 'cat']],
        'album'            => [[], ['slug' => 'a']],
        'album.unlock'     => [['do' => 'unlock'], ['id' => 'a']],
        'drive'            => [['s' => 'drive'], []],
        'drive.cat'        => [['s' => 'drive'], ['slug' => 'cat']],
        'drive-file'       => [[], ['id' => 'f']],
        'drive.download'   => [['dl' => '1'], ['id' => 'f']],
        'drive.lyrics'     => [['do' => 'lyrics'], ['id' => 'f']],
        'drive.preview'    => [['do' => 'preview'], ['id' => 'f']],
        'media.photo'      => [[], ['id' => 'photo']],
        'media.attachment' => [[], ['id' => 'att']],
        'guestbook'        => [['s' => 'guestbook'], []],
        'nav'              => [['s' => 'nav'], []],
        'todo'             => [['s' => 'todo'], []],
        'favicon'          => [['s' => 'favicon'], []],
        'robots'           => [['s' => 'robots'], []],
        'sitemap'          => [['s' => 'sitemap'], []],
        'cron.backup'      => [['s' => 'cron'], []],
        'api.comment'      => [['api' => 'comment'], []],
        'api.login'        => [['api' => 'login'], []],
        'api.logout'       => [['api' => 'logout'], []],
    ];

    /** 出现这些参数却对不上任何页面 → 404（而不是悄悄显示首页） */
    const FRONT_KEYS = ['s', 'p', 'a', 'f', 'photo', 'att', 'api'];
    const ADMIN_KEYS = ['m', 'api'];

    /** 当前入口：index / admin */
    public static function entry(): string
    {
        return defined('SY_ENTRY') && SY_ENTRY === 'admin' ? 'admin' : 'index';
    }

    /** 某个路由名对应的 [入口, 固定参数, 变量参数] */
    public static function spec(string $name): ?array
    {
        if (isset(self::FRONT[$name])) {
            return ['index', self::FRONT[$name][0], self::FRONT[$name][1]];
        }
        if ($name === 'admin/dashboard') {
            return ['admin', [], []];
        }
        if (strpos($name, 'admin/') === 0) {
            return ['admin', ['m' => substr($name, 6)], []];
        }
        if ($name === 'backup.download') {
            return ['admin', ['m' => 'backup', 'do' => 'download'], ['id' => 'id']];
        }
        if (strpos($name, 'api.') === 0) {
            return ['admin', ['api' => substr($name, 4)], []];
        }
        return null;
    }

    /** 生成网址 */
    public static function to(string $name, array $params = [], string $query = ''): string
    {
        if (isset(self::PRETTY[$name]) && self::rewrite()) {
            return self::pretty($name, $params, $query);
        }
        $spec = self::spec($name);
        if ($spec === null) {
            $spec = ['index', [], []];
        }
        list($entry, $fixed, $vars) = $spec;
        $q = $fixed;
        foreach ($vars as $ph => $key) {
            $q[$key] = (string) ($params[$ph] ?? '');
        }
        // 变量参数放前面更好读：/?p=12&do=unlock
        $q = array_merge(array_intersect_key($q, array_flip(array_values($vars))), $q);
        $base = App::basePath();
        $url = $entry === 'admin' ? $base . 'admin.php' : $base;
        $qs = http_build_query($q, '', '&', PHP_QUERY_RFC3986);
        if ($query !== '') {
            $qs .= ($qs === '' ? '' : '&') . $query;
        }
        return $qs === '' ? $url : $url . '?' . $qs;
    }

    /** 伪静态网址：/post/12.html、/posts/essay/page/2 */
    private static function pretty(string $name, array $params, string $query): string
    {
        if (in_array($name, ['drive.download', 'drive.lyrics', 'drive.preview'], true)) {
            $query = preg_replace('/(^|&)(dl=1|do=(lyrics|preview))(&|$)/', '$1', $query);
            $query = trim($query, '&');
        }
        $path = preg_replace_callback('#\{(\w+)\}#', function ($m) use ($params) {
            $v = (string) ($params[$m[1]] ?? ($m[1] === 'id' ? ($params['slug'] ?? '') : ($params['id'] ?? '')));
            return rawurlencode($v);
        }, self::PRETTY[$name]);
        parse_str($query, $q);
        if (in_array($name, self::PAGED, true) && isset($q['page']) && (int) $q['page'] > 1) {
            $path .= '/page/' . (int) $q['page'];
            unset($q['page']);
        }
        $url = rtrim(App::basePath(), '/') . $path;
        $qs = http_build_query($q, '', '&', PHP_QUERY_RFC3986);
        return $qs === '' ? $url : $url . '?' . $qs;
    }

    /** GET 表单用：表单 action 和隐藏字段（浏览器提交 GET 表单时会丢掉 action 里的参数） */
    public static function formAction(string $name, array $params = []): string
    {
        if (isset(self::PRETTY[$name]) && self::rewrite()) {
            return self::pretty($name, $params, '');
        }
        $spec = self::spec($name);
        return App::basePath() . (($spec[0] ?? 'index') === 'admin' ? 'admin.php' : '');
    }

    public static function formFields(string $name, array $params = []): string
    {
        if (isset(self::PRETTY[$name]) && self::rewrite()) {
            return '';
        }
        $spec = self::spec($name);
        if (!$spec) {
            return '';
        }
        $q = $spec[1];
        foreach ($spec[2] as $ph => $key) {
            $q[$key] = (string) ($params[$ph] ?? '');
        }
        $html = '';
        foreach ($q as $k => $v) {
            $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
        return $html;
    }

    /* ================= 解析当前请求 ================= */

    /** @var bool 本次是否用旧格式网址访问 */
    private static $legacy = false;

    /** 把当前请求换算成内部路径（需要在路由注册之后调用） */
    public static function path(): string
    {
        // 1) 旧版 ?r=/albums
        if (isset($_GET['r']) && is_string($_GET['r']) && $_GET['r'] !== '') {
            self::$legacy = true;
            return '/' . trim($_GET['r'], '/');
        }
        // 2) 伪静态 /posts、/post/12.html（以及旧版 /index.php/albums）
        $rest = self::uriRest();
        if ($rest !== '') {
            if (in_array($rest, ['sy-rewrite-test', 'favicon.svg', 'robots.txt', 'sitemap.xml'], true)) {
                return '/' . $rest;
            }
            // 路径里的翻页：/posts/page/2 → page=2
            if (preg_match('#^(.*)/page/(\d+)$#', $rest, $m)) {
                $rest = $m[1];
                $_GET['page'] = $m[2];
            }
            // 伪静态写法 → 内部路径
            if (preg_match('#^file/(\d+)\.html$#', $rest, $m)) {
                $rest = 'drive/' . $m[1];
            } elseif (preg_match('#^file/(\d+)/download$#', $rest, $m)) {
                $rest = 'drive/' . $m[1] . '/download';
            } elseif (preg_match('#^file/(\d+)/(lyrics|preview)$#', $rest, $m)) {
                $rest = 'drive/' . $m[1] . '/' . $m[2];
            }
            $rest = preg_replace('/\.html$/', '', $rest);
            // 当前没开伪静态、或者用的是旧版 /index.php/xxx 写法 → 视为旧网址，内容页会跳到正确网址
            self::$legacy = !self::rewrite() || strpos(self::uriPath(), 'index.php') !== false;
            return '/' . $rest;
        }
        // 已开启伪静态时，参数网址的内容页也会跳转到伪静态网址
        if (self::rewrite() && self::entry() === 'index') {
            self::$legacy = true;
        }
        // 3) 新版参数网址
        $entry = self::entry();
        $best = null;
        $bestScore = -1;
        foreach (Router::names() as $name => $pattern) {
            $spec = self::spec($name);
            if (!$spec || $spec[0] !== $entry) {
                continue;
            }
            list(, $fixed, $vars) = $spec;
            $ok = true;
            foreach ($fixed as $k => $v) {
                if (!isset($_GET[$k]) || (string) $_GET[$k] !== (string) $v) {
                    $ok = false;
                    break;
                }
            }
            foreach ($vars as $key) {
                if (!isset($_GET[$key]) || !is_string($_GET[$key]) || $_GET[$key] === '') {
                    $ok = false;
                    break;
                }
            }
            if (!$ok) {
                continue;
            }
            $score = count($fixed) + count($vars);
            if ($score > $bestScore) {
                $best = [$pattern, $vars];
                $bestScore = $score;
            }
        }
        if ($best === null || ($bestScore === 0 && self::hasKeys($entry))) {
            return '/__not-found__';
        }
        list($pattern, $vars) = $best;
        // 占位符名和参数名不一定相同（如 /post/{slug} 对应 ?p=），对不上时用该网址唯一的变量参数
        return preg_replace_callback('#\{(\w+)\}#', function ($m) use ($vars) {
            $key = $vars[$m[1]] ?? (reset($vars) ?: '');
            return str_replace('/', '', (string) ($_GET[$key] ?? ''));
        }, $pattern);
    }

    private static function hasKeys(string $entry): bool
    {
        foreach ($entry === 'admin' ? self::ADMIN_KEYS : self::FRONT_KEYS as $k) {
            if (isset($_GET[$k])) {
                return true;
            }
        }
        return false;
    }

    private static function uriPath(): string
    {
        return rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    }

    /** 网址中入口文件之后的路径部分（参数网址里为空） */
    private static function uriRest(): string
    {
        $uri = self::uriPath();
        $base = App::basePath();
        if (strpos($uri, $base) === 0) {
            $uri = substr($uri, strlen($base));
        } else {
            return '';
        }
        foreach (['index.php', 'admin.php'] as $f) {
            if (strpos($uri, $f) === 0) {
                $uri = substr($uri, strlen($f));
                break;
            }
        }
        return trim($uri, '/');
    }

    /** 旧网址访问内容页时，301 跳到新网址（已分享出去的旧链接不会失效） */
    public static function canonical(string $url): void
    {
        if (!self::$legacy || Request::method() !== 'GET') {
            return;
        }
        // 目标网址和当前网址的路径一样就不跳（防止来回跳）
        if (rawurldecode((string) parse_url($url, PHP_URL_PATH)) === self::uriPath() && !isset($_GET['r']) && !self::rewrite()) {
            return;
        }
        $keep = $_GET;
        unset($keep['r'], $keep['page']);
        foreach (['s', 'p', 'a', 'f', 'cat', 'dl'] as $k) {
            unset($keep[$k]);
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $has);
        $keep = array_diff_key($keep, $has);
        redirect($url . ($keep ? (strpos($url, '?') === false ? '?' : '&') . http_build_query($keep) : ''), 301);
    }

    /* ================= 伪静态检测 ================= */

    /** 访问 /sy-rewrite-test，能拿到 sy-rewrite-ok 说明伪静态规则已生效 */
    public static function probe(): array
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        if (!preg_match('/^(?:\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::\d{1,5})?$/i', $host)) {
            $host = 'localhost';
        }
        $isHttps = Request::isHttps();
        $u = ($isHttps ? 'https' : 'http') . '://' . $host . App::basePath() . 'sy-rewrite-test';
        if (!function_exists('curl_init')) {
            return [null, '服务器没有 curl 扩展，无法自动检测。请先配置伪静态并手动打开 ' . $u . '，看到 sy-rewrite-ok 即表示已生效'];
        }
        $run = static function (string $target): array {
            $ch = curl_init($target);
            $opts = Http::protoOpts() + [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_FOLLOWLOCATION => false,
            ];
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            return [$body, $code, $err];
        };

        list($body, $code, $err) = $run($u);
        if ($body === false && !$isHttps) {
            list($body2, $code2, $err2) = $run('https://' . $host . App::basePath() . 'sy-rewrite-test');
            if ($body2 !== false) {
                $body = $body2;
                $code = $code2;
                $err = $err2;
            }
        }
        if ($body === false) {
            return [null, '自动检测失败（' . $err . '）。请手动打开 ' . $u . '，看到 sy-rewrite-ok 即表示已生效'];
        }
        if (trim((string) $body) === 'sy-rewrite-ok') {
            return [true, '检测通过：伪静态已生效'];
        }
        if ($code === 404 || $code === 405) {
            return [false, '检测未通过：访问 ' . $u . ' 返回 HTTP ' . $code . '，说明 Nginx / Apache 伪静态规则尚未生效。请先在服务器配置规则并重载后再开启（见下方「服务器伪静态设置参考」）。'];
        }
        return [null, '自动检测返回 HTTP ' . $code . '（可能受 CDN/防火墙或反代影响），请手动打开 ' . $u . '，确认显示 sy-rewrite-ok 后再强行开启'];
    }

    /* ================= 内容查找 ================= */

    public static function findPost(array $params): ?array
    {
        $id = (string) ($params['id'] ?? ($params['slug'] ?? ''));
        if ($id === '') {
            return null;
        }
        if (ctype_digit($id)) {
            return Post::find((int) $id);
        }
        return DB::one('SELECT * FROM ' . DB::t('posts') . ' WHERE slug = ?', [$id]);
    }

    public static function findAlbum(array $params): ?array
    {
        $slug = (string) ($params['slug'] ?? ($params['id'] ?? ''));
        if ($slug === '') {
            return null;
        }
        $a = Album::findBySlug($slug);
        if (!$a && ctype_digit($slug)) {
            $a = Album::find((int) $slug);
        }
        return $a;
    }
}
