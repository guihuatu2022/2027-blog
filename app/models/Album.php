<?php
/**
 * 相册与照片
 * 存储路径：相册业务根目录 / 分类目录(categories.path) / 相册子目录(albums.subdir) / 文件名
 */
final class Album
{
    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM ' . DB::t('albums') . ' WHERE id = ?', [$id]);
    }

    public static function findBySlug(string $slug): ?array
    {
        return DB::one('SELECT * FROM ' . DB::t('albums') . ' WHERE slug = ?', [$slug]);
    }

    public static function canView(array $a): bool
    {
        return $a['visibility'] !== 'private' || is_admin();
    }

    /** 前台列表：私有相册只给博主看；加密相册显示为信封 */
    public static function front(?int $catId = null, string $q = ''): array
    {
        $w = is_admin() ? '1 = 1' : "a.visibility <> 'private'";
        $p = [];
        if ($catId) {
            $w .= ' AND a.category_id = ?';
            $p[] = $catId;
        }
        if ($q !== '') {
            $w .= " AND (a.title LIKE ? ESCAPE '!' OR a.location LIKE ? ESCAPE '!')";
            $like = '%' . Post::escapeLike($q) . '%';
            $p[] = $like;
            $p[] = $like;
        }
        $rows = DB::all('SELECT a.*, c.name AS category_name, c.slug AS category_slug, ' . self::firstPhotoSql() . ' FROM ' . DB::t('albums') . ' a LEFT JOIN '
            . DB::t('categories') . ' c ON c.id = a.category_id WHERE ' . $w . ' ORDER BY a.album_date DESC, a.sort ASC, a.id DESC', $p);
        return self::attachCoverPhotos($rows);
    }

    /** 归档：全部可见且有公开照片的相册（轻量字段，自动扣除隐藏照片） */
    public static function archive(): array
    {
        $w = '(SELECT COUNT(*) FROM ' . DB::t('photos') . ' pv WHERE pv.album_id = a.id AND COALESCE(pv.is_hidden, 0) = 0) > 0'
            . (is_admin() ? '' : " AND a.visibility <> 'private'");
        return DB::all(
            'SELECT a.id, a.slug, a.title, a.album_date, '
            . '(SELECT COUNT(*) FROM ' . DB::t('photos') . ' pv2 WHERE pv2.album_id = a.id AND COALESCE(pv2.is_hidden, 0) = 0) AS photo_count, '
            . 'a.visibility, a.sort, a.created_at'
            . ' FROM ' . DB::t('albums') . ' a WHERE ' . $w
            . ' ORDER BY a.album_date DESC, a.sort ASC, a.id DESC'
        );
    }

    /** 前台相册列表（按年份分组分页，每页 5 个年份分组；卷号基于当前访客可见全部年份固定编号） */
    public static function paginateFront(int $page, ?int $catId = null, string $q = '', int $yearsPerPage = 5): array
    {
        $albums = self::front($catId, $q);
        $allYears = [];
        foreach ($albums as $a) {
            $y = self::yearOf($a);
            if ($y > 0) {
                $allYears[$y][] = $a;
            }
        }

        if ($catId === null && $q === '') {
            $volumes = CnDate::volumeMap(array_keys($allYears));
        } else {
            $vw = is_admin() ? '1 = 1' : "a.visibility <> 'private'";
            $visRows = DB::all('SELECT a.album_date, a.created_at FROM ' . DB::t('albums') . ' a WHERE ' . $vw);
            $visYears = [];
            foreach ($visRows as $vr) {
                $y = self::yearOf($vr);
                if ($y > 0) {
                    $visYears[] = $y;
                }
            }
            $volumes = CnDate::volumeMap($visYears);
        }

        $paged = DB::slicePage($allYears, $page, $yearsPerPage);
        return [
            'years'       => $paged['groups'],
            'volumes'     => $volumes,
            'total'       => count($albums),
            'total_years' => $paged['total_groups'],
            'page'        => $paged['page'],
            'pages'       => $paged['pages'],
        ];
    }

    /**
     * 解析相册日期时间（兼容 UTC 完整时间「YYYY-MM-DD HH:MM:SS」与旧格式「YYYY-MM」/「YYYY-MM-DD」）
     */
    public static function dateInfo(array $a): array
    {
        $raw = trim((string) ($a['album_date'] ?? ''));
        $cdt = !empty($a['created_at']) ? Time::local((string) $a['created_at']) : null;

        if (preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/', $raw)) {
            $dt = Time::local($raw);
            if ($dt) {
                return [
                    'year'       => (int) $dt->format('Y'),
                    'month'      => (int) $dt->format('n'),
                    'day'        => (int) $dt->format('j'),
                    'hour'       => (int) $dt->format('G'),
                    'time'       => $dt->format('H:i'),
                    'has_day'    => true,
                    'has_time'   => true,
                    'ts'         => $dt->getTimestamp(),
                    'date_input' => $dt->format('Y-m-d'),
                    'time_input' => $dt->format('H:i'),
                    'short'      => $dt->format('Y.m.d'),
                    'admin'      => $dt->format('Y-m-d H:i'),
                    'cn'         => (int) $dt->format('Y') . '年' . (int) $dt->format('n') . '月' . (int) $dt->format('j') . '日',
                ];
            }
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            $y = (int) $m[1];
            $mon = max(1, min(12, (int) $m[2]));
            $day = max(1, min(31, (int) $m[3]));
            $h = $cdt ? (int) $cdt->format('G') : 0;
            $tm = $cdt ? $cdt->format('H:i') : '00:00';
            $dtObj = DateTime::createFromFormat('Y-m-d H:i', sprintf('%04d-%02d-%02d %s', $y, $mon, $day, $tm));
            return [
                'year'       => $y,
                'month'      => $mon,
                'day'        => $day,
                'hour'       => $h,
                'time'       => $cdt ? $tm : '',
                'has_day'    => true,
                'has_time'   => (bool) $cdt,
                'ts'         => $dtObj ? $dtObj->getTimestamp() : 0,
                'date_input' => sprintf('%04d-%02d-%02d', $y, $mon, $day),
                'time_input' => $tm,
                'short'      => sprintf('%04d.%02d.%02d', $y, $mon, $day),
                'admin'      => sprintf('%04d-%02d-%02d', $y, $mon, $day),
                'cn'         => $y . '年' . $mon . '月' . $day . '日',
            ];
        }

        if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
            $y = (int) $m[1];
            $mon = max(1, min(12, (int) $m[2]));
            $sameMonth = $cdt && (int) $cdt->format('Y') === $y && (int) $cdt->format('n') === $mon;
            $fallbackDay = $sameMonth ? (int) $cdt->format('j') : 1;
            $fallbackTime = $cdt ? $cdt->format('H:i') : '00:00';
            $dtObj = DateTime::createFromFormat('Y-m-d H:i', sprintf('%04d-%02d-%02d %s', $y, $mon, $fallbackDay, $fallbackTime));
            return [
                'year'       => $y,
                'month'      => $mon,
                'day'        => 0,
                'hour'       => $cdt ? (int) $cdt->format('G') : 0,
                'time'       => $cdt ? $fallbackTime : '',
                'has_day'    => false,
                'has_time'   => (bool) $cdt,
                'ts'         => $dtObj ? $dtObj->getTimestamp() : 0,
                'date_input' => sprintf('%04d-%02d-%02d', $y, $mon, $fallbackDay),
                'time_input' => $fallbackTime,
                'short'      => sprintf('%04d.%02d', $y, $mon),
                'admin'      => sprintf('%04d-%02d', $y, $mon),
                'cn'         => $y . '年' . $mon . '月',
            ];
        }

        if ($cdt) {
            return [
                'year'       => (int) $cdt->format('Y'),
                'month'      => (int) $cdt->format('n'),
                'day'        => (int) $cdt->format('j'),
                'hour'       => (int) $cdt->format('G'),
                'time'       => $cdt->format('H:i'),
                'has_day'    => true,
                'has_time'   => true,
                'ts'         => $cdt->getTimestamp(),
                'date_input' => $cdt->format('Y-m-d'),
                'time_input' => $cdt->format('H:i'),
                'short'      => $cdt->format('Y.m.d'),
                'admin'      => $cdt->format('Y-m-d H:i'),
                'cn'         => (int) $cdt->format('Y') . '年' . (int) $cdt->format('n') . '月' . (int) $cdt->format('j') . '日',
            ];
        }

        return [
            'year' => 0, 'month' => 0, 'day' => 0, 'hour' => 0, 'time' => '',
            'has_day' => false, 'has_time' => false, 'ts' => 0,
            'date_input' => date('Y-m-d'), 'time_input' => date('H:i'),
            'short' => '', 'admin' => '', 'cn' => '',
        ];
    }

    public static function formatShort(array $a): string { return self::dateInfo($a)['short']; }
    public static function formatCn(array $a): string { return self::dateInfo($a)['cn']; }

    private static function yearOf(array $a): int
    {
        return self::dateInfo($a)['year'];
    }

    public static function recent(int $n = 2): array
    {
        $rows = DB::all('SELECT a.*, c.name AS category_name, ' . self::firstPhotoSql('a', true) . ' FROM ' . DB::t('albums') . ' a LEFT JOIN ' . DB::t('categories')
            . " c ON c.id = a.category_id WHERE a.visibility = 'public' AND (SELECT COUNT(*) FROM " . DB::t('photos')
            . " pv WHERE pv.album_id = a.id AND COALESCE(pv.is_hidden, 0) = 0) > 0 ORDER BY a.album_date DESC, a.id DESC LIMIT " . (int) $n);
        return self::attachCoverPhotos($rows);
    }

    public static function visiblePhotoCount(int $albumId): int
    {
        return (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('photos') . ' WHERE album_id = ? AND COALESCE(is_hidden, 0) = 0', [$albumId]);
    }

    public static function photos(int $albumId, bool $includeHidden = false): array
    {
        $w = $includeHidden ? '' : ' AND COALESCE(is_hidden, 0) = 0';
        return DB::all('SELECT * FROM ' . DB::t('photos') . ' WHERE album_id = ?' . $w . ' ORDER BY sort ASC, taken_at ASC, id ASC', [$albumId]);
    }

    /**
     * 生成照片访问地址：
     * 公开相册且非隐藏照片优先直出静态直链（/uploads/... 或 S3/R2 public_url），跳过 PHP 302 中转；
     * 加密/私有相册或不支持直链的驱动回退走 /?photo=ID 鉴权输出。
     */
    public static function photoUrl(array $photo, string $size = 'thumb', bool $isPublicAlbum = true): string
    {
        $id = (int) ($photo['id'] ?? 0);
        if ($id <= 0) {
            return SY_A . 'images/placeholder.svg';
        }
        if ($isPublicAlbum && empty($photo['is_hidden'])) {
            $thumb = (string) ($photo['thumb_path'] ?? '');
            $path = ($size === 'full' || $thumb === '' || strpos($thumb, '/.thumbs/') !== false)
                ? (string) ($photo['path'] ?? '')
                : $thumb;
            $direct = Storage::publicDirectUrl((int) ($photo['storage_id'] ?? 0), $path);
            if ($direct !== null) {
                return $direct;
            }
        }
        return url('media.photo', ['id' => $id], 'size=' . $size);
    }

    /** 为相册列表批量预加载封面照片存储信息，避免逐个相册回查数据库 */
    private static function attachCoverPhotos(array $albums): array
    {
        $ids = [];
        foreach ($albums as $a) {
            $cid = (int) ($a['cover_photo_id'] ?? 0);
            $fid = (int) ($a['first_photo_id'] ?? 0);
            if ($cid > 0) {
                $ids[$cid] = true;
            }
            if ($fid > 0) {
                $ids[$fid] = true;
            }
        }
        if (!$ids) {
            return $albums;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $map = [];
        foreach (DB::all('SELECT id, storage_id, path, thumb_path, is_hidden FROM ' . DB::t('photos') . " WHERE id IN ({$in})", array_keys($ids)) as $ph) {
            $map[(int) $ph['id']] = $ph;
        }
        foreach ($albums as &$a) {
            $a['_cover_photos'] = $map;
        }
        unset($a);
        return $albums;
    }

    /** 封面：指定的封面照片 → 自定义网址 → 第一张未隐藏照片 → 占位图（封面照片隐藏时自动回退） */
    public static function cover(array $a, string $size = 'thumb', bool $respectHidden = true): string
    {
        $isPublic = ($a['visibility'] ?? '') === 'public';
        $coverMap = is_array($a['_cover_photos'] ?? null) ? $a['_cover_photos'] : null;
        $resolvePhoto = static function (int $photoId) use ($coverMap, $size, $isPublic): string {
            if (!$isPublic) {
                return url('media.photo', ['id' => $photoId], 'size=' . $size);
            }
            $row = $coverMap[$photoId] ?? DB::one('SELECT id, storage_id, path, thumb_path, is_hidden FROM ' . DB::t('photos') . ' WHERE id = ?', [$photoId]);
            return $row ? self::photoUrl($row, $size, true) : url('media.photo', ['id' => $photoId], 'size=' . $size);
        };

        $coverId = (int) ($a['cover_photo_id'] ?? 0);
        if ($coverId > 0) {
            $hidden = false;
            if ($respectHidden) {
                if (array_key_exists('cover_photo_hidden', $a)) {
                    $hidden = $a['cover_photo_hidden'] === null || !empty($a['cover_photo_hidden']);
                } else {
                    $row = $coverMap[$coverId] ?? DB::one('SELECT is_hidden FROM ' . DB::t('photos') . ' WHERE id = ?', [$coverId]);
                    $hidden = !$row || !empty($row['is_hidden']);
                }
            }
            if (!$hidden) {
                return $resolvePhoto($coverId);
            }
        }
        if ((string) ($a['cover_url'] ?? '') !== '') {
            return (string) $a['cover_url'];
        }
        // 列表查询已带 first_photo_id（见 firstPhotoSql）；只有单个相册时才补查一次
        if (array_key_exists('first_photo_id', $a)) {
            $first = (int) $a['first_photo_id'];
        } else {
            $w = $respectHidden ? ' AND COALESCE(is_hidden, 0) = 0' : '';
            $first = (int) DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE album_id = ?' . $w . ' ORDER BY sort ASC, id ASC LIMIT 1', [$a['id']]);
        }
        return $first ? $resolvePhoto($first) : SY_A . 'images/placeholder.svg';
    }

    /** 相册的完整存储子目录（相对相册业务根目录） */
    public static function dir(array $a): string
    {
        $cat = $a['category_id'] ? Category::find((int) $a['category_id'], 'album') : null;
        return StoragePath::dir(($cat['path'] ?? '') . '/' . ($a['subdir'] ?? ''));
    }

    /**
     * 重新统计照片数；同时维护封面：
     * 没指定封面（cover_photo_id = 0 且没有封面网址）时，自动用第一张照片做封面，
     * 这样列表页直接读 cover_photo_id，不用再逐个相册查询第一张照片
     */
    public static function recount(int $albumId): void
    {
        $n = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('photos') . ' WHERE album_id = ?', [$albumId]);
        $data = ['photo_count' => $n];
        $a = DB::one('SELECT cover_photo_id, cover_url FROM ' . DB::t('albums') . ' WHERE id = ?', [$albumId]);
        if ($a && (string) $a['cover_url'] === '') {
            $cover = (int) $a['cover_photo_id'];
            if ($cover > 0 && !DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE id = ? AND album_id = ?', [$cover, $albumId])) {
                $cover = 0;   // 封面照片已被删除或移走
            }
            if ($cover === 0 && $n > 0) {
                $cover = (int) DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE album_id = ? ORDER BY sort ASC, id ASC LIMIT 1', [$albumId]);
            }
            $data['cover_photo_id'] = $cover;
        }
        DB::update('albums', $data, 'id = ?', [$albumId]);
    }

    /** 列表查询用：一次性取回第一张照片 ID（前台可过滤隐藏项，同时附带可见照片数与封面隐藏标记） */
    public static function firstPhotoSql(string $alias = 'a', bool $visibleOnly = true): string
    {
        $visWhere = $visibleOnly ? ' AND COALESCE(p0.is_hidden, 0) = 0' : '';
        $sql = '(SELECT p0.id FROM ' . DB::t('photos') . ' p0 WHERE p0.album_id = ' . $alias . '.id' . $visWhere . ' ORDER BY p0.sort ASC, p0.id ASC LIMIT 1) AS first_photo_id';
        if ($visibleOnly) {
            $sql .= ', (SELECT COUNT(*) FROM ' . DB::t('photos') . ' pv WHERE pv.album_id = ' . $alias . '.id AND COALESCE(pv.is_hidden, 0) = 0) AS visible_photo_count';
            $sql .= ', (SELECT COALESCE(pc.is_hidden, 0) FROM ' . DB::t('photos') . ' pc WHERE pc.id = ' . $alias . '.cover_photo_id LIMIT 1) AS cover_photo_hidden';
        }
        return $sql;
    }

    /** 照片能否被当前访客看到 */
    public static function photoAccess(array $photo): ?array
    {
        if (!is_admin() && !empty($photo['is_hidden'])) {
            return null;
        }
        $a = self::find((int) $photo['album_id']);
        if (!$a || !self::canView($a) || !Access::unlocked('album', $a)) {
            return null;
        }
        return $a;
    }
}
