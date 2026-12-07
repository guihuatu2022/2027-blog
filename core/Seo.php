<?php
/**
 * 站点印章图标与搜索引擎收录基础支持（SEO Meta / Canonical / Open Graph / Robots / Sitemap）
 */
final class Seo
{
    const DEFAULT_SEAL = '岁';

    /** 读取单字朱砂印章文字，留空兜底默认字 */
    public static function sealChar(): string
    {
        $raw = trim((string) setting('site_seal_text', ''));
        if ($raw === '') {
            return self::DEFAULT_SEAL;
        }
        return function_exists('mb_substr') ? mb_substr($raw, 0, 1, 'UTF-8') : substr($raw, 0, 1);
    }

    /** 方案 A 朱砂阳文印 SVG（带单字动态版本参数防缓存） */
    public static function faviconUrl(): string
    {
        $ver = substr(md5(SY_VERSION . ':' . self::sealChar()), 0, 8);
        return url('favicon', [], 'v=' . $ver);
    }

    /** 生成方案 A 朱砂阳文印 SVG 源码 */
    public static function sealSvg(?string $char = null): string
    {
        $c = $char !== null ? trim($char) : self::sealChar();
        if ($c === '') {
            $c = self::DEFAULT_SEAL;
        } else {
            $c = function_exists('mb_substr') ? mb_substr($c, 0, 1, 'UTF-8') : substr($c, 0, 1);
        }
        $esc = htmlspecialchars($c, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">' . "\n"
            . '  <rect x="2" y="2" width="60" height="60" rx="10" fill="#8b3a3a"/>' . "\n"
            . '  <rect x="7" y="7" width="50" height="50" rx="6" fill="none" stroke="#f7f1e3" stroke-width="2" stroke-opacity="0.92"/>' . "\n"
            . '  <text x="32" y="33" text-anchor="middle" dominant-baseline="central" fill="#f7f1e3"'
            . ' font-family="\'Noto Serif SC\', \'Songti SC\', \'STSong\', \'SimSun\', \'LXGW WenKai Screen\', \'STKaiti\', \'KaiTi\', serif"'
            . ' font-size="34" font-weight="700">' . $esc . '</text>' . "\n"
            . '</svg>' . "\n";
    }

    /** 当前协议 + 主机来源（过滤非法字符，防 Host 头注入） */
    public static function origin(): string
    {
        $scheme = Request::isHttps() ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $host);
        if ($host === '') {
            $host = 'localhost';
        }
        return $scheme . '://' . $host;
    }

