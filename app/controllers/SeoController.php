<?php
/**
 * 搜索引擎爬虫支持与站点动态印章图标：/robots.txt、/sitemap.xml、/favicon.svg
 */
final class SeoController
{
    /** 方案 A 朱砂阳文印 SVG 图标 */
    public static function favicon(): void
    {
        if (!headers_sent()) {
            header('Content-Type: image/svg+xml; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=' . (!empty($_GET['v']) ? '2592000' : '3600'));
        }
        echo Seo::sealSvg();
    }

    /** 动态 robots.txt */
    public static function robots(): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=3600');
        }
        $prefix = rtrim(App::basePath(), '/');
        $lines = [
            'User-agent: *',
            'Allow: ' . ($prefix === '' ? '/' : $prefix . '/'),
            'Disallow: ' . $prefix . '/admin.php',
            'Disallow: ' . $prefix . '/admin/',
            'Disallow: ' . $prefix . '/install.php',
            'Disallow: ' . $prefix . '/data/',
            'Disallow: ' . $prefix . '/core/',
            'Disallow: ' . $prefix . '/app/',
            'Disallow: ' . $prefix . '/tools/',
            'Disallow: ' . $prefix . '/api/',
            'Disallow: ' . $prefix . '/*?api=',
            'Disallow: ' . $prefix . '/*&api=',
            'Disallow: ' . $prefix . '/cron/',
            'Disallow: ' . $prefix . '/*?s=cron',
            'Disallow: ' . $prefix . '/*?do=unlock',
            'Disallow: ' . $prefix . '/*&do=unlock',
            'Disallow: ' . $prefix . '/post/*/unlock',
            'Disallow: ' . $prefix . '/album/*/unlock',
        ];
        if (setting('todo_public', '0') !== '1') {
            $lines[] = 'Disallow: ' . $prefix . '/todo';
            $lines[] = 'Disallow: ' . $prefix . '/?s=todo';
        }
        $lines[] = '';
        $lines[] = 'Sitemap: ' . Seo::absUrl($prefix . '/sitemap.xml');
        echo implode("\n", $lines) . "\n";
    }

    /** 动态 sitemap.xml（仅包含公开、已发布且未超前的页面与文章/相册） */
    public static function sitemap(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=1800');
        }

        $nowUtc = now();
        $posts = DB::all(
            'SELECT p.id, p.slug, p.published_at, p.updated_at FROM ' . DB::t('posts') . ' p'
            . ' LEFT JOIN ' . DB::t('categories') . ' c ON c.id = p.category_id'
            . " WHERE p.status = 'publish' AND p.visibility = 'public' AND p.published_at IS NOT NULL AND p.published_at <= ?"
            . " AND COALESCE(c.visibility, 'public') = 'public'"
            . ' ORDER BY p.published_at DESC, p.id DESC',
            [$nowUtc]
        );
        $albums = DB::all(
            'SELECT a.id, a.slug, a.updated_at, a.created_at FROM ' . DB::t('albums') . ' a'
            . ' LEFT JOIN ' . DB::t('categories') . ' c ON c.id = a.category_id'
            . " WHERE a.visibility = 'public' AND COALESCE(c.visibility, 'public') = 'public'"
            . ' ORDER BY a.album_date DESC, a.sort ASC, a.id DESC'
        );

        $latestMod = '';
        if ($posts) {
            $latestMod = Seo::isoDate($posts[0]['updated_at'] ?: $posts[0]['published_at']);
        }
        if ($albums) {
            $aMod = Seo::isoDate($albums[0]['updated_at'] ?: $albums[0]['created_at']);
            if ($aMod > $latestMod) {
                $latestMod = $aMod;
            }
        }

        $items = [];
        $seen = [];
        $push = static function (string $relUrl, string $lastmod = '', string $changefreq = '', string $priority = '') use (&$items, &$seen): void {
            $loc = Seo::absUrl($relUrl);
            if (isset($seen[$loc])) {
                return;
            }
            $seen[$loc] = true;
            $items[] = [
                'loc'        => $loc,
                'lastmod'    => $lastmod,
                'changefreq' => $changefreq,
                'priority'   => $priority,
            ];
        };

        // 1. 首页
        $push(url('home'), $latestMod, 'daily', '1.0');

        // 2. 公开栏目页与公开分类页
        $push(url('posts'), $posts ? Seo::isoDate($posts[0]['updated_at'] ?: $posts[0]['published_at']) : '', 'daily', '0.8');
        foreach (Category::list('post') as $c) {
            if (($c['visibility'] ?? 'public') === 'public') {
                $push(url('posts.cat', ['slug' => $c['slug']]), '', 'weekly', '0.7');
            }
        }
        $push(url('albums'), $albums ? Seo::isoDate($albums[0]['updated_at'] ?: $albums[0]['created_at']) : '', 'weekly', '0.8');
        foreach (Category::list('album') as $c) {
            if (($c['visibility'] ?? 'public') === 'public') {
                $push(url('albums.cat', ['slug' => $c['slug']]), '', 'weekly', '0.7');
            }
        }
        $push(url('archive'), $latestMod, 'weekly', '0.7');
        $push(url('drive'), '', 'weekly', '0.6');
        foreach (Category::list('drive') as $c) {
            if (($c['visibility'] ?? 'public') === 'public') {
                $push(url('drive.cat', ['slug' => $c['slug']]), '', 'weekly', '0.5');
            }
        }
        $push(url('nav'), '', 'monthly', '0.6');
        $push(url('guestbook'), '', 'weekly', '0.6');
        if (setting('todo_public', '0') === '1') {
            $push(url('todo'), '', 'daily', '0.5');
        }

        // 3. 已发布且非定时未到期的公开文章
        foreach ($posts as $p) {
            $push(
                url('post', ['id' => $p['id'], 'slug' => $p['slug']]),
                Seo::isoDate($p['updated_at'] ?: $p['published_at']),
                'monthly',
                '0.8'
            );
        }

        // 4. 公开相册
        foreach ($albums as $a) {
            $push(
                url('album', ['slug' => $a['slug']]),
                Seo::isoDate($a['updated_at'] ?: $a['created_at']),
                'monthly',
                '0.7'
            );
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        $x = static function (string $s): string {
            return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        foreach ($items as $it) {
            $row = '  <url><loc>' . $x($it['loc']) . '</loc>';
            if ($it['lastmod'] !== '') {
                $row .= '<lastmod>' . $x($it['lastmod']) . '</lastmod>';
            }
            if ($it['changefreq'] !== '') {
                $row .= '<changefreq>' . $x($it['changefreq']) . '</changefreq>';
            }
            if ($it['priority'] !== '') {
                $row .= '<priority>' . $x($it['priority']) . '</priority>';
            }
            $row .= '</url>';
            $xml[] = $row;
        }
        $xml[] = '</urlset>';
        echo implode("\n", $xml) . "\n";
    }
}
