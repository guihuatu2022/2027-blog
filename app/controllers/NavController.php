<?php
/**
 * 常用导航：前台展示 + 后台管理
 * 权限只看分类：public / private（站点不单独设权限，跟随分类）
 */
final class NavController
{
    const ICONS = ['ph-globe-simple', 'ph-book-open', 'ph-newspaper', 'ph-code', 'ph-paint-brush', 'ph-palette', 'ph-pen-nib', 'ph-camera',
        'ph-music-notes', 'ph-film-strip', 'ph-shopping-bag', 'ph-hard-drives', 'ph-key', 'ph-chat-circle', 'ph-envelope', 'ph-map-trifold',
        'ph-graduation-cap', 'ph-briefcase', 'ph-cloud', 'ph-robot', 'ph-text-aa', 'ph-compass', 'ph-feather', 'ph-star'];

    private static function sites(bool $admin): array
    {
        $w = $admin ? '1 = 1' : "COALESCE(c.visibility, 'public') <> 'private'";
        return DB::all('SELECT s.*, c.name AS category_name, c.visibility AS category_visibility FROM ' . DB::t('nav_sites') . ' s LEFT JOIN '
            . DB::t('categories') . ' c ON c.id = s.category_id WHERE ' . $w . ' ORDER BY COALESCE(c.sort, 9999), s.category_id, s.sort, s.id');
    }

    public static function index(): void
    {
        $admin = is_admin();
        $groups = [];
        foreach (Category::list('nav') as $c) {
            if (!$admin && ($c['visibility'] ?? 'public') === 'private') {
                continue;
            }
            $cid = (int) $c['id'];
            $groups[$cid] = [
                'id'      => $cid,
                'slug'    => (string) $c['slug'],
                'name'    => (string) $c['name'],
                'private' => ($c['visibility'] ?? 'public') === 'private',
                'sites'   => [],
            ];
        }
        foreach (self::sites($admin) as $s) {
            $k = (int) $s['category_id'];
            if (!isset($groups[$k])) {
                $k = 0;
                if (!isset($groups[0])) {
                    $groups[0] = [
                        'id'      => 0,
                        'slug'    => 'uncategorized',
                        'name'    => '未分类',
                        'private' => false,
                        'sites'   => [],
                    ];
                }
            }
            $groups[$k]['sites'][] = $s;
        }
        View::render('front/nav', [
            'title' => View::title(module_name('nav')), 'page' => 'nav', 'active' => 'nav',
            'meta' => FrontController::meta()['nav'], 'groups' => $groups,
        ], 'front');
    }

    public static function admin(): void
    {
        Auth::requireAdmin();
        $counts = [];
        foreach (DB::all('SELECT category_id, COUNT(*) AS n FROM ' . DB::t('nav_sites') . ' GROUP BY category_id') as $r) {
            $counts[(int) $r['category_id']] = (int) $r['n'];
        }
        View::render('admin/nav', [
            'title' => View::title('导航管理', true), 'page' => 'admin/nav', 'active' => 'admin/nav',
            'meta' => FrontController::meta()['admin/nav'], 'cats' => Category::list('nav'), 'counts' => $counts,
            'sites' => self::sites(true), 'icons' => self::ICONS,
            'tab' => in_array($_GET['tab'] ?? '', ['site', 'cat'], true) ? $_GET['tab'] : 'site',
        ], 'admin');
    }