    /** 将站内路径转成完整绝对 URL */
    public static function absUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $base = rtrim(self::origin(), '/');
        if ($path === '' || $path[0] !== '/') {
            return $base . App::basePath() . ltrim($path, '/');
        }
        return $base . $path;
    }

    /** 将数据库 UTC 时间格式化为当前站点时区的 W3C / ISO-8601 日期时间 */
    public static function isoDate(?string $utc): string
    {
        $dt = Time::local($utc);
        return $dt ? $dt->format('c') : '';
    }

    /** 整理单行干净的 Meta 描述文本 */
    public static function cleanDesc(string $text, int $maxLen = 160): string
    {
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));
        if ($plain === '') {
            return '';
        }
        if (mb_strlen($plain, 'UTF-8') > $maxLen) {
            return rtrim(mb_substr($plain, 0, $maxLen - 1, 'UTF-8')) . '…';
        }
        return $plain;
    }

    /** 计算 <head> 所需的完整 Meta 数据 */
    public static function headMeta(array $vars): array
    {
        $isAdmin = !empty($vars['isAdminLayout']);
        $page = (string) ($vars['page'] ?? '');
        $title = (string) ($vars['title'] ?? '');
        $siteName = trim((string) setting('blog_title', '岁月博客'));
        $siteDesc = self::cleanDesc((string) setting('seo_description', ''));
        if ($siteDesc === '') {
            $siteDesc = self::cleanDesc((string) setting('subtitle', '')) ?: $siteName;
        }
        $keywords = trim((string) setting('seo_keywords', ''));

        if ($isAdmin) {
            return [
                'noindex'     => true,
                'description' => '',
                'keywords'    => '',
                'canonical'   => '',
                'og'          => [],
            ];
        }

        $q = trim((string) ($vars['q'] ?? ''));
        $tag = trim((string) ($vars['tag'] ?? ''));
        $todoPrivate = ($page === 'todo' && setting('todo_public', '0') !== '1');
        $noindex = ($page === '404' || $todoPrivate || $q !== '');
        $desc = $siteDesc;
        $ogType = 'website';
        $ogImage = '';
        $canonical = '';

        if (!empty($vars['canonical']) && is_string($vars['canonical'])) {
            $canonical = self::absUrl($vars['canonical']);
        } else {
            switch ($page) {
                case 'home':
                    $canonical = self::absUrl(url('home'));
                    break;
                case 'posts':
                    $cur = $vars['current'] ?? null;
                    $pNum = max(1, (int) ($vars['result']['page'] ?? 1));
                    $keep = http_build_query(array_filter(['tag' => $tag, 'page' => $pNum > 1 ? $pNum : null]));
                    $canonical = self::absUrl($cur ? url('posts.cat', ['slug' => $cur['slug']], $keep) : url('posts', [], $keep));
                    if ($tag !== '') {
                        $desc = self::cleanDesc('标签「' . $tag . '」下的' . module_name('posts') . ' - ' . $siteDesc);
                    } elseif ($cur && !empty($cur['name'])) {
                        $desc = self::cleanDesc('「' . $cur['name'] . '」分类文章列表 - ' . $siteDesc);
                    }
                    break;
                case 'post':
                    $post = $vars['post'] ?? null;
                    if (is_array($post)) {
                        $canonical = self::absUrl(url('post', ['id' => $post['id']] + $post));
                        if (($post['visibility'] ?? '') !== 'public') {
                            $noindex = true;
                            $desc = '此文章受密码保护';
                        } else {
                            $ogType = 'article';
                            $postDesc = self::cleanDesc((string) ($post['excerpt'] ?: $post['content_html']));
                            if ($postDesc !== '') {
                                $desc = $postDesc;
                            }
                            $postTags = Post::parseTags((string) ($post['tags'] ?? ''));
                            if ($postTags) {
                                $keywords = implode(',', array_unique(array_merge($postTags, $keywords !== '' ? array_map('trim', explode(',', $keywords)) : [])));
                            }
                            if (!empty($post['cover'])) {
                                $ogImage = self::absUrl((string) $post['cover']);
                            }
                        }
                    }
                    break;
                case 'archive':
                    $canonical = self::absUrl(url('archive'));
                    break;
                case 'albums':
                    $cur = $vars['current'] ?? null;
                    $pNum = max(1, (int) ($vars['result']['page'] ?? 1));
                    $keep = $pNum > 1 ? 'page=' . $pNum : '';
                    $canonical = self::absUrl($cur ? url('albums.cat', ['slug' => $cur['slug']], $keep) : url('albums', [], $keep));
                    if ($cur && !empty($cur['name'])) {
                        $desc = self::cleanDesc('「' . $cur['name'] . '」分类相册集 - ' . $siteDesc);
                    }
                    break;
                case 'album':
                    $album = $vars['album'] ?? null;
                    if (is_array($album)) {
                        $canonical = self::absUrl(url('album', $album));
                        if (($album['visibility'] ?? '') !== 'public') {
                            $noindex = true;
                            $desc = '此相册受密码保护';
                        } else {
                            $albDesc = self::cleanDesc((string) ($album['description'] ?? ''));
                            if ($albDesc === '') {
                                $albDesc = self::cleanDesc(
                                    (string) $album['title']
                                    . (!empty($album['location']) ? ' · ' . $album['location'] : '')
                                    . '（共 ' . (int) ($album['photo_count'] ?? 0) . ' 张照片）'
                                );
                            }
                            if ($albDesc !== '') {
                                $desc = $albDesc;
                            }
                            $cover = Album::cover($album);
                            if ($cover !== '' && strpos($cover, 'placeholder.svg') === false) {
                                $ogImage = self::absUrl($cover);
                            }
                        }
                    }
                    break;
                case 'drive':
                    $cur = $vars['current'] ?? null;
                    $pNum = max(1, (int) ($vars['result']['page'] ?? 1));
                    $keep = $pNum > 1 ? 'page=' . $pNum : '';
                    $canonical = self::absUrl($cur ? url('drive.cat', ['slug' => $cur['slug']], $keep) : url('drive', [], $keep));
                    break;
                case 'drive-file':
                    $file = $vars['file'] ?? null;
                    if (is_array($file)) {
                        $canonical = self::absUrl(url('drive-file', ['id' => $file['id']]));
                        if (($file['visibility'] ?? '') !== 'public') {
                            $noindex = true;
                            $desc = '此文件受密码保护';
                        } else {
                            $fDesc = self::cleanDesc((string) ($file['description'] ?: $file['name']));
                            if ($fDesc !== '') {
                                $desc = $fDesc;
                            }
                        }
                    }
                    break;
                case 'guestbook':
                    $pNum = max(1, (int) ($vars['pager']['page'] ?? 1));
                    $canonical = self::absUrl(url('guestbook', [], $pNum > 1 ? 'page=' . $pNum : ''));
                    break;
                case 'nav':
                    $canonical = self::absUrl(url('nav'));
                    break;
                case 'todo':
                    if (!$todoPrivate) {
                        $canonical = self::absUrl(url('todo'));
                    }
                    break;
            }
        }

        if ($noindex) {
            $canonical = '';
        }

        $og = [];
        if ($page !== '404') {
            $og = [
                'site_name'   => $siteName,
                'type'        => $ogType,
                'title'       => $title !== '' ? $title : $siteName,
                'description' => $desc,
                'url'         => $canonical,
                'image'       => $ogImage,
                'locale'      => 'zh_CN',
            ];
        }

        return [
            'noindex'     => $noindex,
            'description' => $desc,
            'keywords'    => $keywords,
            'canonical'   => $canonical,
            'og'          => $og,
        ];
    }
}
