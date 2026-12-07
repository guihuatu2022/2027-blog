<?php
/**
 * 后台网盘：分类 + 文件
 * 上传两种方式：
 *   1. 普通上传（文件小于服务器上传上限）：浏览器 → 网站 → 存储
 *   2. 分片直传（S3 兼容存储、大文件）：网站只负责签名，浏览器把每一片直接传到 S3，不占用网站流量和内存
 */
final class AdminDriveController
{
    const CHUNK = 8 * 1024 * 1024;   // S3 分片大小 8MB

    public static function index(): void
    {
        Auth::requireAdmin();
        $cats = Category::list('drive');
        $stats = [];
        foreach (DB::all('SELECT category_id, COUNT(*) AS n, COALESCE(SUM(size),0) AS s FROM ' . DB::t('drive_files') . ' GROUP BY category_id') as $r) {
            $stats[(int) $r['category_id']] = $r;
        }
        $catParam = (string) ($_GET['cat'] ?? '');
        $catId = $catParam === 'uncategorized' ? 0 : (int) $catParam;
        $typeFilter = (string) ($_GET['type'] ?? '');
        if (!in_array($typeFilter, ['image', 'av', 'doc', 'zip'], true)) {
            $typeFilter = '';
        }
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
        $w = '1 = 1';
        $p = [];
        if ($catParam === 'uncategorized') {
            $w .= ' AND f.category_id = 0';
        } elseif ($catId > 0) {
            $w .= ' AND f.category_id = ?';
            $p[] = $catId;
        } else {
            $catParam = '';
        }
        if ($typeFilter === 'image') {
            $w .= " AND f.file_type = 'image'";
        } elseif ($typeFilter === 'av') {
            $w .= " AND f.file_type IN ('audio', 'video')";
        } elseif ($typeFilter === 'doc') {
            $w .= " AND f.file_type IN ('pdf', 'doc', 'txt')";
        } elseif ($typeFilter === 'zip') {
            $w .= " AND f.file_type IN ('zip', 'app', 'file')";
        }
        if ($q !== '') {
            $like = '%' . Post::escapeLike($q) . '%';
            $w .= " AND (f.name LIKE ? ESCAPE '!' OR f.description LIKE ? ESCAPE '!' OR COALESCE(f.collection, '') LIKE ? ESCAPE '!')";
            $p[] = $like;
            $p[] = $like;
            $p[] = $like;
        }
        $perPage = 30;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $t = DB::t('drive_files');
        $groupExpr = "f.category_id, COALESCE(NULLIF(TRIM(f.collection), ''), ''), CASE WHEN COALESCE(NULLIF(TRIM(f.collection), ''), '') = '' THEN f.id ELSE 0 END";
        $totalUnits = (int) DB::val(
            "SELECT COUNT(*) FROM (SELECT 1 FROM {$t} f WHERE {$w} GROUP BY {$groupExpr}) ug",
            $p
        );
        $totalFiles = (int) DB::val("SELECT COUNT(*) FROM {$t} f WHERE {$w}", $p);
        $pages = max(1, (int) ceil($totalUnits / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;
        $unitRows = DB::all(
            "SELECT f.category_id AS grp_cat, COALESCE(NULLIF(TRIM(f.collection), ''), '') AS grp_col, "
            . "CASE WHEN COALESCE(NULLIF(TRIM(f.collection), ''), '') = '' THEN f.id ELSE 0 END AS grp_fid, "
            . "MAX(f.id) AS sort_id "
            . "FROM {$t} f WHERE {$w} GROUP BY {$groupExpr} ORDER BY sort_id DESC LIMIT {$perPage} OFFSET {$offset}",
            $p
        );

        $units = [];
        $unitByKey = [];
        $unitByLowerKey = [];
        $singleIds = [];
        $colConds = [];
        $colParams = [];
        foreach ($unitRows as $idx => $ur) {
            $gCat = (int) $ur['grp_cat'];
            $gCol = (string) $ur['grp_col'];
            $gFid = (int) $ur['grp_fid'];
            $units[$idx] = [
                'category_id' => $gCat,
                'collection'  => $gCol,
                'fid'         => $gFid,
                'items'       => [],
            ];
            if ($gFid > 0) {
                $singleIds[] = $gFid;
                $unitByKey['F:' . $gFid] = $idx;
            } else {
                $colConds[] = '(f.category_id = ? AND TRIM(f.collection) = ?)';
                $colParams[] = $gCat;
                $colParams[] = $gCol;
                $unitByKey['C:' . $gCat . "\0" . $gCol] = $idx;
                $unitByLowerKey['C:' . $gCat . "\0" . mb_strtolower($gCol, 'UTF-8')] = $idx;
            }
        }

        $allRows = [];
        if ($singleIds || $colConds) {
            $matchOr = [];
            $matchParams = $p;
            if ($singleIds) {
                $matchOr[] = 'f.id IN (' . implode(',', array_fill(0, count($singleIds), '?')) . ')';
                $matchParams = array_merge($matchParams, $singleIds);
            }
            if ($colConds) {
                $matchOr[] = '(' . implode(' OR ', $colConds) . ')';
                $matchParams = array_merge($matchParams, $colParams);
            }
            $allRows = DB::all(
                'SELECT f.*, c.name AS category_name, c.visibility AS category_visibility, s.name AS storage_name '
                . "FROM {$t} f LEFT JOIN " . DB::t('categories') . ' c ON c.id = f.category_id LEFT JOIN ' . DB::t('storages') . ' s ON s.id = f.storage_id '
                . 'WHERE (' . $w . ') AND (' . implode(' OR ', $matchOr) . ') ORDER BY f.id DESC',
                $matchParams
            );
            foreach ($allRows as $r) {
                $colTrim = trim((string) ($r['collection'] ?? ''));
                if ($colTrim === '') {
                    $uIdx = $unitByKey['F:' . (int) $r['id']] ?? null;
                } else {
                    $ck = 'C:' . (int) $r['category_id'] . "\0" . $colTrim;
                    $lck = 'C:' . (int) $r['category_id'] . "\0" . mb_strtolower($colTrim, 'UTF-8');
                    $uIdx = $unitByKey[$ck] ?? ($unitByLowerKey[$lck] ?? null);
                }
                if ($uIdx !== null) {
                    $units[$uIdx]['items'][] = $r;
                }
            }
        }

        $displayUnits = [];
        $hasCollections = false;
        foreach ($units as $u) {
            $items = $u['items'];
            if (!$items) {
                continue;
            }
            if ($u['collection'] !== '' && count($items) >= 2) {
                DriveFile::sortCollectionItems($items);
                $hasCollections = true;
                $totalSize = 0;
                $totalDl = 0;
                $hiddenCnt = 0;
                $latestAt = '';
                $storagesUsed = [];
                foreach ($items as $it) {
                    $totalSize += (int) ($it['size'] ?? 0);
                    $totalDl += (int) ($it['downloads'] ?? 0);
                    if (!empty($it['is_hidden'])) {
                        $hiddenCnt++;
                    }
                    $ca = (string) ($it['created_at'] ?? '');
                    if ($ca > $latestAt) {
                        $latestAt = $ca;
                    }
                    $sn = (string) ($it['storage_name'] ?: '（已删除）');
                    $storagesUsed[$sn] = true;
                }
                $first = $items[0];
                $storeSummary = count($storagesUsed) === 1 ? (string) array_key_first($storagesUsed) : ('多存储（' . count($storagesUsed) . '）');
                $displayUnits[] = [
                    'is_collection'       => true,
                    'collection'          => $u['collection'],
                    'category_id'         => (int) $first['category_id'],
                    'category_name'       => (string) ($first['category_name'] ?? ''),
                    'category_visibility' => (string) ($first['category_visibility'] ?? 'public'),
                    'total_size'          => $totalSize,
                    'total_downloads'     => $totalDl,
                    'hidden_count'        => $hiddenCnt,
                    'storage_name'        => $storeSummary,
                    'latest_at'           => $latestAt,
                    'items'               => $items,
                ];
            } else {
                foreach ($items as $it) {
                    $displayUnits[] = [
                        'is_collection' => false,
                        'file'          => $it,
                    ];
                }
            }
        }

        $result = [
            'rows'        => $allRows,
            'units'       => $displayUnits,
            'total'       => $totalFiles,
            'total_units' => $totalUnits,
            'page'        => $page,
            'pages'       => $pages,
        ];
        $collectionsByCat = [];
        foreach (DB::all("SELECT DISTINCT category_id, collection FROM " . DB::t('drive_files') . " WHERE collection IS NOT NULL AND collection <> '' ORDER BY collection ASC") as $cr) {
            $collectionsByCat[(int) $cr['category_id']][] = (string) $cr['collection'];
        }
        try {
            list($st, $root) = Storage::forBusiness('drive', false);
        } catch (Throwable $e) {
            $st = null;
            $root = '/drive/';
        }
        View::render('admin/drive', [
            'title' => View::title('网盘管理', true), 'page' => 'admin/drive', 'active' => 'admin/drive',
            'meta' => FrontController::meta()['admin/drive'], 'cats' => $cats, 'stats' => $stats, 'result' => $result,
            'catId' => $catId, 'catParam' => $catParam, 'typeFilter' => $typeFilter, 'q' => $q, 'root' => $root, 'store' => $st, 'maxUpload' => Upload::maxBytes(),
            'storages' => Storage::all(), 'boundStorageId' => $st ? (int) $st['id'] : 0,
            'total' => (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('drive_files')),
            'hasCollections' => $hasCollections,
            'collectionsByCat' => $collectionsByCat,
            'companionLrcIds' => DriveFile::companionLrcIds($allRows),
            'tab' => in_array($_GET['tab'] ?? '', ['files', 'category'], true) ? $_GET['tab'] : 'files',
        ], 'admin');
    }

    // ---------- 分类 ----------
    public static function catSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        if ($id && !Category::find($id, 'drive')) {
            Api::fail('分类不存在', 404);
        }
        list($data, $err) = Category::validate('drive', $_POST, $id);
        if ($err) {
            Api::fail($err);
        }
        $data['visibility'] = ($_POST['visibility'] ?? '') === 'private' ? 'private' : 'public';
        try {
            $path = trim((string) ($_POST['path'] ?? ''));
            $data['path'] = $path === '' ? $data['slug'] . '/' : ltrim(StoragePath::dir($path), '/');
        } catch (RuntimeException $e) {
            Api::fail('存储路径：' . $e->getMessage());
        }
        if ($id) {
            Category::update($id, $data);
            $isPriv = $data['visibility'] === 'private';
            foreach (DB::all('SELECT storage_id, path FROM ' . DB::t('drive_files') . ' WHERE category_id = ?', [$id]) as $df) {
                Storage::syncPrivacy((int) $df['storage_id'], (string) $df['path'], $isPriv);
            }
            Api::ok([], '分类已更新');
        }
        $newId = Category::create('drive', ['name' => $data['name'], 'slug' => $data['slug'], 'sort' => $data['sort'], 'path' => $data['path']]);
        DB::update('categories', ['visibility' => $data['visibility']], 'id = ?', [$newId]);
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
        $files = DB::all("SELECT storage_id, path FROM " . DB::t('drive_files') . " WHERE category_id IN ({$in})", $ids);
        DB::tx(function () use ($ids, $in) {
            DB::update('drive_files', ['category_id' => 0], "category_id IN ({$in})", $ids);
            DB::delete('categories', "type = 'drive' AND id IN ({$in})", $ids);
        });
        foreach ($files as $df) {
            Storage::syncPrivacy((int) $df['storage_id'], (string) $df['path'], false);
        }
        Api::ok([], '分类已删除，其下文件变为「未分类」');
    }

    // ---------- 上传 ----------
    private static function target(int $catId): array
    {
        $cat = $catId ? Category::find($catId, 'drive') : null;
        return [$cat ? (int) $cat['id'] : 0, (string) ($cat['path'] ?? 'uncategorized/')];
    }

    private static function cleanCollection($raw): ?string
    {
        $v = mb_substr(trim((string) $raw), 0, 120, 'UTF-8');
        return $v === '' ? null : $v;
    }

    /**
     * 新上传的文件不单独设权限：一律记为「公开」，实际是否可见由所属分类决定
     * （分类设为私有 → 分类下所有文件访客都看不到）。上传后如需单独加密，可在文件编辑里改。
     */
    private static function record(int $catId, int $sid, string $path, string $name, int $size, string $mime, ?array $perm = null): int
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        list($vis, $hash) = $perm ?? ['public', null];
        return DB::insert('drive_files', [
            'category_id' => $catId, 'storage_id' => $sid, 'path' => $path, 'path_hash' => StoragePath::hash($path), 'name' => $name, 'size' => $size, 'mime' => mb_substr($mime, 0, 100),
            'file_type' => Upload::kind($ext, $mime), 'collection' => self::cleanCollection($_POST['collection'] ?? ''), 'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 5000),
            'visibility' => $vis, 'password_hash' => $hash, 'downloads' => 0, 'share_token' => null,
            'sort' => 0, 'is_hidden' => 0, 'comment_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** 普通上传（单个文件） */
    public static function upload(): void
    {
        Api::admin();
        @set_time_limit(0);
        $files = Upload::files('file');
        if (!$files) {
            Api::fail('没有收到文件，可能超过了服务器上传上限（' . ini_get('upload_max_filesize') . '）');
        }
        $f = $files[0];
        list($catId, $sub) = self::target(Api::int('category_id'));
        try {
            list(, $mime) = Upload::check($f, false);
            Upload::checkWebSafe((string) $f['name'], $mime);
            list($sid, $path, $final) = Storage::upload('drive', $sub, $f['tmp'], (string) $f['name'], $mime);
            $cat = $catId ? Category::find($catId, 'drive') : null;
            Storage::syncPrivacy($sid, $path, ($cat['visibility'] ?? 'public') === 'private');
        } catch (Throwable $e) {
            Api::fail('「' . $f['name'] . '」上传失败：' . $e->getMessage());
        }
        $id = self::record($catId, $sid, $path, $final, (int) $f['size'], $mime);
        Api::ok(['id' => $id, 'name' => $final], $final === StoragePath::filename((string) $f['name']) ? '已上传' : '已上传（同名文件已存在，改名为 ' . $final . '）');
    }

    /** 分片直传第 1 步：判断能否直传，能的话返回每一片的签名地址 */
    public static function multipartInit(): void
    {
        Api::admin();
        $name = StoragePath::filename((string) ($_POST['name'] ?? ''));
        $size = (int) ($_POST['size'] ?? 0);
        $mime = mb_substr((string) ($_POST['mime'] ?? 'application/octet-stream'), 0, 100) ?: 'application/octet-stream';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        try {
            Upload::checkWebSafe($name, $mime);
        } catch (RuntimeException $e) {
            Api::fail($e->getMessage());
        }
        if ($size <= 0) {
            Api::fail('文件大小无效');
        }
        list($row, $root) = Storage::forBusiness('drive');
        if ($row['type'] !== 's3') {
            Api::ok(['direct' => false], '');   // 不是 S3：前端改走普通上传
        }
        list($catId, $sub) = self::target(Api::int('category_id'));
        $drv = Storage::driver((int) $row['id']);
        $dir = StoragePath::dir($root . '/' . $sub);
        $final = $name;
        $base = pathinfo($name, PATHINFO_FILENAME);
        for ($i = 1; $drv->exists($dir . $final) && $i < 50; $i++) {
            $final = $base . '(' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
        }
        $path = $dir . $final;
        $vis = 'public';   // 权限跟随分类
        $hash = null;
        $parts = (int) ceil($size / self::CHUNK);
        if ($parts > 10000) {
            Api::fail('文件过大');
        }
        $uploadId = $drv->multipartInit($path, $mime);
        $urls = [];
        for ($n = 1; $n <= $parts; $n++) {
            $urls[] = $drv->multipartPartUrl($path, $uploadId, $n, 6 * 3600);
        }
        // 把这次上传的信息记在会话里，完成时校验，防止伪造
        $token = bin2hex(random_bytes(8));
        $_SESSION['mp'][$token] = ['sid' => (int) $row['id'], 'path' => $path, 'name' => $final, 'size' => $size, 'mime' => $mime, 'cat' => $catId, 'upload_id' => $uploadId, 'parts' => $parts,
            'vis' => $vis, 'hash' => $hash, 'collection' => self::cleanCollection($_POST['collection'] ?? ''), 'desc' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 5000)];
        Api::ok(['direct' => true, 'token' => $token, 'chunk' => self::CHUNK, 'urls' => $urls], '');
    }

    /** 分片直传第 2 步：浏览器传完所有分片后，把每片的 ETag 交给网站合并 */
    public static function multipartDone(): void
    {
        Api::admin();
        $token = (string) ($_POST['token'] ?? '');
        $mp = $_SESSION['mp'][$token] ?? null;
        if (!$mp) {
            Api::fail('上传会话已失效，请重新上传');
        }
        $etags = json_decode((string) ($_POST['etags'] ?? '[]'), true);
        if (!is_array($etags) || count($etags) !== (int) $mp['parts']) {
            Api::fail('分片数量不完整');
        }
        $parts = [];
        foreach (array_values($etags) as $i => $tag) {
            $parts[$i + 1] = (string) $tag;
        }
        $drv = Storage::driver((int) $mp['sid']);
        try {
            $drv->multipartComplete($mp['path'], $mp['upload_id'], $parts);
        } catch (Throwable $e) {
            $drv->multipartAbort($mp['path'], $mp['upload_id']);
            unset($_SESSION['mp'][$token]);
            Api::fail('合并失败：' . $e->getMessage());
        }
        unset($_SESSION['mp'][$token]);
        $_POST['collection'] = (string) ($mp['collection'] ?? '');
        $_POST['description'] = $mp['desc'];
        $id = self::record((int) $mp['cat'], (int) $mp['sid'], $mp['path'], $mp['name'], (int) $mp['size'], $mp['mime'], [$mp['vis'], $mp['hash']]);
        Api::ok(['id' => $id, 'name' => $mp['name']], '已上传');
    }

    public static function multipartAbort(): void
    {
        Api::admin();
        $token = (string) ($_POST['token'] ?? '');
        $mp = $_SESSION['mp'][$token] ?? null;
        if ($mp) {
            try {
                Storage::driver((int) $mp['sid'])->multipartAbort($mp['path'], $mp['upload_id']);
            } catch (Throwable $e) {
                App::log('取消分片上传失败：' . $e->getMessage());
            }
            unset($_SESSION['mp'][$token]);
        }
        Api::ok([], '已取消');
    }

    // ---------- 文件 ----------
    public static function fileSave(): void
    {
        Api::admin();
        $f = DB::one('SELECT * FROM ' . DB::t('drive_files') . ' WHERE id = ?', [Api::int('id')]);
        if (!$f) {
            Api::fail('文件不存在', 404);
        }
        // 文件不单独设权限，跟随分类
        $vis = 'public';
        $hash = null;
        $name = StoragePath::filename((string) ($_POST['name'] ?? $f['name']));
        $catId = Api::int('category_id');
        if ($catId && !Category::find($catId, 'drive')) {
            $catId = (int) $f['category_id'];
        }
        DB::update('drive_files', [
            'name' => $name, 'category_id' => $catId, 'collection' => self::cleanCollection($_POST['collection'] ?? ''), 'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 5000),
            'visibility' => $vis, 'password_hash' => $hash, 'sort' => Api::int('sort'), 'is_hidden' => !empty($_POST['is_hidden']) ? 1 : 0, 'updated_at' => now(),
        ], 'id = ?', [$f['id']]);
        $cat = $catId ? Category::find($catId, 'drive') : null;
        Storage::syncPrivacy((int) $f['storage_id'], (string) $f['path'], ($cat['visibility'] ?? 'public') === 'private');
        Api::ok([], '文件信息已保存（显示名称已改，存储中的文件名不变）');
    }

    /** 异步切换网盘文件隐藏/显示状态 */
    public static function fileToggleHidden(): void
    {
        Api::admin();
        $id = Api::int('id');
        $f = DB::one('SELECT id, is_hidden FROM ' . DB::t('drive_files') . ' WHERE id = ?', [$id]);
        if (!$f) {
            Api::fail('文件不存在', 404);
        }
        $next = empty($f['is_hidden']) ? 1 : 0;
        DB::update('drive_files', ['is_hidden' => $next, 'updated_at' => now()], 'id = ?', [$id]);
        Api::ok(['id' => $id, 'is_hidden' => $next], $next ? '已设为隐藏（仅管理员可见）' : '已恢复前台显示');
    }

    public static function fileDelete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选文件');
        }
        $deleteSource = ($_POST['delete_source'] ?? '') === '1';
        $in = Api::in($ids);
        $rows = DB::all("SELECT id, storage_id, path FROM " . DB::t('drive_files') . " WHERE id IN ({$in})", $ids);
        DB::tx(function () use ($ids, $in) {
            DB::delete('comments', "target_type = 'drive' AND target_id IN ({$in})", $ids);
            DB::delete('drive_files', "id IN ({$in})", $ids);
        });
        $deletedSrc = 0;
        if ($deleteSource) {
            foreach ($rows as $r) {
                if (Storage::deleteIfUnused((int) $r['storage_id'], (string) $r['path'])) {
                    $deletedSrc++;
                }
            }
        }
        $msg = '已删除 ' . count($ids) . ' 个文件记录'
            . ($deleteSource ? '（已同步清理 ' . $deletedSrc . ' 个未被引用的源文件）' : '（存储中的文件保留）');
        Api::ok([], $msg);
    }

