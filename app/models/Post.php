<?php
/**
 * 文章
 * 状态 status：publish 已发布 / draft 草稿
 * 权限 visibility：public 公开 / password 加密 / private 私有（仅博主）
 */
final class Post
{
    const MAX_PINNED = 2;

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM ' . DB::t('posts') . ' WHERE id = ?', [$id]);
    }

    /**
     * 前台可见条件
     * 访客：已发布、未到发布时间的不显示、私有不显示（加密的显示标题，内容需解锁）
     * 博主：全部已发布文章
     */
    public static function visibleWhere(string $alias = 'p'): array
    {
        $w = "{$alias}.status = 'publish' AND {$alias}.published_at <= ?";
        $params = [now()];
        if (!is_admin()) {
            $w .= " AND {$alias}.visibility <> 'private'";
        }
        return [$w, $params];
    }

    /** 解析标签字符串为干净的标签数组（去重、限长、保留原始大小写） */
    public static function parseTags(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        $parts = preg_split('/[,，、;\r\n]+/u', $raw) ?: [];
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $t = trim(ltrim(trim($p), '#'));
            $t = (string) preg_replace('/\s+/u', ' ', $t);
            if ($t === '') {
                continue;
            }
            if (mb_strlen($t, 'UTF-8') > 30) {
                $t = rtrim(mb_substr($t, 0, 30, 'UTF-8'));
            }
            $k = mb_strtolower($t, 'UTF-8');
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $t;
            if (count($out) >= 15) {
                break;
            }
        }
        return $out;
    }

    /** 规范化标签为紧致逗号分隔串（便于跨 SQLite / MySQL 精确匹配） */
    public static function normalizeTags(?string $raw): string
    {
        $tags = self::parseTags($raw);
        $picked = [];
        $len = 0;
        foreach ($tags as $t) {
            $add = mb_strlen($t, 'UTF-8') + ($picked ? 1 : 0);
            if ($len + $add > 480) {
                break;
            }
            $picked[] = $t;
            $len += $add;
        }
        return implode(',', $picked);
    }

    /** 统计全站文章高频常用标签（供 AI 摘要摘签对齐词库） */
    public static function topTags(int $limit = 40): array
    {
        $limit = max(1, min(100, $limit));
        $rows = DB::all('SELECT tags FROM ' . DB::t('posts') . " WHERE tags IS NOT NULL AND tags <> ''");
        $counts = [];
        $names = [];
        foreach ($rows as $row) {
            foreach (self::parseTags((string) ($row['tags'] ?? '')) as $tag) {
                $k = mb_strtolower($tag, 'UTF-8');
                if (!isset($names[$k])) {
                    $names[$k] = $tag;
                    $counts[$k] = 0;
                }
                $counts[$k]++;
            }
        }
        $keys = array_keys($counts);
        usort($keys, static function (string $a, string $b) use ($counts, $names): int {
            if ($counts[$a] !== $counts[$b]) {
                return $counts[$b] <=> $counts[$a];
            }
            return strcmp($names[$a], $names[$b]);
        });
        $out = [];
        foreach (array_slice($keys, 0, $limit) as $k) {
            $out[] = $names[$k];
        }
        return $out;
    }

    /** 前台列表（按年份分组分页，每页 5 个年份分组；卷号基于当前访客可见全部年份固定编号） */
    public static function paginateFront(int $page, ?int $categoryId = null, string $q = '', int $yearsPerPage = 5, string $tag = ''): array
    {
        list($w, $params) = self::visibleWhere();
        if ($categoryId !== null) {
            $w .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($tag !== '') {
            // 仅匹配已公开文章标签（博主本人可见全部），避免通过标签筛选探测加密文章
            if (!is_admin()) {
                $w .= " AND p.visibility = 'public'";
            }
            $tagExpr = DB::driver() === 'mysql'
                ? "CONCAT(',', COALESCE(p.tags, ''), ',')"
                : "(',' || COALESCE(p.tags, '') || ',')";
            $w .= " AND {$tagExpr} LIKE ? ESCAPE '!'";
            $params[] = '%,' . self::escapeLike($tag) . ',%';
        }
        if ($q !== '') {
            // 加密文章只按标题搜索，避免通过搜索结果泄露正文或标签
            $like = '%' . self::escapeLike($q) . '%';
            $w .= " AND (p.title LIKE ? ESCAPE '!' OR (p.visibility = 'public' AND (p.content LIKE ? ESCAPE '!' OR p.tags LIKE ? ESCAPE '!')))";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $rows = DB::all(
            'SELECT p.id, p.title, p.visibility, p.is_pinned, p.published_at, p.category_id, p.tags, p.excerpt, c.name AS category_name'
            . ' FROM ' . DB::t('posts') . ' p'
            . ' LEFT JOIN ' . DB::t('categories') . ' c ON c.id = p.category_id'
            . ' WHERE ' . $w . ' ORDER BY p.published_at DESC, p.id DESC',
            $params
        );

        $allGroups = [];
        $yearCounts = [];
        foreach ($rows as $r) {
            $dt = Time::local($r['published_at']);
            if (!$dt) {
                continue;
            }
            $y = (int) $dt->format('Y');
            $m = (int) $dt->format('n');
            $allGroups[$y][$m][] = $r + ['_day' => (int) $dt->format('j')];
            $yearCounts[$y] = ($yearCounts[$y] ?? 0) + 1;
        }

        if ($categoryId === null && $q === '' && $tag === '') {
            $volumes = CnDate::volumeMap(array_keys($allGroups));
        } else {
            list($vw, $vp) = self::visibleWhere('p');
            $visDates = DB::all('SELECT p.published_at FROM ' . DB::t('posts') . ' p WHERE ' . $vw, $vp);
            $visYears = [];
            foreach ($visDates as $d) {
                $dt = Time::local($d['published_at']);
                if ($dt) {
                    $visYears[] = (int) $dt->format('Y');
                }
            }
            $volumes = CnDate::volumeMap($visYears);
        }

        $paged = DB::slicePage($allGroups, $page, $yearsPerPage);
        $counts = [];
        foreach ($paged['groups'] as $y => $_) {
            $counts[$y] = (int) ($yearCounts[$y] ?? 0);
        }
        return [
            'groups'      => $paged['groups'],
            'counts'      => $counts,
            'volumes'     => $volumes,
            'total'       => count($rows),
            'total_years' => $paged['total_groups'],
            'page'        => $paged['page'],
            'pages'       => $paged['pages'],
        ];
    }

    /** 首页最近翻阅：置顶优先，只取公开文章 */
    public static function recent(int $limit = 2): array
    {
        return DB::all(
            'SELECT p.id, p.title, p.excerpt, p.tags, p.is_pinned, p.published_at, c.name AS category_name FROM ' . DB::t('posts') . ' p'
            . ' LEFT JOIN ' . DB::t('categories') . " c ON c.id = p.category_id WHERE p.status = 'publish' AND p.visibility = 'public' AND p.published_at <= ?"
            . ' ORDER BY p.is_pinned DESC, p.published_at DESC, p.id DESC LIMIT ' . (int) $limit,
            [now()]
        );
    }

    /** 归档：全部可见文章（只取轻量字段） */
    public static function archive(): array
    {
        list($w, $params) = self::visibleWhere();
        return DB::all(
            'SELECT p.id, p.title, p.visibility, p.published_at, p.category_id, c.name AS category_name FROM ' . DB::t('posts') . ' p'
            . ' LEFT JOIN ' . DB::t('categories') . ' c ON c.id = p.category_id WHERE ' . $w . ' ORDER BY p.published_at DESC, p.id DESC',
            $params
        );
    }

    /** 上一篇 / 下一篇（只在公开文章之间跳转） */
    public static function neighbors(array $post): array
    {
        $t = DB::t('posts');
        $base = "status = 'publish' AND visibility = 'public' AND published_at <= ?";
        $prev = DB::one("SELECT id, title FROM {$t} WHERE {$base} AND (published_at < ? OR (published_at = ? AND id < ?)) ORDER BY published_at DESC, id DESC LIMIT 1",
            [now(), $post['published_at'], $post['published_at'], $post['id']]);
        $next = DB::one("SELECT id, title FROM {$t} WHERE {$base} AND (published_at > ? OR (published_at = ? AND id > ?)) ORDER BY published_at ASC, id ASC LIMIT 1",
            [now(), $post['published_at'], $post['published_at'], $post['id']]);
        return [$prev, $next];
    }

    /** 前台能否打开这篇文章 */
    public static function canView(array $post): bool
    {
        if (is_admin()) {
            return true;
        }
        return $post['status'] === 'publish' && $post['visibility'] !== 'private' && (string) $post['published_at'] <= now();
    }

    /** 加密文章是否已解锁（解锁状态保存在会话中，博主始终可读） */
    public static function unlocked(array $post): bool
    {
        if ($post['visibility'] !== 'password' || is_admin()) {
            return true;
        }
        $key = self::unlockKey($post);
        return !empty($_SESSION['unlocked_posts'][$key]);
    }

    /** 密码修改后，旧的解锁状态自动失效 */
    private static function unlockKey(array $post): string
    {
        return $post['id'] . ':' . substr(hash('sha256', (string) $post['password_hash']), 0, 12);
    }

    public static function unlock(array $post, string $password): bool
    {
        if ($post['visibility'] !== 'password' || $password === '' || !password_verify($password, (string) $post['password_hash'])) {
            return false;
        }
        $_SESSION['unlocked_posts'][self::unlockKey($post)] = true;
        return true;
    }

    public static function addView(int $id): void
    {
        $key = 'viewed_' . $id;
        if (empty($_SESSION[$key])) {
            $_SESSION[$key] = 1;
            DB::q('UPDATE ' . DB::t('posts') . ' SET views = views + 1 WHERE id = ?', [$id]);
        }
    }

    /** 渲染正文（历史 html 文章如尚未转存，仍兼容安全过滤后展示） */
    public static function render(string $content, string $editor = 'md'): string
    {
        return $editor === 'html' ? Sanitizer::clean($content) : Markdown::toHtml($content);
    }

    /** 将历史富文本 HTML 平滑转为 Markdown（供后台打开旧文章时自动迁移编辑） */
    public static function htmlToMarkdown(string $content): string
    {
        $html = Sanitizer::clean($content);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|h\d|li|blockquote|pre|div|figure|tr)>#i', "\n\n", $html);
        $html = preg_replace_callback('#<h(\d)[^>]*>#i', function ($m) {
            return str_repeat('#', max(1, min(6, (int) $m[1]))) . ' ';
        }, $html);
        $html = preg_replace('#<li[^>]*class="[^"]*task-done[^"]*"[^>]*>#i', '- [x] ', $html);
        $html = preg_replace('#<li[^>]*class="[^"]*task-item[^"]*"[^>]*>#i', '- [ ] ', $html);
        $html = preg_replace('#<li[^>]*>#i', '- ', $html);
        $html = preg_replace('#<(strong|b)>(.*?)</\1>#is', '**$2**', $html);
        $html = preg_replace('#<(em|i)>(.*?)</\1>#is', '*$2*', $html);
        $html = preg_replace('#<(del|s)>(.*?)</\1>#is', '~~$2~~', $html);
        $html = preg_replace('#<img[^>]*src="([^"]*)"[^>]*alt="([^"]*)"[^>]*>#i', '![$2]($1)', $html);
        $html = preg_replace('#<img[^>]*src="([^"]*)"[^>]*>#i', '![图片]($1)', $html);
        $html = preg_replace('#<a[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', '[$2]($1)', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * 为正文小标题注入唯一锚点并提取目录、字数与首字下沉判断
     * 兼容历史文章与当前 Markdown 渲染输出
     */
    public static function prepareArticle(string $html): array
    {
        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        $chars = preg_replace('/\s+/u', '', $plain);
        $words = $chars !== '' ? mb_strlen($chars, 'UTF-8') : 0;
        $minutes = $words > 0 ? max(1, (int) ceil($words / 350)) : 0;
        $empty = ['html' => $html, 'toc' => [], 'words' => $words, 'minutes' => $minutes, 'dropcap' => false];
        if (trim($html) === '' || !class_exists('DOMDocument')) {
            return $empty;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="sy-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('sy-root');
        if (!$root) {
            return $empty;
        }

        $dropcap = false;
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->nodeName) !== 'p') {
                continue;
            }
            $imgs = $child->getElementsByTagName('img');
            if ($imgs->length === 0) {
                continue;
            }
            $hasProse = false;
            foreach ($child->childNodes as $pc) {
                if ($pc instanceof DOMText && trim($pc->wholeText) !== '') {
                    $hasProse = true;
                    break;
                }
                if ($pc instanceof DOMElement) {
                    $tag = strtolower($pc->nodeName);
                    if (!in_array($tag, ['img', 'br', 'em', 'figcaption'], true)) {
                        // 如果是 <a><img></a>，仅当内部不含非图片文字时仍视为媒体段
                        if ($tag !== 'a' || $pc->getElementsByTagName('img')->length === 0 || trim((string) $pc->textContent) !== '') {
                            $hasProse = true;
                            break;
                        }
                    }
                }
            }
            if (!$hasProse) {
                $cls = trim((string) $child->getAttribute('class'));
                $child->setAttribute('class', $cls !== '' ? $cls . ' article-media-p' : 'article-media-p');
            }
        }

        $xpath = new DOMXPath($doc);
        $headings = $xpath->query('.//h2 | .//h3', $root);
        $toc = [];
        $used = [];
        $seq = 1;
        if ($headings) {
            foreach ($headings as $h) {
                $text = trim((string) preg_replace('/\s+/u', ' ', (string) $h->textContent));
                if ($text === '') {
                    continue;
                }
                $id = 'sec-' . $seq++;
                while (isset($used[$id])) {
                    $id = 'sec-' . $seq++;
                }
                $used[$id] = true;
                $h->setAttribute('id', $id);
                $toc[] = [
                    'level' => strtolower($h->nodeName) === 'h3' ? 3 : 2,
                    'id'    => $id,
                    'text'  => $text,
                ];
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return ['html' => $out, 'toc' => $toc, 'words' => $words, 'minutes' => $minutes, 'dropcap' => $dropcap];
    }

    public static function pinnedCount(int $exceptId = 0): int
    {
        return (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('posts') . ' WHERE is_pinned = 1 AND id <> ?', [$exceptId]);
    }

    public static function escapeLike(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }

    /** 分类下的文章数 */
    public static function countByCategory(): array
    {
        $out = [];
        foreach (DB::all('SELECT category_id, COUNT(*) AS n FROM ' . DB::t('posts') . ' GROUP BY category_id') as $r) {
            $out[(int) $r['category_id']] = (int) $r['n'];
        }
        return $out;
    }
}