    public static function catSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        if ($id && !Category::find($id, 'nav')) {
            Api::fail('分类不存在', 404);
        }
        list($data, $err) = Category::validate('nav', $_POST, $id);
        if ($err) {
            Api::fail($err);
        }
        $vis = ($_POST['visibility'] ?? '') === 'private' ? 'private' : 'public';
        if ($id) {
            Category::update($id, $data + ['visibility' => $vis]);
            Api::ok(['id' => $id], '分类已更新');
        }
        $newId = Category::create('nav', $data);
        DB::update('categories', ['visibility' => $vis], 'id = ?', [$newId]);
        Api::ok(['id' => $newId], '分类已添加');
    }

    public static function catDelete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选分类');
        }
        $in = Api::in($ids);
        DB::tx(function () use ($ids, $in) {
            DB::update('nav_sites', ['category_id' => 0], "category_id IN ({$in})", $ids);
            DB::delete('categories', "type = 'nav' AND id IN ({$in})", $ids);
        });
        Api::ok([], '分类已删除，其下站点变为「未分类」');
    }

    public static function siteSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        $old = $id ? DB::one('SELECT * FROM ' . DB::t('nav_sites') . ' WHERE id = ?', [$id]) : null;
        if ($id && !$old) {
            Api::fail('站点不存在', 404);
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        if ($title === '' || mb_strlen($title) > 50) {
            Api::fail('站点名称为 1–50 字');
        }
        if (!preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $url) || strlen($url) > 500) {
            Api::fail('网址需以 http:// 或 https:// 开头');
        }
        $catId = Api::int('category_id');
        if ($catId && !Category::find($catId, 'nav')) {
            $catId = 0;
        }
        $icon = (string) ($_POST['icon'] ?? '');
        $icon = in_array($icon, self::ICONS, true) ? $icon : 'ph-globe-simple';
        $data = [
            'title' => $title, 'url' => $url, 'category_id' => $catId, 'icon' => $icon,
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 100),
            'sort' => Api::int('sort'), 'visibility' => 'public', 'updated_at' => now(),
        ];
        $hostChanged = !$old || parse_url($old['url'], PHP_URL_HOST) !== parse_url($url, PHP_URL_HOST);
        if (!empty($_POST['refetch']) || $hostChanged) {
            $data['favicon'] = self::fetchFavicon($url);
        }
        if ($old) {
            DB::update('nav_sites', $data, 'id = ?', [$id]);
        } else {
            $data['created_at'] = now();
            $id = DB::insert('nav_sites', $data);
        }
        $got = array_key_exists('favicon', $data) ? ($data['favicon'] ? '，已获取网站图标' : '，未能获取网站图标，使用所选图标') : '';
        Api::ok(['id' => $id], '站点已保存' . $got);
    }

    public static function siteDelete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选站点');
        }
        DB::delete('nav_sites', 'id IN (' . Api::in($ids) . ')', $ids);
        Api::ok([], '已删除 ' . count($ids) . ' 个站点');
    }

    public static function siteMove(): void
    {
        Api::admin();
        $ids = Api::ids();
        $catId = Api::int('category_id');
        if (!$ids) {
            Api::fail('请先勾选站点');
        }
        if ($catId && !Category::find($catId, 'nav')) {
            Api::fail('目标分类不存在');
        }
        DB::update('nav_sites', ['category_id' => $catId, 'updated_at' => now()], 'id IN (' . Api::in($ids) . ')', $ids);
        Api::ok([], '已移动');
    }

    /** 拖拽排序：同一分类内按新顺序重排 */
    public static function siteSort(): void
    {
        Api::admin();
        $ids = Api::ids();
        DB::tx(function () use ($ids) {
            foreach ($ids as $i => $id) {
                DB::update('nav_sites', ['sort' => $i + 1], 'id = ?', [$id]);
            }
        });
        Api::ok([], '顺序已保存');
    }

    /**
     * 抓取网站图标，转成 data: 地址（Base64）存入数据库
     * 访客打开导航页时不需要再去请求第三方网站，国内访问也不会卡
     * 只请求公网地址，拒绝内网 IP，防止被利用探测服务器内网
     */
    public static function fetchFavicon(string $siteUrl): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $parts = parse_url($siteUrl);
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $port = isset($parts['port']) ? (int) $parts['port'] : (($parts['scheme'] ?? 'https') === 'https' ? 443 : 80);
        $pinnedIp = $host !== '' ? Http::resolvePublicIp($host) : null;
        if ($pinnedIp === null) {
            return null;
        }
        $hostHeader = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$host}]" : $host;
        $base = ($parts['scheme'] ?? 'https') . '://' . $hostHeader . (isset($parts['port']) ? ':' . $port : '');
        $candidates = [];
        try {
            $r = Http::request('GET', $base . '/', ['User-Agent' => 'Mozilla/5.0 SuiyueBlog', 'Accept' => 'text/html'], null, 6, null, Http::pinOpt($host, $port, $pinnedIp));
            if ($r['status'] === 200 && preg_match_all('#<link[^>]+>#i', substr($r['body'], 0, 200000), $links)) {
                foreach ($links[0] as $tag) {
                    if (preg_match('#rel=["\']?([^"\'>]*icon[^"\'>]*)#i', $tag) && preg_match('#href=["\']?([^"\'\s>]+)#i', $tag, $h)) {
                        $href = html_entity_decode($h[1]);
                        if (strpos($href, '//') === 0) {
                            $href = ($parts['scheme'] ?? 'https') . ':' . $href;
                        } elseif (!preg_match('#^https?://#i', $href)) {
                            $href = $base . '/' . ltrim($href, '/');
                        }
                        $candidates[] = $href;
                    }
                }
            }
        } catch (Throwable $e) {
            // 首页打不开就直接试 /favicon.ico
        }
        $candidates[] = $base . '/favicon.ico';
        foreach (array_slice(array_unique($candidates), 0, 4) as $u) {
            $up = parse_url($u);
            $h = trim((string) ($up['host'] ?? ''), '[]');
            $uPort = isset($up['port']) ? (int) $up['port'] : (($up['scheme'] ?? 'https') === 'https' ? 443 : 80);
            $uIp = $h !== '' ? Http::resolvePublicIp($h) : null;
            if ($uIp === null) {
                continue;
            }
            try {
                $r = Http::request('GET', $u, ['User-Agent' => 'Mozilla/5.0 SuiyueBlog'], null, 6, null, Http::pinOpt($h, $uPort, $uIp));
            } catch (Throwable $e) {
                continue;
            }
            $body = $r['body'];
            if ($r['status'] !== 200 || strlen($body) < 32 || strlen($body) > 100 * 1024) {
                continue;
            }
            $tmp = StoragePath::tempFile('syico');
            file_put_contents($tmp, $body);
            $mime = Upload::mime($tmp);
            @unlink($tmp);
            if ($mime === 'image/vnd.microsoft.icon' || $mime === 'image/x-icon' || (strpos($mime, 'image/') === 0 && $mime !== 'image/svg+xml')) {
                return 'data:' . $mime . ';base64,' . base64_encode($body);
            }
        }
        return null;
    }
}
