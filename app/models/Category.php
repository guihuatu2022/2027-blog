<?php
/**
 * 分类（文章 / 相册 / 网盘 / 导航 共用一张表，用 type 区分）
 */
final class Category
{
    public static function list(string $type): array
    {
        return DB::all('SELECT * FROM ' . DB::t('categories') . ' WHERE type = ? ORDER BY sort ASC, id ASC', [$type]);
    }

    public static function find(int $id, ?string $type = null): ?array
    {
        $sql = 'SELECT * FROM ' . DB::t('categories') . ' WHERE id = ?';
        $params = [$id];
        if ($type !== null) {
            $sql .= ' AND type = ?';
            $params[] = $type;
        }
        return DB::one($sql, $params);
    }

    public static function findBySlug(string $type, string $slug): ?array
    {
        return DB::one('SELECT * FROM ' . DB::t('categories') . ' WHERE type = ? AND slug = ?', [$type, $slug]);
    }

    /** id => 名称 */
    public static function names(string $type): array
    {
        $out = [];
        foreach (self::list($type) as $c) {
            $out[(int) $c['id']] = $c['name'];
        }
        return $out;
    }

    /** 生成唯一英文标识（留空时自动生成，保留可见输入框方便微调） */
    public static function autoSlug(string $type, string $name, int $ignoreId = 0): string
    {
        $base = StoragePath::slugSegment($name);
        if ($base === '' || !preg_match('/^[a-z0-9]/', $base) || ctype_digit($base)) {
            $base = 'cat-' . ($base !== '' && ctype_digit($base) ? $base : bin2hex(random_bytes(3)));
        }
        $base = substr($base, 0, 42);
        $slug = $base;
        for ($i = 1; $i <= 20; $i++) {
            $dup = (int) DB::val(
                'SELECT COUNT(*) FROM ' . DB::t('categories') . ' WHERE type = ? AND slug = ? AND id <> ?',
                [$type, $slug, $ignoreId]
            );
            if ($dup === 0) {
                return $slug;
            }
            $slug = substr($base, 0, 38) . '-' . ($i === 1 ? bin2hex(random_bytes(2)) : $i);
        }
        return 'cat-' . bin2hex(random_bytes(4));
    }

    /** 校验并整理表单数据，返回 [data, error] */
    public static function validate(string $type, array $in, int $ignoreId = 0): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        $rawSlug = strtolower(trim((string) ($in['slug'] ?? '')));
        $sort = (int) ($in['sort'] ?? 0);
        if ($name === '' || mb_strlen($name) > 30) {
            return [null, '分类名称为 1–30 个字'];
        }
        if ($rawSlug === '') {
            $old = $ignoreId > 0 ? self::find($ignoreId, $type) : null;
            $slug = ($old && (string) $old['slug'] !== '') ? (string) $old['slug'] : self::autoSlug($type, $name, $ignoreId);
        } else {
            $slug = $rawSlug;
            if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,49}$/', $slug)) {
                return [null, '英文标识只能用小写字母、数字和连字符（留空可自动生成）'];
            }
            if (ctype_digit($slug)) {
                return [null, '英文标识不能为纯数字（避免与文件数字编号冲突）'];
            }
            $dup = DB::val('SELECT COUNT(*) FROM ' . DB::t('categories') . ' WHERE type = ? AND slug = ? AND id <> ?', [$type, $slug, $ignoreId]);
            if ((int) $dup > 0) {
                return [null, '英文标识「' . $slug . '」已被使用'];
            }
        }
        return [['name' => $name, 'slug' => $slug, 'sort' => $sort], null];
    }

    public static function create(string $type, array $data): int
    {
        return DB::insert('categories', $data + [
            'type' => $type, 'path' => '', 'visibility' => 'public', 'parent_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function update(int $id, array $data): void
    {
        DB::update('categories', $data + ['updated_at' => now()], 'id = ?', [$id]);
    }
}
