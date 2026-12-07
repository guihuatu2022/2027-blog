<?php
/**
 * 后台：文章管理、文章编辑、文章分类（页面 + 接口）
 */
final class AdminPostController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $legacyF = (string) ($_GET['f'] ?? '');
        $statusFilter = (string) ($_GET['status'] ?? '');
        $visFilter = (string) ($_GET['vis'] ?? '');
        if ($statusFilter === '' && in_array($legacyF, ['published', 'draft', 'scheduled'], true)) {
            $statusFilter = $legacyF;
        }
        if ($visFilter === '' && in_array($legacyF, ['public', 'password', 'private'], true)) {
            $visFilter = $legacyF;
        }
        $catParam = (string) ($_GET['cat'] ?? '');
        $catId = $catParam === 'uncategorized' ? 0 : (int) $catParam;
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $w = '1 = 1';
        $params = [];
        switch ($statusFilter) {
            case 'published':
                $w .= " AND p.status = 'publish' AND p.published_at <= ?";
                $params[] = now();
                break;
            case 'scheduled':
                $w .= " AND p.status = 'publish' AND p.published_at > ?";
                $params[] = now();
                break;
            case 'draft':
                $w .= " AND p.status = 'draft'";
                break;
            default:
                $statusFilter = '';
        }
        if (in_array($visFilter, ['public', 'password', 'private'], true)) {
            $w .= ' AND p.visibility = ?';
            $params[] = $visFilter;
        } else {
            $visFilter = '';
        }
        if ($catParam === 'uncategorized') {
            $w .= ' AND p.category_id = 0';
        } elseif ($catId > 0) {
            $w .= ' AND p.category_id = ?';
            $params[] = $catId;
        } else {
            $catParam = '';
        }
        if ($q !== '') {
            $w .= " AND p.title LIKE ? ESCAPE '!'";
            $params[] = '%' . Post::escapeLike($q) . '%';
        }
        $result = DB::paginate(
            'SELECT p.id, p.title, p.status, p.visibility, p.is_pinned, p.published_at, p.updated_at, p.category_id, p.views, p.comment_count, c.name AS category_name',
            'FROM ' . DB::t('posts') . ' p LEFT JOIN ' . DB::t('categories') . ' c ON c.id = p.category_id WHERE ' . $w . ' ORDER BY p.is_pinned DESC, p.published_at DESC, p.id DESC',
            $params,
            $page,
            20
        );
        View::render('admin/posts', [
            'title'        => View::title('文章管理', true),
            'page'         => 'admin/posts',
            'active'       => 'admin/posts',
            'meta'         => FrontController::meta()['admin/posts'],
            'cats'         => Category::list('post'),
            'counts'       => Post::countByCategory(),
            'total'        => (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('posts')),
            'result'       => $result,
            'statusFilter' => $statusFilter,
            'visFilter'    => $visFilter,
            'catId'        => $catId,
            'catParam'     => $catParam,
            'q'            => $q,
            'tab'          => in_array($_GET['tab'] ?? '', ['list', 'cat'], true) ? $_GET['tab'] : 'list',
        ], 'admin');
    }

    public static function edit(): void
    {
        Auth::requireAdmin();
        $id = (int) ($_GET['id'] ?? 0);
        $post = $id ? Post::find($id) : null;
        if ($id && !$post) {
            View::notFound();
            return;
        }
        $local = $post && $post['published_at'] ? Time::local($post['published_at']) : new DateTime();
        $convertedFromHtml = false;
        if ($post && ($post['editor'] ?? 'md') === 'html') {
            $post['content'] = Post::htmlToMarkdown((string) ($post['content'] ?? ''));
            $convertedFromHtml = true;
        }
        View::render('admin/post-edit', [
            'title'             => View::title($post ? '编辑文章' : '写新文章', true),
            'page'              => 'admin/post-edit',
            'active'            => 'admin/posts',
            'meta'              => FrontController::meta()['admin/post-edit'],
            'post'              => $post,
            'cats'              => Category::list('post'),
            'date'              => $local->format('Y-m-d'),
            'time'              => $local->format('H:i'),
            'convertedFromHtml' => $convertedFromHtml,
        ], 'admin');
    }

    /** 保存文章：action = draft（新建或保存草稿）/ publish（发布或更新已发布）/ unpublish（转为草稿）/ autosave（自动保存） */
    public static function save(): void
    {
        Api::admin();
        $id = Api::int('id');
        $old = $id ? Post::find($id) : null;
        if ($id && !$old) {
            Api::fail('文章不存在', 404);
        }
        $action = (string) ($_POST['action'] ?? 'draft');
        $title = trim((string) ($_POST['title'] ?? ''));
        $content = (string) ($_POST['content'] ?? '');
        $editor = 'md';
        $vis = (string) ($_POST['visibility'] ?? 'public');
        $vis = in_array($vis, ['public', 'password', 'private'], true) ? $vis : 'public';
        $catId = Api::int('category_id');
        $password = (string) ($_POST['password'] ?? '');
        $allowUntitled = !empty($_POST['allow_untitled']);
        $untitled = false;

        if ($title === '') {
            if ($action === 'publish') {
                Api::fail('请先填写文章标题再发布');
            }
            // 自动保存、上传图片建草稿、已有未命名草稿、或已写正文时：允许以「未命名草稿」保存，不打断书写与传图
            if ($action === 'autosave' || $allowUntitled || trim($content) !== '' || ($old && trim((string) $old['title']) === '未命名草稿')) {
                $title = ($old && trim((string) $old['title']) !== '') ? (string) $old['title'] : '未命名草稿';
                $untitled = ($title === '未命名草稿');
            } else {
                Api::fail('请填写文章标题或先写一点正文');
            }
        }
        if (mb_strlen($title) > 200) {
            Api::fail('标题不能超过 200 字');
        }
        if (strlen($content) > 2 * 1024 * 1024) {
            Api::fail('正文过长（超过 2MB）');
        }
        if ($catId && !Category::find($catId, 'post')) {
            $catId = 0;
        }
        $hash = $old['password_hash'] ?? null;
        if ($vis === 'password') {
            if ($password !== '') {
                if (mb_strlen($password) < 4) {
                    Api::fail('文章密码至少 4 位');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
            } elseif (!$hash) {
                Api::fail('加密文章需要设置密码');
            }
        } else {
            $hash = null;
        }

        $date = trim((string) ($_POST['date'] ?? ''));
        $time = trim((string) ($_POST['time'] ?? ''));
        $publishedAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            ? Time::toUtc($date . ' ' . (preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '00:00'))
            : null;
        if ($action === 'publish' && (!$old || $old['status'] !== 'publish') && !empty($_POST['publish_now']) && (!$publishedAt || $publishedAt <= now())) {
            $publishedAt = now();
        }
        if (!$publishedAt) {
            $publishedAt = $old['published_at'] ?? now();
        }

        $html = Post::render($content, $editor);
        $rawExcerpt = trim((string) ($_POST['excerpt'] ?? ''));
        $excerpt = $rawExcerpt !== ''
            ? mb_substr((string) preg_replace('/\s+/u', ' ', $rawExcerpt), 0, 300, 'UTF-8')
            : Markdown::excerpt($html, 120);
        $tags = Post::normalizeTags((string) ($_POST['tags'] ?? ''));
        $data = [
            'title'         => $title,
            'category_id'   => $catId,
            'content'       => $content,
            'content_html'  => $html,
            'editor'        => $editor,
            'excerpt'       => $excerpt,
            'tags'          => $tags,
            'visibility'    => $vis,
            'password_hash' => $hash,
            'weather'       => mb_substr(trim((string) ($_POST['weather'] ?? '')), 0, 2),
            'mood'          => mb_substr(trim((string) ($_POST['mood'] ?? '')), 0, 2),
            'published_at'  => $publishedAt,
            'updated_at'    => now(),
        ];
        // 已发布的文章按保存 / Ctrl+S / 自动保存时，绝对不会意外下架成草稿；只有明确「转为草稿(unpublish)」才降为草稿
        if ($action === 'publish') {
            $data['status'] = 'publish';
        } elseif ($action === 'unpublish') {
            $data['status'] = 'draft';
        } elseif (!$old) {
            $data['status'] = 'draft';
        } else {
            $data['status'] = $old['status'];
        }

        if ($old) {
            DB::update('posts', $data, 'id = ?', [$id]);
            $isPublicPost = $data['status'] === 'publish' && $data['visibility'] === 'public' && (string) $data['published_at'] <= now();
            foreach (DB::all('SELECT storage_id, path FROM ' . DB::t('attachments') . " WHERE owner_type = 'post' AND owner_id = ?", [$id]) as $att) {
                Storage::syncPrivacy((int) $att['storage_id'], (string) $att['path'], !$isPublicPost);
            }
        } else {
            $data['created_at'] = now();
            $data['is_pinned'] = 0;
            $id = DB::insert('posts', $data);
        }

        $finalStatus = $data['status'];
        $scheduled = $finalStatus === 'publish' && (string) $publishedAt > now();
        $pubLocal = Time::local($publishedAt);
        if ($action === 'publish') {
            if ($old && $old['status'] === 'publish') {
                $msg = $scheduled ? '已更新定时发布设置' : '文章已保存更新';
            } else {
                $msg = $scheduled ? '已设为定时发布' : '文章已发布';
            }
        } elseif ($action === 'unpublish') {
            $msg = '已转为草稿';
        } elseif ($action === 'autosave') {
            $msg = '已自动保存';
        } else {
            $msg = $finalStatus === 'publish' ? '文章已保存更新' : '草稿已保存';
        }

        Api::ok([
            'id'             => $id,
            'url'            => url('post', ['id' => $id]),
            'edit_url'       => url('admin/post-edit', [], 'id=' . $id),
            'status'         => $finalStatus,
            'scheduled'      => $scheduled,
            'published_date' => $pubLocal ? $pubLocal->format('Y-m-d') : '',
            'published_time' => $pubLocal ? $pubLocal->format('H:i') : '',
            'untitled'       => $untitled,
            'excerpt'        => $excerpt,
            'tags'           => $tags,
            'saved_at'       => date('H:i:s'),
            'updated_ts'     => time(),
        ], $msg);
    }

    /** 实时预览（编辑器“预览”按钮） */
    public static function preview(): void
    {
        Api::admin();
        Api::ok(['html' => Post::render((string) ($_POST['content'] ?? ''), 'md')], '');
    }

    /** AI 写作助手代理（先行释放 Session 锁，防止阻塞后台其它请求） */
    public static function aiAssist(): void
    {
        Api::admin();
        $task = trim((string) ($_POST['task'] ?? ''));
        $input = [
            'title'       => (string) ($_POST['title'] ?? ''),
            'content'     => (string) ($_POST['content'] ?? ''),
            'selection'   => (string) ($_POST['selection'] ?? ''),
            'before'      => (string) ($_POST['before'] ?? ''),
            'after'       => (string) ($_POST['after'] ?? ''),
            'submode'     => trim((string) ($_POST['submode'] ?? '')),
            'instruction' => trim((string) ($_POST['instruction'] ?? '')),
        ];
        if ($task === 'excerpt_tags') {
            $input['site_tags'] = Post::topTags(40);
        }
        $cfg = AiClient::fromSettings();
        if (!AiClient::isReady($cfg)) {
            Api::fail('尚未配置或启用 AI 写作助手，请先前往「系统设置 → AI 助手」配置');
        }
        // 关键：发往外部 AI 前关闭会话文件锁，防止编辑器自动保存并发阻塞
        session_write_close();
        @set_time_limit(60);
        try {
            $res = AiClient::assist($task, $input, $cfg);
            Api::ok($res, '生成完成');
        } catch (Throwable $e) {
            Api::fail($e->getMessage());
        }
    }

    /** 写作页媒体选择器：从相册挑选照片，或搜索引用网盘任意类型文件 */
    public static function mediaOptions(): void
    {
        Api::admin();
        $src = (string) ($_POST['source'] ?? 'album');
        if ($src === 'drive') {
            $q = trim((string) ($_POST['q'] ?? ''));
            $ft = (string) ($_POST['file_type'] ?? 'all');
            $w = '1 = 1';
            $p = [];
            if ($ft === 'image') {
                $w .= " AND f.file_type = 'image'";
            } elseif ($ft === 'av') {
                $w .= " AND f.file_type IN ('audio', 'video')";
            } elseif ($ft === 'doc') {
                $w .= " AND f.file_type IN ('pdf', 'doc', 'txt')";
            } elseif ($ft === 'zip') {
                $w .= " AND f.file_type IN ('zip', 'app', 'file')";
            }
            if ($q !== '') {
                $like = '%' . Post::escapeLike($q) . '%';
                $w .= " AND (f.name LIKE ? ESCAPE '!' OR COALESCE(f.collection, '') LIKE ? ESCAPE '!')";
                $p[] = $like;
                $p[] = $like;
            }
            $items = [];
            $rows = DB::all(
                'SELECT f.id, f.name, f.size, f.file_type, f.collection, f.visibility, f.is_hidden, c.name AS category_name, c.visibility AS cat_vis FROM '
                . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . ' c ON c.id = f.category_id WHERE '
                . $w . ' ORDER BY f.id DESC LIMIT 120',
                $p
            );
            foreach ($rows as $f) {
                $public = ($f['cat_vis'] ?? 'public') !== 'private';
                $isHidden = !empty($f['is_hidden']);
                $isImg = (string) ($f['file_type'] ?? '') === 'image';
                $inlineUrl = url('drive.download', ['id' => $f['id']], 'inline=1');
                $detailUrl = url('drive-file', ['id' => $f['id']]);
                $sub = (string) ($f['category_name'] ?: '未分类');
                if (!empty($f['collection'])) {
                    $sub .= ' · ' . $f['collection'];
                }
                $items[] = [
                    'id'         => (int) $f['id'],
                    'name'       => (string) $f['name'],
                    'file_type'  => (string) ($f['file_type'] ?? 'file'),
                    'icon'       => Upload::icon((string) ($f['file_type'] ?? 'file')),
                    'size_human' => Storage::human((int) ($f['size'] ?? 0)),
                    'collection' => (string) ($f['collection'] ?? ''),
                    'sub'        => $sub,
                    'public'     => $public,
                    'is_hidden'  => $isHidden,
                    'is_image'   => $isImg,
                    'thumb'      => $isImg ? $inlineUrl : '',
                    'url'        => $isImg ? $inlineUrl : $detailUrl,
                    'detail_url' => $detailUrl,
                ];
            }
            Api::ok(['items' => $items], '');
        }

        $albums = DB::all(
            'SELECT id, title, album_date, photo_count, visibility FROM ' . DB::t('albums')
            . ' ORDER BY album_date DESC, id DESC'
        );
        $albumId = Api::int('album_id');
        if ($albumId <= 0 && $albums) {
            foreach ($albums as $a) {
                if ((int) $a['photo_count'] > 0) {
                    $albumId = (int) $a['id'];
                    break;
                }
            }
            if ($albumId <= 0) {
                $albumId = (int) $albums[0]['id'];
            }
        }
        $curAlbum = null;
        $albumList = [];
        foreach ($albums as $a) {
            $aid = (int) $a['id'];
            if ($aid === $albumId) {
                $curAlbum = $a;
            }
            $albumList[] = [
                'id'    => $aid,
                'title' => (string) $a['title'],
                'count' => (int) $a['photo_count'],
                'date'  => Album::formatShort($a),
                'public' => $a['visibility'] === 'public',
            ];
        }
        $items = [];
        if ($albumId > 0) {
            $isPublic = $curAlbum ? ($curAlbum['visibility'] === 'public') : true;
            foreach (DB::all('SELECT id, title, is_hidden FROM ' . DB::t('photos') . ' WHERE album_id = ? ORDER BY sort ASC, id ASC LIMIT 300', [$albumId]) as $ph) {
                $items[] = [
                    'id'        => (int) $ph['id'],
                    'name'      => (string) ($ph['title'] ?: ('照片 #' . $ph['id'])),
                    'sub'       => '',
                    'public'    => $isPublic,
                    'is_hidden' => !empty($ph['is_hidden']),
                    'thumb'     => url('media.photo', ['id' => $ph['id']], 'size=thumb'),
                    'url'       => url('media.photo', ['id' => $ph['id']], 'size=full'),
                ];
            }
        }
        Api::ok(['albums' => $albumList, 'album_id' => $albumId, 'items' => $items], '');
    }

    public static function delete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('请先勾选文章');
        }
        DB::tx(function () use ($ids) {
            $in = Api::in($ids);
            DB::delete('posts', "id IN ({$in})", $ids);
            // 附件记录随文章删除；存储中的物理文件保留（原稿设计）
            DB::delete('attachments', "owner_type = 'post' AND owner_id IN ({$in})", $ids);
            DB::delete('comments', "target_type = 'post' AND target_id IN ({$in})", $ids);
        });
        Api::ok(['count' => count($ids)], '已删除 ' . count($ids) . ' 篇文章（存储中的附件文件已保留）');
    }

    public static function pin(): void
    {
        Api::admin();
        $id = Api::int('id');
        $post = Post::find($id);
        if (!$post) {
            Api::fail('文章不存在', 404);
        }
        $pin = !empty($_POST['pin']);
        if ($pin && Post::pinnedCount($id) >= Post::MAX_PINNED) {
            Api::fail('最多只能置顶 ' . Post::MAX_PINNED . ' 篇文章，请先取消其他置顶');
        }
        DB::update('posts', ['is_pinned' => $pin ? 1 : 0], 'id = ?', [$id]);
        Api::ok(['pinned' => $pin], $pin ? '已置顶' : '已取消置顶');
    }

    public static function move(): void
    {
        Api::admin();
        $ids = Api::ids();
        $catId = Api::int('category_id');
        if (!$ids) {
            Api::fail('请先勾选文章');
        }
        if ($catId && !Category::find($catId, 'post')) {
            Api::fail('目标分类不存在');
        }
        DB::update('posts', ['category_id' => $catId, 'updated_at' => now()], 'id IN (' . Api::in($ids) . ')', $ids);
        Api::ok([], '已移动 ' . count($ids) . ' 篇文章');
    }

    // ---------- 分类 ----------
    public static function catSave(): void
    {
        Api::admin();
        $id = Api::int('id');
        if ($id && !Category::find($id, 'post')) {
            Api::fail('分类不存在', 404);
        }
        list($data, $err) = Category::validate('post', $_POST, $id);
        if ($err) {
            Api::fail($err);
        }
        if ($id) {
            Category::update($id, $data);
            Api::ok(['id' => $id], '分类已更新');
        }
        $id = Category::create('post', $data);
        Api::ok(['id' => $id], '分类已添加');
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
            DB::update('posts', ['category_id' => 0], "category_id IN ({$in})", $ids);
            DB::delete('categories', "type = 'post' AND id IN ({$in})", $ids);
        });
        Api::ok([], '分类已删除，其下文章变为「未分类」');
    }
}
