<?php
/**
 * 评论与留言（同一张表）
 * target_type：post 日志 / album 相册 / drive 网盘 / guestbook 留言板
 * status：approved 已通过 / pending 待审核 / spam 垃圾
 * 博主回复：is_admin = 1，parent_id 指向被回复的那条
 */
final class Comment
{
    const TYPES = ['post', 'album', 'drive', 'guestbook'];
    const TYPE_NAMES = ['post' => '日志', 'album' => '相册', 'drive' => '网盘', 'guestbook' => '留言板'];
    const MAX_LEN = 1000;

    /** 目标对应的表（用来更新评论数、取标题） */
    public static function targetTable(string $type): ?string
    {
        $map = ['post' => 'posts', 'album' => 'albums', 'drive' => 'drive_files'];
        return $map[$type] ?? null;
    }

    /**
     * 前台展示：取某个目标下的评论（含博主回复），按楼层组织
     * 返回 [顶层评论(带 replies), 总数]
     */
    public static function thread(string $type, int $targetId): array
    {
        $rows = DB::all(
            'SELECT * FROM ' . DB::t('comments') . " WHERE target_type = ? AND target_id = ? AND status = 'approved' ORDER BY created_at ASC, id ASC",
            [$type, $targetId]
        );
        $top = [];
        $children = [];
        foreach ($rows as $r) {
            if ((int) $r['parent_id'] === 0) {
                $top[(int) $r['id']] = $r + ['replies' => []];
            } else {
                $children[] = $r;
            }
        }
        foreach ($children as $r) {
            $pid = (int) $r['parent_id'];
            if (isset($top[$pid])) {
                $top[$pid]['replies'][] = $r;
            }
        }
        $floor = 0;
        foreach ($top as &$t) {
            $t['floor'] = ++$floor;
        }
        unset($t);
        return [array_values($top), count($top)];
    }

    /** 访客能否看到这条（悄悄话只给博主和留言者本人看） */
    public static function canSee(array $c): bool
    {
        if (empty($c['is_private']) || is_admin()) {
            return true;
        }
        return in_array((int) $c['id'], $_SESSION['my_comments'] ?? [], true);
    }

    /** 评论目标是否存在、访客是否有权评论 */
    public static function targetOk(string $type, int $id): bool
    {
        if ($type === 'guestbook') {
            return $id === 0;
        }
        if ($type === 'post') {
            $p = Post::find($id);
            return $p && Post::canView($p) && Post::unlocked($p);
        }
        // 只有留言板允许 target_id = 0；相册、网盘必须是真实存在且访客有权查看的内容
        if ($id <= 0) {
            return false;
        }
        if ($type === 'album') {
            $a = Album::find($id);
            return $a && Album::canView($a) && Access::unlocked('album', $a);
        }
        if ($type === 'drive') {
            $f = DriveFile::find($id);
            return $f && DriveFile::canView($f) && Access::unlocked('drive', $f);
        }
        return false;
    }

    /** 重新统计目标的评论数（只算已通过的顶层评论） */
    public static function recount(string $type, int $id): void
    {
        $table = self::targetTable($type);
        if (!$table || $id <= 0) {
            return;
        }
        $n = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('comments') . " WHERE target_type = ? AND target_id = ? AND status = 'approved' AND parent_id = 0", [$type, $id]);
        DB::update($table, ['comment_count' => $n], 'id = ?', [$id]);
    }

    /** 目标的标题和前台网址（后台列表“→ 来自哪里”用） */
    public static function targetInfo(string $type, int $id): array
    {
        if ($type === 'guestbook') {
            return ['title' => module_name('guestbook'), 'url' => url('guestbook')];
        }
        if ($type === 'post') {
            $p = $id ? DB::one('SELECT title FROM ' . DB::t('posts') . ' WHERE id = ?', [$id]) : null;
            return ['title' => $p['title'] ?? '（已删除的文章）', 'url' => url('post', ['id' => $id])];
        }
        if ($type === 'album') {
            $a = $id ? DB::one('SELECT title, slug FROM ' . DB::t('albums') . ' WHERE id = ?', [$id]) : null;
            return ['title' => $a['title'] ?? '示例相册', 'url' => url('album', ['slug' => $a['slug'] ?? 'demo'])];
        }
        $f = $id ? DB::one('SELECT name FROM ' . DB::t('drive_files') . ' WHERE id = ?', [$id]) : null;
        return ['title' => $f['name'] ?? '示例文件', 'url' => url('drive-file', ['id' => $id ?: 1])];
    }

    /** 头像字：取昵称第一个字 */
    public static function avatar(string $name): string
    {
        $name = trim($name);
        return $name === '' ? '客' : mb_substr($name, 0, 1);
    }

    /** 中文日期：二零二四 · 五月廿二 */
    public static function cnDate(?string $utc): string
    {
        $dt = Time::local($utc);
        if (!$dt) {
            return '';
        }
        if (time() - $dt->getTimestamp() < 86400 * 7) {
            return Time::ago($utc);
        }
        return CnDate::year((int) $dt->format('Y')) . ' · ' . CnDate::month((int) $dt->format('n')) . CnDate::day((int) $dt->format('j'));
    }
}
