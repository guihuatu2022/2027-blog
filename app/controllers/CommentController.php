<?php
/**
 * 评论与留言：前台提交 + 后台管理
 */
final class CommentController
{
    /** 前台提交（访客或博主都走这里；博主在前台“回信”也走这里） */
    public static function submit(): void
    {
        Api::csrf();
        $type = (string) ($_POST['target_type'] ?? '');
        $targetId = Api::int('target_id');
        if (!in_array($type, Comment::TYPES, true) || !Comment::targetOk($type, $targetId)) {
            Api::fail('评论对象不存在', 404);
        }
        $content = trim(str_replace(["\r\n", "\r"], "\n", (string) ($_POST['content'] ?? '')));
        $parentId = Api::int('parent_id');
        $admin = is_admin();

        if ($content === '') {
            Api::fail('请写下留言内容');
        }
        if (mb_strlen($content) > Comment::MAX_LEN) {
            Api::fail('内容不能超过 ' . Comment::MAX_LEN . ' 字');
        }
        if ($parentId) {
            $parent = DB::one('SELECT * FROM ' . DB::t('comments') . ' WHERE id = ? AND target_type = ? AND target_id = ?', [$parentId, $type, $targetId]);
            if (!$parent || (int) $parent['parent_id'] !== 0) {
                Api::fail('要回复的留言不存在');
            }
            if (!$admin) {
                Api::fail('只有博主可以回信');
            }
        }

        $private = !$admin && $type === 'guestbook' && !empty($_POST['is_private']) ? 1 : 0;
        if ($admin) {
            $author = (string) setting('blog_title', '博主');
            $email = '';
            $status = 'approved';
        } else {
            $author = trim((string) ($_POST['author'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            if ($author === '' || mb_strlen($author) > 20) {
                Api::fail('请填写署名（20 字以内）');
            }
            if ($private && ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)) {
                Api::fail('悄悄话请填写有效邮箱，以便博主回复后邮件通知您');
            }
            if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150)) {
                Api::fail('邮箱格式不正确（可留空不填）');
            }
            list($ok, $msg, $status) = AntiSpam::check($_POST, Request::ip(), $email);
            if (!$ok) {
                Api::fail($msg, 429);
            }
            // 记住访客署名，下次自动填好
            $_SESSION['guest'] = ['author' => $author, 'email' => $email];
        }

        if ($parentId && !empty($parent['is_private'])) {
            $private = 1;
        }
        $id = DB::insert('comments', [
            'target_type' => $type,
            'target_id'   => $targetId,
            'parent_id'   => $parentId,
            'author'      => $author,
            'email'       => $email,
            'content'     => $content,
            'ip'          => Request::ip(),
            'ua'          => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'status'      => $status,
            'is_read'     => $admin ? 1 : 0,
            'is_admin'    => $admin ? 1 : 0,
            'is_private'  => $private,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        if ($admin && $parentId) {
            DB::update('comments', ['is_read' => 1], 'id = ?', [$parentId]);
        }
        $_SESSION['my_comments'][] = $id;
        Comment::recount($type, $targetId);
        if (!$admin) {
            Mailer::notifyComment(
                ['id' => $id, 'author' => $author, 'email' => $email, 'content' => $content, 'status' => $status, 'is_private' => $private],
                Comment::targetInfo($type, $targetId)
            );
        } elseif ($parentId && !empty($parent)) {
            Mailer::notifyReply($parent, $content, Comment::targetInfo($type, $targetId));
        }

        if ($status === 'pending') {
            Api::ok(['pending' => true], '信已寄出，待博主过目后显示');
        }
        Api::ok(['reload' => true], $admin ? '回信已寄出' : '信件已投递');
    }

    // ---------- 后台 ----------

    public static function admin(): void
    {
        Auth::requireAdmin();
        $tab = ($_GET['tab'] ?? 'message') === 'comment' ? 'comment' : 'message';
        $f = (string) ($_GET['f'] ?? 'all');
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $t = DB::t('comments');

        $tabWhere = $tab === 'message' ? "target_type = 'guestbook'" : "target_type <> 'guestbook'";
        $w = "c.parent_id = 0 AND c.{$tabWhere}";
        $params = [];
        switch ($f) {
            case 'unread':
                $w .= " AND c.status <> 'spam' AND c.is_read = 0";
                break;
            case 'review':      // 待审核
                $w .= " AND c.status = 'pending'";
                break;
            case 'approved':
                $w .= " AND c.status = 'approved'";
                break;
            case 'spam':
                $w .= " AND c.status = 'spam'";
                break;
            default:
                $f = 'all';
                $w .= " AND c.status <> 'spam'";
        }
        if ($q !== '') {
            $like = '%' . Post::escapeLike($q) . '%';
            $w .= " AND (c.author LIKE ? ESCAPE '!' OR c.content LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
        }
        $result = DB::paginate(
            'SELECT c.*',
            "FROM {$t} c WHERE {$w} ORDER BY c.created_at DESC, c.id DESC",
            $params,
            $page,
            20
        );
        // 取这一页的博主回复
        $ids = array_map(function ($r) { return (int) $r['id']; }, $result['rows']);
        $replies = [];
        if ($ids) {
            foreach (DB::all("SELECT * FROM {$t} WHERE is_admin = 1 AND parent_id IN (" . Api::in($ids) . ') ORDER BY created_at ASC', $ids) as $r) {
                $replies[(int) $r['parent_id']][] = $r;
            }
        }
        foreach ($result['rows'] as &$r) {
            $r['replies'] = $replies[(int) $r['id']] ?? [];
            $r['target'] = $tab === 'comment' ? Comment::targetInfo($r['target_type'], (int) $r['target_id']) : null;
        }
        unset($r);

        $count = function (string $where) use ($t) {
            return (int) DB::val("SELECT COUNT(*) FROM {$t} WHERE parent_id = 0 AND status <> 'spam' AND {$where}");
        };
        $tabCount = function (string $where) use ($t, $tabWhere) {
            return (int) DB::val("SELECT COUNT(*) FROM {$t} WHERE parent_id = 0 AND {$tabWhere} AND {$where}");
        };
        $statusCounts = [
            'unread'   => $tabCount("status <> 'spam' AND is_read = 0"),
            'review'   => $tabCount("status = 'pending'"),
            'approved' => $tabCount("status = 'approved'"),
            'spam'     => $tabCount("status = 'spam'"),
        ];
        View::render('admin/comments', [
            'title'        => View::title('留言管理', true),
            'page'         => 'admin/comments',
            'active'       => 'admin/comments',
            'meta'         => FrontController::meta()['admin/comments'],
            'tab'          => $tab,
            'f'            => $f,
            'q'            => $q,
            'statusCounts' => $statusCounts,
            'result'       => $result,
            'msgCount'     => $count("target_type = 'guestbook'"),
            'cmtCount'     => $count("target_type <> 'guestbook'"),
            'unread'       => $count('is_read = 0'),
            'review'       => (int) DB::val("SELECT COUNT(*) FROM {$t} WHERE status = 'pending'"),
            's'            => Settings::all(),
        ], 'admin');
    }

    /** 后台回复 */
    public static function reply(): void
    {
        Api::admin();
        $pid = Api::int('id');
        $content = trim((string) ($_POST['content'] ?? ''));
        $parent = DB::one('SELECT * FROM ' . DB::t('comments') . ' WHERE id = ? AND parent_id = 0', [$pid]);
        if (!$parent) {
            Api::fail('留言不存在', 404);
        }
        if ($content === '' || mb_strlen($content) > Comment::MAX_LEN) {
            Api::fail('回复内容为 1–' . Comment::MAX_LEN . ' 字');
        }
        DB::tx(function () use ($parent, $content) {
            DB::insert('comments', [
                'target_type' => $parent['target_type'], 'target_id' => (int) $parent['target_id'], 'parent_id' => (int) $parent['id'],
                'author' => (string) setting('blog_title', '博主'), 'email' => '', 'content' => $content, 'ip' => Request::ip(),
                'ua' => '', 'status' => 'approved', 'is_read' => 1, 'is_admin' => 1, 'is_private' => (int) $parent['is_private'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // 回复即视为已读；待审核的留言回复后自动通过
            DB::update('comments', ['is_read' => 1, 'status' => $parent['status'] === 'pending' ? 'approved' : $parent['status']], 'id = ?', [$parent['id']]);
        });
        Comment::recount($parent['target_type'], (int) $parent['target_id']);
        Mailer::notifyReply($parent, $content, Comment::targetInfo((string) $parent['target_type'], (int) $parent['target_id']));
        Api::ok([], '回复已发送');
    }

    /** 批量操作：read 已读 / approve 通过 / spam 垃圾 / delete 删除 */
    public static function batch(): void
    {
        Api::admin();
        $ids = Api::ids();
        $op = (string) ($_POST['op'] ?? '');
        if (!$ids) {
            Api::fail('请先勾选');
        }
        $t = DB::t('comments');
        $in = Api::in($ids);
        $targets = DB::all("SELECT DISTINCT target_type, target_id FROM {$t} WHERE id IN ({$in})", $ids);
        switch ($op) {
            case 'read':
                DB::update('comments', ['is_read' => 1], "id IN ({$in})", $ids);
                $msg = '已标记为已读';
                break;
            case 'approve':
                DB::update('comments', ['status' => 'approved', 'is_read' => 1], "id IN ({$in})", $ids);
                $msg = '已通过审核';
                break;
            case 'spam':
                DB::update('comments', ['status' => 'spam', 'is_read' => 1], "id IN ({$in})", $ids);
                $msg = '已标记为垃圾';
                break;
            case 'delete':
                // 删除留言时，连同其下的回复一起删除
                DB::tx(function () use ($ids, $in) {
                    DB::delete('comments', "parent_id IN ({$in})", $ids);
                    DB::delete('comments', "id IN ({$in})", $ids);
                });
                $msg = '已删除 ' . count($ids) . ' 条';
                break;
            default:
                Api::fail('未知操作');
        }
        foreach ($targets as $tg) {
            Comment::recount($tg['target_type'], (int) $tg['target_id']);
        }
        Api::ok([], $msg);
    }

    /** 拉黑：把这条留言的 IP 或邮箱加入黑名单，并标为垃圾 */
    public static function block(): void
    {
        Api::admin();
        $c = DB::one('SELECT * FROM ' . DB::t('comments') . ' WHERE id = ?', [Api::int('id')]);
        $what = (string) ($_POST['what'] ?? 'ip');
        if (!$c) {
            Api::fail('留言不存在', 404);
        }
        $key = $what === 'email' ? 'comment_block_emails' : 'comment_block_ips';
        $val = $what === 'email' ? (string) $c['email'] : (string) $c['ip'];
        if ($val === '') {
            Api::fail('这条留言没有可拉黑的' . ($what === 'email' ? '邮箱' : ' IP'));
        }
        $list = array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) setting($key, ''))), 'strlen');
        if (!in_array($val, $list, true)) {
            $list[] = $val;
            Settings::set($key, implode("\n", $list));
        }
        DB::update('comments', ['status' => 'spam', 'is_read' => 1], 'id = ?', [$c['id']]);
        Comment::recount($c['target_type'], (int) $c['target_id']);
        Api::ok([], '已拉黑 ' . $val);
    }

    /** 发送测试邮件（支持传入弹窗内未保存的临时 SMTP 参数进行测试） */
    public static function mailTest(): void
    {
        Api::admin();
        $overrides = [];
        foreach (['mail_to', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from'] as $k) {
            if (array_key_exists($k, $_POST)) {
                $overrides[$k] = (string) $_POST[$k];
            }
        }
        session_write_close();
        try {
            $to = Mailer::sendTest($overrides);
        } catch (Throwable $e) {
            Api::fail('发送失败：' . $e->getMessage());
        }
        Api::ok([], '测试邮件已发送到 ' . $to . '，请查收（也看看垃圾箱）');
    }

    /** 主人寄语 + 评论设置 */
    public static function settings(): void
    {
        Api::admin();
        $map = [
            'host_message'         => 1000,
            'host_signature'       => 30,
            'comment_block_words'  => 5000,
            'comment_block_ips'    => 5000,
            'comment_block_emails' => 5000,
        ];
        $changes = [];
        foreach ($map as $k => $max) {
            if (array_key_exists($k, $_POST)) {
                $v = trim(str_replace("\r", '', (string) $_POST[$k]));
                if (mb_strlen($v) > $max) {
                    Api::fail('内容过长');
                }
                $changes[$k] = $v;
            }
        }
        foreach (['mail_to', 'smtp_host', 'smtp_user', 'smtp_from'] as $k) {
            if (array_key_exists($k, $_POST)) {
                $changes[$k] = mb_substr(trim((string) $_POST[$k]), 0, 150);
            }
        }
        if (array_key_exists('smtp_port', $_POST)) {
            $changes['smtp_port'] = (string) max(1, min(65535, (int) $_POST['smtp_port']));
        }
        if (array_key_exists('smtp_secure', $_POST)) {
            $changes['smtp_secure'] = in_array($_POST['smtp_secure'], ['ssl', 'tls', 'none'], true) ? $_POST['smtp_secure'] : 'ssl';
        }
        if (($_POST['smtp_pass'] ?? '') !== '') {
            $changes['smtp_pass'] = Secret::encrypt((string) $_POST['smtp_pass']);
        }
        if (isset($changes['mail_to']) && $changes['mail_to'] !== '' && !filter_var($changes['mail_to'], FILTER_VALIDATE_EMAIL)) {
            Api::fail('接收通知的邮箱格式不正确');
        }
        foreach (['comment_moderation', 'comment_captcha', 'mail_enabled'] as $k) {
            if (array_key_exists($k, $_POST)) {
                $changes[$k] = $_POST[$k] === '1' ? '1' : '0';
            }
        }
        if (!$changes) {
            Api::fail('没有需要保存的内容');
        }
        foreach ($changes as $k => $v) {
            Settings::set($k, $v);
        }
        Api::ok([], '已保存');
    }
}