    // ---------- 从存储认领 / 递归导入 ----------
    private static function claimDriveFile(int $sid, int $catId, bool $isPrivCat, string $rawPath, int $size, ?string $collection, string $desc = ''): string
    {
        $path = StoragePath::clean($rawPath);
        $name = basename($path);
        if ($name === '' || $name === '/') {
            return 'denied';
        }
        try {
            Upload::checkWebSafe($name, '');
        } catch (RuntimeException $e) {
            return 'denied';
        }
        $hash = StoragePath::hash($path);
        if (DB::val('SELECT id FROM ' . DB::t('drive_files') . ' WHERE storage_id = ? AND path_hash = ?', [$sid, $hash])) {
            return 'skipped';
        }
        $drv = Storage::driver($sid);
        if ($size <= 0 && $drv instanceof LocalDriver) {
            $abs = $drv->localFile($path);
            if ($abs !== null) {
                $size = (int) @filesize($abs);
            }
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = Storage::mimeOf($name);
        Storage::syncPrivacy($sid, $path, $isPrivCat);
        DB::insert('drive_files', [
            'category_id'   => $catId,
            'storage_id'    => $sid,
            'path'          => $path,
            'path_hash'     => $hash,
            'name'          => mb_substr($name, 0, 255),
            'size'          => max(0, $size),
            'mime'          => mb_substr($mime, 0, 100),
            'file_type'     => Upload::kind($ext, $mime),
            'collection'    => $collection,
            'description'   => mb_substr(trim($desc), 0, 5000),
            'visibility'    => 'public',
            'password_hash' => null,
            'downloads'     => 0,
            'share_token'   => null,
            'sort'          => 0,
            'is_hidden'     => 0,
            'comment_count' => 0,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
        return 'imported';
    }

    /** 提取路径集合中各目录下的音频主名索引 [dir => [stem => true]] */
    private static function collectBatchAudioStems(array $paths): array
    {
        $audioExt = ['mp3' => true, 'flac' => true, 'wav' => true, 'm4a' => true, 'ogg' => true, 'aac' => true];
        $map = [];
        foreach ($paths as $rawPath) {
            try {
                $clean = StoragePath::clean((string) $rawPath);
            } catch (Throwable $e) {
                continue;
            }
            $base = basename($clean);
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if (isset($audioExt[$ext])) {
                $dir = str_replace('\\', '/', dirname($clean));
                $stem = mb_strtolower(pathinfo($base, PATHINFO_FILENAME), 'UTF-8');
                if ($stem !== '') {
                    $map[$dir][$stem] = true;
                }
            }
        }
        return $map;
    }

    /** 判断 .lrc 文件是否属于同目录音频的伴生歌词（同批扫描或存储同目录已存在同名音频时默认跳过） */
    private static function isCompanionLrcImport(int $sid, string $rawPath, array $batchAudioByDir, array &$dirAudioCache, bool $allowDirList): bool
    {
        try {
            $clean = StoragePath::clean($rawPath);
        } catch (Throwable $e) {
            return false;
        }
        $base = basename($clean);
        if (strtolower(pathinfo($base, PATHINFO_EXTENSION)) !== 'lrc') {
            return false;
        }
        $stem = mb_strtolower(pathinfo($base, PATHINFO_FILENAME), 'UTF-8');
        if ($stem === '') {
            return false;
        }
        $dir = str_replace('\\', '/', dirname($clean));
        if (!empty($batchAudioByDir[$dir][$stem])) {
            return true;
        }
        if (!$allowDirList) {
            return false;
        }
        if (!array_key_exists($dir, $dirAudioCache)) {
            $dirAudioCache[$dir] = [];
            $audioExt = ['mp3' => true, 'flac' => true, 'wav' => true, 'm4a' => true, 'ogg' => true, 'aac' => true];
            try {
                $listDir = ($dir === '' || $dir === '.') ? '/' : $dir;
                $res = Storage::driver($sid)->list($listDir);
                foreach ($res['files'] ?? [] as $f) {
                    $fn = (string) ($f['name'] ?? basename((string) ($f['path'] ?? '')));
                    $fext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                    if (isset($audioExt[$fext])) {
                        $fstem = mb_strtolower(pathinfo($fn, PATHINFO_FILENAME), 'UTF-8');
                        if ($fstem !== '') {
                            $dirAudioCache[$dir][$fstem] = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                // 目录列举失败时不阻断正常入库
            }
        }
        return !empty($dirAudioCache[$dir][$stem]);
    }

    /** 勾选多个已有存储文件直接认领入库 */
    public static function importFiles(): void
    {
        Api::admin();
        $sid = Api::int('storage_id');
        if (!$sid || !Storage::find($sid)) {
            Api::fail('请选择有效的存储实例');
        }
        list($catId) = self::target(Api::int('category_id'));
        $cat = $catId ? Category::find($catId, 'drive') : null;
        $isPriv = ($cat['visibility'] ?? 'public') === 'private';
        $collection = self::cleanCollection($_POST['collection'] ?? '');
        $desc = (string) ($_POST['description'] ?? '');

        $items = json_decode((string) ($_POST['items'] ?? '[]'), true);
        if (!is_array($items) || !$items) {
            Api::fail('请先勾选要入库的文件');
        }
        if (count($items) > 500) {
            Api::fail('单次最多认领 500 个文件');
        }

        $batchPaths = [];
        foreach ($items as $it) {
            if (is_array($it) && !empty($it['path'])) {
                $batchPaths[] = (string) $it['path'];
            }
        }
        $batchAudioByDir = self::collectBatchAudioStems($batchPaths);
        $dirAudioCache = [];

        $imported = 0;
        $skipped = 0;
        $skippedLrc = 0;
        $denied = 0;
        foreach ($items as $it) {
            if (!is_array($it) || empty($it['path'])) {
                continue;
            }
            $itPath = (string) $it['path'];
            if (self::isCompanionLrcImport($sid, $itPath, $batchAudioByDir, $dirAudioCache, true)) {
                $skippedLrc++;
                continue;
            }
            try {
                $res = self::claimDriveFile($sid, $catId, $isPriv, $itPath, (int) ($it['size'] ?? 0), $collection, $desc);
            } catch (Throwable $e) {
                $denied++;
                continue;
            }
            if ($res === 'imported') {
                $imported++;
            } elseif ($res === 'skipped') {
                $skipped++;
            } else {
                $denied++;
            }
        }
        $msg = '认领入库完成：新增 ' . $imported . ' 个'
            . ($skipped ? '，跳过已入库 ' . $skipped . ' 个' : '')
            . ($skippedLrc ? '，跳过伴生歌词 ' . $skippedLrc . ' 个' : '')
            . ($denied ? '，拦截高危/无效文件 ' . $denied . ' 个' : '');
        Api::ok(['imported' => $imported, 'skipped' => $skipped, 'skipped_lrc' => $skippedLrc, 'denied' => $denied], $msg);
    }

    /** 选中目录递归扫描并作为合集一键入库 */
    public static function importDir(): void
    {
        Api::admin();
        @set_time_limit(120);
        $sid = Api::int('storage_id');
        if (!$sid || !Storage::find($sid)) {
            Api::fail('请选择有效的存储实例');
        }
        try {
            $dir = StoragePath::dir((string) ($_POST['dir'] ?? '/'));
        } catch (RuntimeException $e) {
            Api::fail('目录路径无效：' . $e->getMessage());
        }
        if ($dir === '/') {
            Api::fail('请选择具体的子文件夹进行合集导入');
        }
        list($catId) = self::target(Api::int('category_id'));
        $cat = $catId ? Category::find($catId, 'drive') : null;
        $isPriv = ($cat['visibility'] ?? 'public') === 'private';

        $collection = self::cleanCollection($_POST['collection'] ?? '');
        if ($collection === null) {
            $collection = self::cleanCollection(basename(rtrim($dir, '/')));
        }
        $desc = (string) ($_POST['description'] ?? '');

        try {
            $files = Storage::listRecursive($sid, $dir, 1000);
        } catch (Throwable $e) {
            Api::fail('扫描目录失败：' . $e->getMessage());
        }
        if (!$files) {
            Api::fail('该目录下没有可导入的文件');
        }

        $batchAudioByDir = self::collectBatchAudioStems(array_column($files, 'path'));
        $dirAudioCache = [];

        $imported = 0;
        $skipped = 0;
        $skippedLrc = 0;
        $denied = 0;
        foreach ($files as $f) {
            $fpath = (string) ($f['path'] ?? '');
            if (self::isCompanionLrcImport($sid, $fpath, $batchAudioByDir, $dirAudioCache, false)) {
                $skippedLrc++;
                continue;
            }
            try {
                $res = self::claimDriveFile($sid, $catId, $isPriv, $fpath, (int) ($f['size'] ?? 0), $collection, $desc);
            } catch (Throwable $e) {
                $denied++;
                continue;
            }
            if ($res === 'imported') {
                $imported++;
            } elseif ($res === 'skipped') {
                $skipped++;
            } else {
                $denied++;
            }
        }
        $msg = '目录递归入库完成：新增 ' . $imported . ' 个'
            . ($collection !== null ? '（合集：' . $collection . '）' : '')
            . ($skipped ? '，跳过已入库 ' . $skipped . ' 个' : '')
            . ($skippedLrc ? '，跳过伴生歌词 ' . $skippedLrc . ' 个' : '')
            . ($denied ? '，拦截高危文件 ' . $denied . ' 个' : '');
        Api::ok(['imported' => $imported, 'skipped' => $skipped, 'skipped_lrc' => $skippedLrc, 'denied' => $denied, 'collection' => $collection], $msg);
    }

    public static function fileMove(): void
    {
        Api::admin();
        $ids = Api::ids();
        $catId = Api::int('category_id');
        if (!$ids) {
            Api::fail('请先勾选文件');
        }
        if ($catId && !Category::find($catId, 'drive')) {
            Api::fail('目标分类不存在');
        }
        $cat = $catId ? Category::find($catId, 'drive') : null;
        $isPriv = ($cat['visibility'] ?? 'public') === 'private';
        foreach (DB::all('SELECT storage_id, path FROM ' . DB::t('drive_files') . ' WHERE id IN (' . Api::in($ids) . ')', $ids) as $df) {
            Storage::syncPrivacy((int) $df['storage_id'], (string) $df['path'], $isPriv);
        }
        DB::update('drive_files', ['category_id' => $catId, 'updated_at' => now()], 'id IN (' . Api::in($ids) . ')', $ids);
        Api::ok([], '已移动（只修改分类，存储中的文件位置不变）');
    }
}
