<?php
/**
 * 后台：相册分类 / 相册 / 照片
 */
final class AdminAlbumController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $t = DB::t('albums');
        $cats = Category::list('album');
        $stats = [];
        foreach (DB::all("SELECT category_id, COUNT(*) AS n, COALESCE(SUM(photo_count),0) AS p FROM {$t} GROUP BY category_id") as $r) {
            $stats[(int) $r['category_id']] = $r;
        }
        $albums = DB::all("SELECT a.*, c.name AS category_name, " . Album::firstPhotoSql('a', false) . " FROM {$t} a LEFT JOIN " . DB::t('categories') . ' c ON c.id = a.category_id ORDER BY a.album_date DESC, a.id DESC');
        // 照片管理：先分类再相册的二级联动 + 关键词筛选
        $photoCat = (int) ($_GET['cat'] ?? 0);
        $albumId = (int) ($_GET['album'] ?? 0);
        if ($albumId > 0) {
            $matchedAlbum = null;
            foreach ($albums as $a) {
                if ((int) $a['id'] === $albumId) {
                    $matchedAlbum = $a;
                    break;
                }
            }
            if (!$matchedAlbum) {
                $albumId = 0;
            } elseif ($photoCat <= 0) {
                $photoCat = (int) $matchedAlbum['category_id'];
            } elseif ((int) $matchedAlbum['category_id'] !== $photoCat) {
                $albumId = 0;
            }
        }
        $photoQ = mb_substr(trim((string) ($_GET['pq'] ?? '')), 0, 50);
        $pw = '1 = 1';
        $pp = [];
        if ($photoCat > 0) {
            $pw .= ' AND a.category_id = ?';
            $pp[] = $photoCat;
        }
        if ($albumId > 0) {
            $pw .= ' AND p.album_id = ?';
            $pp[] = $albumId;
        }
        if ($photoQ !== '') {
            $like = '%' . Post::escapeLike($photoQ) . '%';
            $pw .= " AND (p.title LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!' OR a.title LIKE ? ESCAPE '!')";
            $pp[] = $like;
            $pp[] = $like;
            $pp[] = $like;
        }
        $photoPage = DB::paginate('SELECT p.*, a.title AS album_title, a.cover_photo_id',
            'FROM ' . DB::t('photos') . ' p JOIN ' . $t . ' a ON a.id = p.album_id WHERE ' . $pw . ' ORDER BY a.album_date DESC, p.album_id DESC, p.sort ASC, p.id ASC',
            $pp, max(1, (int) ($_GET['page'] ?? 1)), 60);
        try {
            list($st, $root) = Storage::forBusiness('album', false);
            $storeName = $st['name'];
            $storeId = (int) $st['id'];
        } catch (Throwable $e) {
            $root = '/albums/';
            $storeName = '未配置';
            $storeId = 0;
        }
        View::render('admin/albums', [
            'title' => View::title('相册管理', true), 'page' => 'admin/albums', 'active' => 'admin/albums',
            'meta' => FrontController::meta()['admin/albums'],
            'cats' => $cats, 'stats' => $stats, 'albums' => $albums,
            'photoCat' => $photoCat, 'albumId' => $albumId, 'photoQ' => $photoQ, 'photoPage' => $photoPage,
            'photoTotal' => (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('photos')),
            'root' => $root, 'storeName' => $storeName, 'storeId' => $storeId, 'maxUpload' => Upload::maxBytes(),
            'storages' => Storage::all(), 'boundStorageId' => $storeId,
            'tab' => in_array($_GET['tab'] ?? '', ['category', 'album', 'photo'], true) ? $_GET['tab'] : 'album',
        ], 'admin');
    }

    // ---------- 分类 ----------
    public static function catSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        if ($id && !Category::find($id, 'album')) {
            Api::fail('分类不存在', 404);
        }
        list($data, $err) = Category::validate('album', $_POST, $id);
        if ($err) {
            Api::fail($err);
        }
        try {
            $path = trim((string) ($_POST['path'] ?? ''));
            $data['path'] = $path === '' ? $data['slug'] . '/' : ltrim(StoragePath::dir($path), '/');
        } catch (RuntimeException $e) {
            Api::fail('存储路径：' . $e->getMessage());
        }
        if ($id) {
            Category::update($id, $data);
            Api::ok(['id' => $id], '分类已更新（已上传的照片仍在原目录，新照片存到新目录）');
        }
        Api::ok(['id' => Category::create('album', $data)], '分类已添加');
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
            DB::update('albums', ['category_id' => 0], "category_id IN ({$in})", $ids);
            DB::delete('categories', "type = 'album' AND id IN ({$in})", $ids);
        });
        Api::ok([], '分类已删除，其下相册变为「未分类」');
    }

    // ---------- 相册 ----------
    public static function save(): void
    {
        Api::admin();
        $id = Api::int('id');
        $old = $id ? Album::find($id) : null;
        if ($id && !$old) {
            Api::fail('相册不存在', 404);
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 100) {
            Api::fail('相册名称为 1–100 字');
        }
        $rawSlug = trim((string) ($_POST['slug'] ?? ''));
        if ($rawSlug === '' && $old && (string) $old['slug'] !== '') {
            $slug = (string) $old['slug'];
        } else {
            $slug = StoragePath::slugSegment($rawSlug);
            if ($slug === '') {
                $slug = 'album-' . date('Ymd') . '-' . bin2hex(random_bytes(2));
            }
            if (ctype_digit($slug)) {
                $slug = 'a-' . $slug;
            }
        }
        if ((int) DB::val('SELECT COUNT(*) FROM ' . DB::t('albums') . ' WHERE slug = ? AND id <> ?', [$slug, $id]) > 0) {
            Api::fail('英文标识「' . $slug . '」已被其他相册使用');
        }
        $catId = Api::int('category_id');
        if ($catId && !Category::find($catId, 'album')) {
            $catId = 0;
        }
        try {
            $sub = trim((string) ($_POST['subdir'] ?? ''));
            if ($sub === '' && $old && (string) $old['subdir'] !== '') {
                $subdir = (string) $old['subdir'];
            } else {
                $subdir = $sub === '' ? $slug . '/' : ltrim(StoragePath::dir($sub), '/');
            }
        } catch (RuntimeException $e) {
            Api::fail('相册子目录：' . $e->getMessage());
        }
        $dateIn = trim((string) ($_POST['date'] ?? ''));
        $timeIn = trim((string) ($_POST['time'] ?? ''));
        $legacyIn = trim((string) ($_POST['album_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateIn)) {
            $tStr = preg_match('/^\d{2}:\d{2}$/', $timeIn) ? $timeIn : '00:00';
            $date = Time::toUtc($dateIn . ' ' . $tStr) ?: now();
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/', $legacyIn)) {
            $date = Time::toUtc($legacyIn) ?: now();
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $legacyIn)) {
            $date = Time::toUtc($legacyIn . ' 00:00') ?: now();
        } elseif (preg_match('/^\d{4}-\d{2}$/', $legacyIn)) {
            $date = $legacyIn;
        } else {
            $date = $old && !empty($old['album_date']) ? (string) $old['album_date'] : now();
        }
        list($vis, $hash) = Access::fromForm($old);
        $coverUrl = trim((string) ($_POST['cover_url'] ?? ''));
        if ($coverUrl !== '' && Markdown::safeUrl($coverUrl) === '') {
            $coverUrl = '';
        }
        $coverId = Api::int('cover_photo_id');
        if ($coverId && (!$id || !DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE id = ? AND album_id = ?', [$coverId, $id]))) {
            $coverId = 0;
        }
        $data = [
            'title' => $title, 'slug' => $slug, 'category_id' => $catId, 'subdir' => $subdir, 'album_date' => $date,
            'location' => mb_substr(trim((string) ($_POST['location'] ?? '')), 0, 100),
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 2000),
            'cover_photo_id' => $coverId, 'cover_url' => mb_substr($coverUrl, 0, 500),
            'visibility' => $vis, 'password_hash' => $hash, 'sort' => Api::int('sort'), 'updated_at' => now(),
        ];
        if ($old) {
            DB::update('albums', $data, 'id = ?', [$id]);
            if ((string) $old['visibility'] !== $vis) {
                $isPriv = $vis !== 'public';
                foreach (DB::all('SELECT storage_id, path, thumb_path FROM ' . DB::t('photos') . ' WHERE album_id = ?', [$id]) as $ph) {
                    Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['path'], $isPriv);
                    if (!empty($ph['thumb_path'])) {
                        Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['thumb_path'], $isPriv);
                    }
                }
            }
        } else {
            $data['created_at'] = now();
            $data['photo_count'] = 0;
            $data['comment_count'] = 0;
            $id = DB::insert('albums', $data);
        }
        Api::ok(['id' => $id], '相册已保存');
    }

    public static function delete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选相册');
        }
        $deleteSource = ($_POST['delete_source'] ?? '') === '1';
        $in = Api::in($ids);
        $photos = DB::all("SELECT storage_id, path, thumb_path FROM " . DB::t('photos') . " WHERE album_id IN ({$in})", $ids);
        DB::tx(function () use ($ids, $in) {
            DB::delete('photos', "album_id IN ({$in})", $ids);
            DB::delete('comments', "target_type = 'album' AND target_id IN ({$in})", $ids);
            DB::delete('albums', "id IN ({$in})", $ids);
        });
        $deletedSrc = 0;
        foreach ($photos as $ph) {
            $sid = (int) $ph['storage_id'];
            $path = (string) $ph['path'];
            $thumb = (string) ($ph['thumb_path'] ?? '');
            if ($thumb !== '' && $thumb !== $path) {
                Storage::deleteIfUnused($sid, $thumb);
            }
            if ($deleteSource && Storage::deleteIfUnused($sid, $path)) {
                $deletedSrc++;
            }
        }
        $msg = '已删除 ' . count($ids) . ' 个相册'
            . ($deleteSource ? '（已同步清理 ' . $deletedSrc . ' 个未被引用的源文件）' : '（存储中的照片原图保留，系统缩略图已清理）');
        Api::ok([], $msg);
    }

    // ---------- 照片 ----------

    /** 上传：一次一张（前端逐张上传并显示进度），自动生成缩略图、读取 EXIF */
    public static function upload(): void
    {
        Api::admin();
        @set_time_limit(300);
        $album = Album::find(Api::int('album_id'));
        if (!$album) {
            Api::fail('请先选择相册');
        }
        $files = Upload::files('file');
        if (!$files) {
            Api::fail('没有收到文件，可能超过了服务器上传上限（' . ini_get('upload_max_filesize') . '）');
        }
        $f = $files[0];
        $thumb = null;
        $webpTmp = null;
        $cleanTmp = null;
        try {
            list(, $mime) = Upload::check($f, true);
            $exif = Image::exif($f['tmp']);
            list($w, $h) = Image::size($f['tmp']);
            $thumb = Image::thumb($f['tmp'], 800);
            $sub = Album::dir($album);
            $uploadFile = $f['tmp'];
            $uploadName = (string) $f['name'];
            $uploadMime = $mime;
            $fileSize = (int) $f['size'];
            $webpTmp = Image::toWebp($f['tmp'], 85);
            if ($webpTmp !== null) {
                $uploadFile = $webpTmp;
                $fileSize = (int) filesize($webpTmp);
                $uploadName = Image::webpFilename($uploadName);
                $uploadMime = 'image/webp';
                list($ww, $wh) = Image::size($webpTmp);
                if ($ww > 0 && $wh > 0) {
                    $w = $ww;
                    $h = $wh;
                }
            } else {
                $cleanTmp = Image::stripGps($f['tmp']);
                if ($cleanTmp !== null) {
                    $uploadFile = $cleanTmp;
                    $fileSize = (int) filesize($cleanTmp);
                    list($cw, $ch) = Image::size($uploadFile);
                    if ($cw > 0 && $ch > 0) {
                        $w = $cw;
                        $h = $ch;
                    }
                }
            }
            $isPrivAlbum = ($album['visibility'] ?? 'public') !== 'public';
            list($sid, $path, $final) = Storage::upload('album', $sub, $uploadFile, $uploadName, $uploadMime);
            Storage::syncPrivacy($sid, $path, $isPrivAlbum);
            $thumbPath = null;
            if ($thumb) {
                // 缩略图放在相册目录下的 _thumbs/ 子目录
                $thumbName = pathinfo($final, PATHINFO_FILENAME) . '.webp';
                list(, $thumbPath) = Storage::upload('album', $sub . '/_thumbs', $thumb, $thumbName, 'image/webp');
                Storage::syncPrivacy($sid, $thumbPath, $isPrivAlbum);
            }
        } catch (Throwable $e) {
            Api::fail('「' . $f['name'] . '」上传失败：' . $e->getMessage());
        } finally {
            if ($thumb) {
                @unlink($thumb);
            }
            if ($webpTmp) {
                @unlink($webpTmp);
            }
            if ($cleanTmp) {
                @unlink($cleanTmp);
            }
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $id = DB::insert('photos', [
            'album_id' => (int) $album['id'], 'storage_id' => $sid, 'path' => $path, 'path_hash' => StoragePath::hash($path), 'thumb_path' => $thumbPath,
            'title' => mb_substr($title !== '' ? $title : pathinfo((string) $f['name'], PATHINFO_FILENAME), 0, 100),
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 500),
            'exif' => $exif ? json_encode($exif, JSON_UNESCAPED_UNICODE) : null,
            'width' => $w, 'height' => $h, 'size' => $fileSize,
            'sort' => (int) DB::val('SELECT COALESCE(MAX(sort),0) + 1 FROM ' . DB::t('photos') . ' WHERE album_id = ?', [$album['id']]),
            'is_hidden' => 0,
            'taken_at' => isset($exif['taken']) ? Time::toUtc($exif['taken']) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // 相册还没有封面（没指定封面照片、也没填封面网址）时，第一张上传的照片自动成为封面
        if ((int) $album['cover_photo_id'] === 0 && (string) $album['cover_url'] === '') {
            DB::update('albums', ['cover_photo_id' => $id], 'id = ? AND cover_photo_id = 0', [(int) $album['id']]);
        }
        Album::recount((int) $album['id']);
        Api::ok(['id' => $id, 'thumb' => url('media.photo', ['id' => $id], 'size=thumb'), 'exif' => $exif], '已上传');
    }

    public static function photoSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        if (!DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE id = ?', [$id])) {
            Api::fail('照片不存在', 404);
        }
        DB::update('photos', [
            'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 100),
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 500),
            'updated_at' => now(),
        ], 'id = ?', [$id]);
        Api::ok([], '照片信息已保存');
    }

    /** 异步切换照片隐藏/显示状态 */
    public static function photoToggleHidden(): void
    {
        Api::admin();
        $id = Api::int('id');
        $ph = DB::one('SELECT id, is_hidden FROM ' . DB::t('photos') . ' WHERE id = ?', [$id]);
        if (!$ph) {
            Api::fail('照片不存在', 404);
        }
        $next = empty($ph['is_hidden']) ? 1 : 0;
        DB::update('photos', ['is_hidden' => $next, 'updated_at' => now()], 'id = ?', [$id]);
        Api::ok(['id' => $id, 'is_hidden' => $next], $next ? '照片已设为隐藏（前台不展示）' : '照片已恢复前台显示');
    }

    public static function photoDelete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选照片');
        }
        $deleteSource = ($_POST['delete_source'] ?? '') === '1';
        $in = Api::in($ids);
        $rows = DB::all("SELECT id, album_id, storage_id, path, thumb_path FROM " . DB::t('photos') . " WHERE id IN ({$in})", $ids);
        $albums = DB::all('SELECT DISTINCT album_id FROM ' . DB::t('photos') . " WHERE id IN ({$in})", $ids);
        DB::delete('photos', "id IN ({$in})", $ids);
        DB::update('albums', ['cover_photo_id' => 0], "cover_photo_id IN ({$in})", $ids);
        foreach ($albums as $a) {
            Album::recount((int) $a['album_id']);
        }
        $deletedSrc = 0;
        foreach ($rows as $r) {
            $sid = (int) $r['storage_id'];
            $path = (string) $r['path'];
            $thumb = (string) ($r['thumb_path'] ?? '');
            if ($thumb !== '' && $thumb !== $path) {
                Storage::deleteIfUnused($sid, $thumb);
            }
            if ($deleteSource && Storage::deleteIfUnused($sid, $path)) {
                $deletedSrc++;
            }
        }
        $msg = '已删除 ' . count($ids) . ' 张照片记录'
            . ($deleteSource ? '（已同步清理 ' . $deletedSrc . ' 个未被引用的源文件）' : '（存储中的源文件保留，系统缩略图已清理）');
        Api::ok([], $msg);
    }

    /** 从存储逐张导入已有照片（优先接收前端 Canvas 缩略图 + 128KB Range 提取 EXIF，跨域受限时服务端 GD 兜底） */
    public static function importPhoto(): void
    {
        Api::admin();
        @set_time_limit(180);
        $album = Album::find(Api::int('album_id'));
        if (!$album) {
            Api::fail('请先选择目标相册');
        }
        $sid = Api::int('storage_id');
        $stRow = Storage::find($sid);
        if (!$stRow) {
            Api::fail('存储实例不存在');
        }
        try {
            $path = StoragePath::clean((string) ($_POST['path'] ?? ''));
        } catch (RuntimeException $e) {
            Api::fail('路径无效：' . $e->getMessage());
        }
        $name = basename($path);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($name === '' || Upload::isHighRisk($name, '') || !in_array($ext, Upload::IMAGE_EXT, true)) {
            Api::fail('「' . $name . '」不是受支持的图片格式');
        }
        $hash = StoragePath::hash($path);
        if (DB::val('SELECT id FROM ' . DB::t('photos') . ' WHERE storage_id = ? AND path_hash = ?', [$sid, $hash])) {
            Api::ok(['skipped' => true], '已在相册库中，已跳过');
        }

        $stripGps = ($_POST['strip_gps'] ?? '') === '1';
        $fileSize = max(0, (int) ($_POST['size'] ?? 0));
        $w = max(0, (int) ($_POST['width'] ?? 0));
        $h = max(0, (int) ($_POST['height'] ?? 0));
        $exif = [];

        $clientThumb = $_FILES['thumb'] ?? null;
        $clientThumbInfo = is_array($clientThumb)
            && ($clientThumb['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) ($clientThumb['tmp_name'] ?? ''))
            && (int) ($clientThumb['size'] ?? 0) <= 2 * 1024 * 1024
            ? @getimagesize((string) $clientThumb['tmp_name'])
            : false;
        $hasClientThumb = is_array($clientThumbInfo);

        $thumbLocal = null;
        $srvThumbTmp = null;
        $headTmp = null;
        $fullTmp = null;
        $cleanTmp = null;

        try {
            $drv = Storage::driver($sid);
            if ($hasClientThumb) {
                if ((int) $clientThumbInfo[2] === IMAGETYPE_WEBP) {
                    $thumbLocal = (string) $clientThumb['tmp_name'];
                } else {
                    $srvThumbTmp = Image::thumb((string) $clientThumb['tmp_name'], 800);
                    $thumbLocal = $srvThumbTmp;
                }
            }
            if ($hasClientThumb && !$stripGps) {
                $head = Storage::readHead($sid, $path, 131072);
                if ($head !== null) {
                    if ($fileSize <= 0 && !empty($head['total_size'])) {
                        $fileSize = (int) $head['total_size'];
                    }
                    $headTmp = StoragePath::tempFile('syhead');
                    if ($headTmp !== false && @file_put_contents($headTmp, $head['data']) !== false) {
                        $exif = Image::exif($headTmp);
                        list($hw, $hh) = Image::size($headTmp);
                        if ($hw > 0 && $hh > 0) {
                            $w = $hw;
                            $h = $hh;
                        }
                    }
                }
            } else {
                // 跨域受限降级，或勾选了「尝试清理原图 GPS」时拉取原图处理
                $fullTmp = Storage::readToTempFile($sid, $path, 64 * 1024 * 1024);
                if ($fullTmp === null) {
                    Api::fail('无法读取原图文件（可能超过 64MB 限制或存储连接失败）');
                }
                if ($fileSize <= 0) {
                    $fileSize = (int) @filesize($fullTmp);
                }
                $exif = Image::exif($fullTmp);
                list($fw, $fh) = Image::size($fullTmp);
                if ($fw > 0 && $fh > 0) {
                    $w = $fw;
                    $h = $fh;
                }
                if ($thumbLocal === null) {
                    $srvThumbTmp = Image::thumb($fullTmp, 800);
                    $thumbLocal = $srvThumbTmp;
                }
                if ($stripGps) {
                    $cleanTmp = Image::stripGps($fullTmp);
                    if ($cleanTmp !== null) {
                        Storage::overwrite($sid, $path, $cleanTmp, Storage::mimeOf($name));
                        $fileSize = (int) @filesize($cleanTmp);
                        list($cw, $ch) = Image::size($cleanTmp);
                        if ($cw > 0 && $ch > 0) {
                            $w = $cw;
                            $h = $ch;
                        }
                    }
                }
            }

            $isPrivAlbum = ($album['visibility'] ?? 'public') !== 'public';
            Storage::syncPrivacy($sid, $path, $isPrivAlbum);

            $thumbPath = null;
            if ($thumbLocal !== null && is_file($thumbLocal)) {
                $parentDir = dirname($path);
                $thumbDir = StoragePath::dir(($parentDir === '.' || $parentDir === '/' ? '' : $parentDir) . '/_thumbs');
                $baseName = pathinfo($name, PATHINFO_FILENAME);
                $thumbFile = $baseName . '.webp';
                for ($i = 1; $drv->exists($thumbDir . $thumbFile) && $i < 30; $i++) {
                    $thumbFile = $baseName . '(' . $i . ').webp';
                }
                $candidateThumb = $thumbDir . $thumbFile;
                try {
                    $drv->put($candidateThumb, $thumbLocal, 'image/webp');
                    $thumbPath = $candidateThumb;
                    Storage::syncPrivacy($sid, $thumbPath, $isPrivAlbum);
                } catch (Throwable $te) {
                    App::log('导入照片上传缩略图失败（已降级使用原图）：' . $te->getMessage());
                }
            }
        } finally {
            if ($headTmp && is_file($headTmp)) {
                @unlink($headTmp);
            }
            if ($fullTmp && is_file($fullTmp)) {
                @unlink($fullTmp);
            }
            if ($srvThumbTmp && is_file($srvThumbTmp)) {
                @unlink($srvThumbTmp);
            }
            if ($cleanTmp && is_file($cleanTmp)) {
                @unlink($cleanTmp);
            }
        }

        $id = DB::insert('photos', [
            'album_id'    => (int) $album['id'],
            'storage_id'  => $sid,
            'path'        => $path,
            'path_hash'   => $hash,
            'thumb_path'  => $thumbPath,
            'title'       => mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 100),
            'description' => '',
            'exif'        => $exif ? json_encode($exif, JSON_UNESCAPED_UNICODE) : null,
            'width'       => $w,
            'height'      => $h,
            'size'        => $fileSize,
            'sort'        => (int) DB::val('SELECT COALESCE(MAX(sort),0) + 1 FROM ' . DB::t('photos') . ' WHERE album_id = ?', [$album['id']]),
            'is_hidden'   => 0,
            'taken_at'    => isset($exif['taken']) ? Time::toUtc($exif['taken']) : null,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        if ((int) $album['cover_photo_id'] === 0 && (string) $album['cover_url'] === '') {
            DB::update('albums', ['cover_photo_id' => $id], "id = ? AND cover_photo_id = 0 AND (cover_url IS NULL OR cover_url = '')", [(int) $album['id']]);
        }
        Album::recount((int) $album['id']);
        Api::ok(['id' => $id, 'thumb' => url('media.photo', ['id' => $id], 'size=thumb'), 'exif' => $exif], '已导入');
    }

    /** 批量移动到另一个相册：只改记录，文件留在原目录（原稿规定不移动物理文件） */
    public static function photoMove(): void
    {
        Api::admin();
        $ids = Api::ids();
        $to = Album::find(Api::int('album_id'));
        if (!$ids || !$to) {
            Api::fail('请勾选照片并选择目标相册');
        }
        $in = Api::in($ids);
        $from = DB::all('SELECT DISTINCT album_id FROM ' . DB::t('photos') . " WHERE id IN ({$in})", $ids);
        DB::update('photos', ['album_id' => (int) $to['id'], 'updated_at' => now()], "id IN ({$in})", $ids);
        DB::update('albums', ['cover_photo_id' => 0], "cover_photo_id IN ({$in}) AND id <> ?", array_merge($ids, [(int) $to['id']]));
        $toPriv = ($to['visibility'] ?? 'public') !== 'public';
        foreach (DB::all("SELECT storage_id, path, thumb_path FROM " . DB::t('photos') . " WHERE id IN ({$in})", $ids) as $ph) {
            Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['path'], $toPriv);
            if (!empty($ph['thumb_path'])) {
                Storage::syncPrivacy((int) $ph['storage_id'], (string) $ph['thumb_path'], $toPriv);
            }
        }
        foreach ($from as $a) {
            Album::recount((int) $a['album_id']);
        }
        Album::recount((int) $to['id']);
        Api::ok([], '已移动到「' . $to['title'] . '」');
    }

    public static function setCover(): void
    {
        Api::admin();
        $photo = DB::one('SELECT id, album_id FROM ' . DB::t('photos') . ' WHERE id = ?', [Api::int('id')]);
        if (!$photo) {
            Api::fail('照片不存在', 404);
        }
        DB::update('albums', ['cover_photo_id' => (int) $photo['id'], 'cover_url' => ''], 'id = ?', [$photo['album_id']]);
        Api::ok([], '已设为封面');
    }

    /** 封面选择器：列出某相册的照片，或网盘里的图片 */
    public static function coverOptions(): void
    {
        Api::admin();
        $src = (string) ($_POST['source'] ?? 'album');
        $out = [];
        if ($src === 'drive') {
            $q = trim((string) ($_POST['q'] ?? ''));
            $w = "f.file_type = 'image'";
            $p = [];
            if ($q !== '') {
                $w .= " AND f.name LIKE ? ESCAPE '!'";
                $p[] = '%' . Post::escapeLike($q) . '%';
            }
            foreach (DB::all('SELECT f.id, f.name, f.visibility, c.name AS category_name, c.visibility AS cat_vis FROM ' . DB::t('drive_files') . ' f LEFT JOIN '
                . DB::t('categories') . ' c ON c.id = f.category_id WHERE ' . $w . ' ORDER BY f.id DESC LIMIT 120', $p) as $f) {
                $public = ($f['cat_vis'] ?? 'public') !== 'private';
                $out[] = ['id' => (int) $f['id'], 'name' => $f['name'], 'sub' => $f['category_name'] ?: '未分类', 'public' => $public,
                    'thumb' => url('drive.download', ['id' => $f['id']], 'inline=1'), 'value' => url('drive.download', ['id' => $f['id']], 'inline=1')];
            }
        } else {
            $albumId = Api::int('album_id');
            foreach (DB::all('SELECT id, title FROM ' . DB::t('photos') . ' WHERE album_id = ? ORDER BY sort ASC, id ASC LIMIT 300', [$albumId]) as $ph) {
                $out[] = ['id' => (int) $ph['id'], 'name' => $ph['title'] ?: ('#' . $ph['id']), 'sub' => '', 'public' => true,
                    'thumb' => url('media.photo', ['id' => $ph['id']], 'size=thumb')];
            }
        }
        Api::ok(['items' => $out], '');
    }

    /** 拖拽排序：ids 按新顺序 */
    public static function photoSort(): void
    {
        Api::admin();
        $ids = Api::ids();
        DB::tx(function () use ($ids) {
            foreach ($ids as $i => $id) {
                DB::update('photos', ['sort' => $i + 1], 'id = ?', [$id]);
            }
        });
        Api::ok([], '顺序已保存');
    }
}
