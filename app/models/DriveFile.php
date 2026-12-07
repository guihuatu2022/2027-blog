<?php
/**
 * 网盘文件
 * 权限只看分类：public 公开 / private 私有（整个分类只有博主可见）
 * 文件本身不单独设权限（1.1.1 起；旧数据里文件上的加密/私有设置不再生效）
 */
final class DriveFile
{
    public static function find(int $id): ?array
    {
        return DB::one('SELECT f.*, COALESCE(c.visibility, \'public\') AS visibility, NULL AS password_hash, c.name AS category_name, c.slug AS category_slug, c.visibility AS category_visibility FROM ' . DB::t('drive_files') . ' f LEFT JOIN '
            . DB::t('categories') . ' c ON c.id = f.category_id WHERE f.id = ?', [$id]);
    }

    public static function canView(array $f): bool
    {
        if (is_admin()) {
            return true;
        }
        if (!empty($f['is_hidden'])) {
            return false;
        }
        return ($f['category_visibility'] ?? 'public') !== 'private';
    }

    public static function isLrcRow(array $r): bool
    {
        $nameExt = strtolower(pathinfo((string) ($r['name'] ?? ''), PATHINFO_EXTENSION));
        $pathExt = strtolower(pathinfo((string) ($r['path'] ?? ''), PATHINFO_EXTENSION));
        return $nameExt === 'lrc' || $pathExt === 'lrc';
    }

    public static function fileStems(array $r): array
    {
        return array_values(array_unique(array_filter([
            mb_strtolower(pathinfo((string) ($r['name'] ?? ''), PATHINFO_FILENAME), 'UTF-8'),
            mb_strtolower(pathinfo(basename((string) ($r['path'] ?? '')), PATHINFO_FILENAME), 'UTF-8'),
        ], 'strlen')));
    }

    /**
     * 识别一组文件记录中的「伴生 .lrc 歌词」ID 集合：
     * 同分类下存在同主名音频文件时，该 .lrc 视作伴生歌词，前台列表/统计/同卷选集自动隐身。
     */
    public static function companionLrcIds(array $rows): array
    {
        $lrcRows = [];
        $catIds = [];
        foreach ($rows as $r) {
            if (!self::isLrcRow($r)) {
                continue;
            }
            $lrcRows[] = $r;
            $catIds[(int) ($r['category_id'] ?? 0)] = true;
        }
        if (!$lrcRows) {
            return [];
        }

        $cats = array_keys($catIds);
        $ph = implode(',', array_fill(0, count($cats), '?'));
        $audioExtList = ['mp3', 'flac', 'wav', 'm4a', 'ogg', 'aac'];
        $extConds = ["f.file_type = 'audio'"];
        foreach ($audioExtList as $ext) {
            $extConds[] = "LOWER(f.name) LIKE '%." . $ext . "'";
        }
        $audioRows = DB::all(
            'SELECT f.category_id, f.name, f.path, f.file_type FROM ' . DB::t('drive_files') . ' f'
            . ' WHERE f.category_id IN (' . $ph . ') AND (' . implode(' OR ', $extConds) . ')',
            $cats
        );

        $stemsByCat = [];
        foreach ($audioRows as $ar) {
            $cid = (int) ($ar['category_id'] ?? 0);
            foreach (self::fileStems($ar) as $st) {
                $stemsByCat[$cid][$st] = true;
            }
        }
        if (!$stemsByCat) {
            return [];
        }

        $companion = [];
        foreach ($lrcRows as $lr) {
            $cid = (int) ($lr['category_id'] ?? 0);
            if (empty($stemsByCat[$cid])) {
                continue;
            }
            foreach (self::fileStems($lr) as $st) {
                if (isset($stemsByCat[$cid][$st])) {
                    $companion[(int) ($lr['id'] ?? 0)] = true;
                    break;
                }
            }
        }
        return $companion;
    }

    /** 合集内统一排序：sort ASC + 自然排序 strnatcasecmp + id ASC */
    public static function sortCollectionItems(array &$items): void
    {
        usort($items, function (array $a, array $b): int {
            $sa = (int) ($a['sort'] ?? 0);
            $sb = (int) ($b['sort'] ?? 0);
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            $cmp = strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0);
        });
    }

    /** 读取同分类且同合集的全部可见文件（零窜台，自动过滤隐藏项与伴生 .lrc） */
    public static function collectionItems(int $categoryId, string $collection): array
    {
        $collection = trim($collection);
        if ($collection === '') {
            return [];
        }
        $w = $categoryId === 0 ? '(f.category_id = 0 OR c.id IS NULL)' : 'f.category_id = ?';
        $p = $categoryId === 0 ? [] : [$categoryId];
        if (!is_admin()) {
            $w .= " AND COALESCE(c.visibility, 'public') <> 'private'";
        }
        $w .= ' AND COALESCE(f.is_hidden, 0) = 0 AND f.collection = ?';
        $p[] = $collection;
        $rows = DB::all(
            'SELECT f.*, COALESCE(c.visibility, \'public\') AS visibility, NULL AS password_hash, c.name AS category_name, c.slug AS category_slug, c.visibility AS category_visibility FROM '
            . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id WHERE ' . $w,
            $p
        );
        $companion = self::companionLrcIds($rows);
        $out = [];
        foreach ($rows as $r) {
            if (isset($companion[(int) $r['id']])) {
                continue;
            }
            if (self::canView($r) && Access::unlocked('drive', $r)) {
                $out[] = $r;
            }
        }
        self::sortCollectionItems($out);
        return $out;
    }

    /** 同分类 / 同目录匹配同名 .lrc 歌词文件（严格校验权限，不跨私密分类泄露） */
    public static function findLocalLyrics(array $audioFile): ?array
    {
        $catId = (int) ($audioFile['category_id'] ?? 0);
        $w = $catId === 0 ? '(f.category_id = 0 OR c.id IS NULL)' : 'f.category_id = ?';
        $p = $catId === 0 ? [] : [$catId];
        if (!is_admin()) {
            $w .= " AND COALESCE(c.visibility, 'public') <> 'private'";
        }
        $w .= " AND (LOWER(f.name) LIKE '%.lrc' OR LOWER(f.path) LIKE '%.lrc') AND f.id <> ?";
        $p[] = (int) ($audioFile['id'] ?? 0);
        $rows = DB::all(
            'SELECT f.*, COALESCE(c.visibility, \'public\') AS visibility, NULL AS password_hash, c.visibility AS category_visibility FROM '
            . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id WHERE ' . $w,
            $p
        );
        if (!$rows) {
            return null;
        }
        $stems = array_unique(array_filter([
            mb_strtolower(pathinfo((string) ($audioFile['name'] ?? ''), PATHINFO_FILENAME), 'UTF-8'),
            mb_strtolower(pathinfo(basename((string) ($audioFile['path'] ?? '')), PATHINFO_FILENAME), 'UTF-8'),
        ], 'strlen'));
        if (!$stems) {
            return null;
        }
        $audioDir = dirname((string) ($audioFile['path'] ?? ''));
        $audioSid = (int) ($audioFile['storage_id'] ?? 0);
        $best = null;
        $bestScore = 0;
        foreach ($rows as $r) {
            if (!self::canView($r) || !Access::unlocked('drive', $r)) {
                continue;
            }
            $candNameExt = strtolower(pathinfo((string) $r['name'], PATHINFO_EXTENSION));
            $candPathExt = strtolower(pathinfo((string) $r['path'], PATHINFO_EXTENSION));
            if ($candNameExt !== 'lrc' && $candPathExt !== 'lrc') {
                continue;
            }
            $candStems = array_filter([
                mb_strtolower(pathinfo((string) $r['name'], PATHINFO_FILENAME), 'UTF-8'),
                mb_strtolower(pathinfo(basename((string) $r['path']), PATHINFO_FILENAME), 'UTF-8'),
            ], 'strlen');
            if (!array_intersect($stems, $candStems)) {
                continue;
            }
            $sameDir = ((int) $r['storage_id'] === $audioSid && dirname((string) $r['path']) === $audioDir);
            $score = $sameDir ? 2 : 1;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $r;
            }
        }
        return $best;
    }

    /** 前台列表，按分类排序由小到大分组，并将同 (category_id, collection) 收敛为单张叠卷卡 */
    public static function grouped(string $q = '', ?int $categoryId = null): array
    {
        $groups = [];
        $allCats = Category::list('drive');
        $includeEmpty = ($q === '');

        foreach ($allCats as $c) {
            if (!is_admin() && ($c['visibility'] ?? 'public') === 'private') {
                continue;
            }
            $cid = (int) $c['id'];
            if ($categoryId !== null && $cid !== $categoryId) {
                continue;
            }
            if ($includeEmpty) {
                $groups[$cid] = [
                    'id'      => $cid,
                    'slug'    => (string) $c['slug'],
                    'name'    => (string) $c['name'],
                    'private' => ($c['visibility'] ?? 'public') === 'private',
                    'files'   => [],
                    'cards'   => [],
                ];
            }
        }

        $w = 'COALESCE(f.is_hidden, 0) = 0';
        $p = [];
        if (!is_admin()) {
            $w .= " AND COALESCE(c.visibility, 'public') <> 'private'";
        }
        if ($categoryId !== null) {
            $w .= $categoryId === 0 ? ' AND (f.category_id = 0 OR c.id IS NULL)' : ' AND f.category_id = ?';
            if ($categoryId > 0) {
                $p[] = $categoryId;
            }
        }
        if ($q !== '') {
            $like = '%' . Post::escapeLike($q) . '%';
            $w .= " AND (f.name LIKE ? ESCAPE '!' OR COALESCE(f.collection, '') LIKE ? ESCAPE '!')";
            $p[] = $like;
            $p[] = $like;
        }
        $selectCols = 'SELECT f.id, f.name, f.path, f.size, f.mime, f.file_type, f.collection, f.sort, f.is_hidden, COALESCE(c.visibility, \'public\') AS visibility, f.category_id, f.created_at, c.id AS cat_pk, c.slug AS category_slug, c.name AS category_name, c.visibility AS category_visibility, c.sort AS category_sort FROM ';
        $rows = DB::all(
            $selectCols
            . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id WHERE ' . $w
            . ' ORDER BY CASE WHEN c.id IS NULL THEN 1 ELSE 0 END ASC, COALESCE(c.sort, 0) ASC, c.id ASC, f.sort ASC, f.id DESC',
            $p
        );

        // 搜索时若命中某合集下的单个文件，补全同分类同合集的全部可见文件以保证叠卷总集数与总大小准确
        if ($q !== '' && $rows) {
            $needCols = [];
            $seenIds = [];
            foreach ($rows as $r) {
                $seenIds[(int) $r['id']] = true;
                $col = trim((string) ($r['collection'] ?? ''));
                if ($col !== '') {
                    $ck = $r['cat_pk'] !== null ? (int) $r['category_id'] : 0;
                    $needCols[$ck . "\0" . $col] = [$ck, $col];
                }
            }
            if ($needCols) {
                $pairConds = [];
                $pairParams = [];
                foreach ($needCols as list($ck, $col)) {
                    if ($ck === 0) {
                        $pairConds[] = '((f.category_id = 0 OR c.id IS NULL) AND f.collection = ?)';
                        $pairParams[] = $col;
                    } else {
                        $pairConds[] = '(f.category_id = ? AND f.collection = ?)';
                        $pairParams[] = $ck;
                        $pairParams[] = $col;
                    }
                }
                $sw = is_admin()
                    ? 'COALESCE(f.is_hidden, 0) = 0'
                    : "COALESCE(f.is_hidden, 0) = 0 AND COALESCE(c.visibility, 'public') <> 'private'";
                $extra = DB::all(
                    $selectCols
                    . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id WHERE '
                    . $sw . ' AND (' . implode(' OR ', $pairConds) . ')'
                    . ' ORDER BY CASE WHEN c.id IS NULL THEN 1 ELSE 0 END ASC, COALESCE(c.sort, 0) ASC, c.id ASC, f.sort ASC, f.id DESC',
                    $pairParams
                );
                foreach ($extra as $er) {
                    if (!isset($seenIds[(int) $er['id']])) {
                        $rows[] = $er;
                        $seenIds[(int) $er['id']] = true;
                    }
                }
            }
        }

        $companion = self::companionLrcIds($rows);
        foreach ($rows as $r) {
            if (isset($companion[(int) $r['id']])) {
                continue;
            }
            $k = $r['cat_pk'] !== null ? (int) $r['category_id'] : 0;
            if (!isset($groups[$k])) {
                $groups[$k] = [
                    'id'      => $k,
                    'slug'    => $k > 0 ? (string) $r['category_slug'] : 'uncategorized',
                    'name'    => $k > 0 ? (string) $r['category_name'] : '未分类',
                    'private' => $r['category_visibility'] === 'private',
                    'files'   => [],
                    'cards'   => [],
                ];
            }
            $groups[$k]['files'][] = $r;
        }

        foreach ($groups as &$g) {
            $cards = [];
            $colIndex = [];
            foreach ($g['files'] as $r) {
                $col = trim((string) ($r['collection'] ?? ''));
                if ($col === '') {
                    $cards[] = [
                        'is_collection' => false,
                        'id'            => (int) $r['id'],
                        'name'          => (string) $r['name'],
                        'size'          => (int) $r['size'],
                        'file_type'     => (string) $r['file_type'],
                        'visibility'    => (string) $r['visibility'],
                        'file'          => $r,
                    ];
                    continue;
                }
                if (!isset($colIndex[$col])) {
                    $colIndex[$col] = count($cards);
                    $cards[] = [
                        'is_collection' => true,
                        'collection'    => $col,
                        'items'         => [],
                    ];
                }
                $cards[$colIndex[$col]]['items'][] = $r;
            }
            foreach ($cards as &$card) {
                if (!$card['is_collection']) {
                    continue;
                }
                $items = $card['items'];
                self::sortCollectionItems($items);
                $totalSize = 0;
                $audioCount = 0;
                $nonLrcCount = 0;
                $first = $items[0];
                foreach ($items as $it) {
                    $totalSize += (int) ($it['size'] ?? 0);
                    $ext = strtolower(pathinfo((string) $it['name'], PATHINFO_EXTENSION));
                    if ($ext !== 'lrc') {
                        $nonLrcCount++;
                        if ((string) ($it['file_type'] ?? '') === 'audio') {
                            $audioCount++;
                        }
                    }
                }
                $isAudioCol = $nonLrcCount > 0 && $audioCount === $nonLrcCount;
                $card['items'] = $items;
                $card['first'] = $first;
                $card['id'] = (int) $first['id'];
                $card['count'] = count($items);
                $card['total_size'] = $totalSize;
                $card['unit'] = $isAudioCol ? '首' : '集';
                $card['file_type'] = $isAudioCol ? 'audio' : (string) ($first['file_type'] ?? 'file');
                $card['visibility'] = (string) ($first['visibility'] ?? 'public');
            }
            unset($card);
            $g['cards'] = $cards;
        }
        unset($g);

        return $groups;
    }

    /** 严格按可见分类排序生成固定卷号表：空分类不跳号，未分类若有文件置尾 */
    public static function volumeMap(): array
    {
        $volumes = [];
        $vol = 1;
        foreach (Category::list('drive') as $c) {
            if (!is_admin() && ($c['visibility'] ?? 'public') === 'private') {
                continue;
            }
            $volumes[(int) $c['id']] = $vol++;
        }
        $vw = is_admin()
            ? 'COALESCE(f.is_hidden, 0) = 0'
            : "COALESCE(f.is_hidden, 0) = 0 AND COALESCE(c.visibility, 'public') <> 'private'";
        $hasUncat = (int) DB::val(
            'SELECT COUNT(*) FROM ' . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . " c ON c.id = f.category_id WHERE {$vw} AND (f.category_id = 0 OR c.id IS NULL)"
        ) > 0;
        if ($hasUncat) {
            $volumes[0] = $vol;
        }
        return $volumes;
    }

    /** 前台网盘分页（perPage > 0 时基于收敛后的卡片数分页） */
    public static function paginateFront(int $page, ?int $categoryId = null, string $q = '', int $perPage = 24): array
    {
        $groups = self::grouped($q, $categoryId);
        $totalCards = 0;
        $totalFiles = 0;
        foreach ($groups as $k => $g) {
            $cardCnt = count($g['cards']);
            $fileCnt = count($g['files']);
            $groups[$k]['total_cards'] = $cardCnt;
            $groups[$k]['total_files'] = $fileCnt;
            $totalCards += $cardCnt;
            $totalFiles += $fileCnt;
        }
        $volumes = self::volumeMap();

        if ($perPage <= 0) {
            return [
                'groups'       => $groups,
                'volumes'      => $volumes,
                'total'        => $totalCards,
                'total_cards'  => $totalCards,
                'total_files'  => $totalFiles,
                'total_groups' => count($groups),
                'page'         => 1,
                'pages'        => 1,
            ];
        }

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($totalCards / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;
        $cursor = 0;
        $pagedGroups = [];
        foreach ($groups as $k => $g) {
            $cnt = $g['total_cards'];
            if ($cnt === 0) {
                if ($pages === 1) {
                    $pagedGroups[$k] = $g;
                }
                continue;
            }
            $start = max(0, $offset - $cursor);
            $end = min($cnt, $offset + $perPage - $cursor);
            $cursor += $cnt;
            if ($end > $start) {
                $g['cards'] = array_slice($g['cards'], $start, $end - $start);
                $pagedGroups[$k] = $g;
            }
        }

        return [
            'groups'       => $pagedGroups,
            'volumes'      => $volumes,
            'total'        => $totalCards,
            'total_cards'  => $totalCards,
            'total_files'  => $totalFiles,
            'total_groups' => count($pagedGroups),
            'page'         => $page,
            'pages'        => $pages,
        ];
    }
}
