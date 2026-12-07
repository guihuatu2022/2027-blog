<?php
/**
 * 后台：存储实例与业务绑定的接口
 */
final class StorageController
{
    /** 表单字段 → 校验后的 [type, name, root, remark, config] */
    private static function collect(?array $old): array
    {
        $type = (string) ($_POST['type'] ?? ($old['type'] ?? ''));
        if (!isset(Storage::TYPES[$type])) {
            Api::fail('请选择存储类型');
        }
        if ($old && $old['type'] !== $type) {
            Api::fail('已有实例不能更改存储类型，请新建一个');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 30) {
            Api::fail('实例名称为 1–30 个字');
        }
        try {
            $root = StoragePath::dir((string) ($_POST['root'] ?? '/'));
        } catch (RuntimeException $e) {
            Api::fail('根目录：' . $e->getMessage());
        }
        $oldCfg = $old ? Storage::config($old) : [];
        $fields = [
            'local'    => [],
            'openlist' => ['url', 'token', 'username', 'password'],
            's3'       => ['endpoint', 'region', 'bucket', 'access_key', 'secret_key', 'path_style', 'public_url'],
        ][$type];
        $cfg = [];
        foreach ($fields as $f) {
            $v = trim((string) ($_POST[$f] ?? ''));
            // 密钥字段留空表示不修改
            if ($v === '' && in_array($f, Storage::SECRET_FIELDS[$type] ?? [], true) && isset($oldCfg[$f])) {
                $v = (string) $oldCfg[$f];
            }
            $cfg[$f] = $v;
        }
        if ($type === 'local' && $root === '/') {
            $root = '/uploads/';
        }
        return [$type, $name, $root, mb_substr(trim((string) ($_POST['remark'] ?? '')), 0, 200), $cfg];
    }

    private static function encryptCfg(string $type, array $cfg): string
    {
        foreach (Storage::SECRET_FIELDS[$type] ?? [] as $f) {
            if (($cfg[$f] ?? '') !== '') {
                $cfg[$f] = Secret::encrypt((string) $cfg[$f]);
            }
        }
        return json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** 保存实例；test=1 时先测试连通性，通过才保存 */
    public static function save(): void
    {
        Api::admin();
        $id = Api::int('id');
        $old = $id ? Storage::find($id) : null;
        if ($id && !$old) {
            Api::fail('实例不存在', 404);
        }
        list($type, $name, $root, $remark, $cfg) = self::collect($old);
        $status = $old['status'] ?? 'online';
        $msg = '';
        if (!empty($_POST['test'])) {
            try {
                $msg = Storage::make($type, $cfg, $root, $id)->test();
                if ($status === 'offline') {
                    $status = 'online';
                }
            } catch (Throwable $e) {
                Api::fail('连通性测试未通过：' . $e->getMessage() . '（未保存）');
            }
        } else {
            try {
                Storage::make($type, $cfg, $root, $id);   // 至少检查配置格式
            } catch (Throwable $e) {
                Api::fail($e->getMessage());
            }
        }
        $data = [
            'name' => $name, 'type' => $type, 'root' => $root, 'remark' => $remark,
            'config' => self::encryptCfg($type, $cfg), 'status' => $status, 'updated_at' => now(),
        ];
        if ($old) {
            DB::update('storages', $data, 'id = ?', [$id]);
        } else {
            $data['created_at'] = now();
            $id = DB::insert('storages', $data);
        }
        Api::ok(['id' => $id], $msg !== '' ? '已保存。' . $msg : '已保存');
    }

    /** 测试已保存的实例：成功设为在线，失败设为离线 */
    public static function test(): void
    {
        Api::admin();
        $row = Storage::find(Api::int('id'));
        if (!$row) {
            Api::fail('实例不存在', 404);
        }
        try {
            $msg = Storage::driver((int) $row['id'])->test();
        } catch (Throwable $e) {
            if ($row['status'] === 'online') {
                DB::update('storages', ['status' => 'offline', 'updated_at' => now()], 'id = ?', [$row['id']]);
            }
            Api::fail('连接失败：' . $e->getMessage());
        }
        if ($row['status'] === 'offline') {
            DB::update('storages', ['status' => 'online', 'updated_at' => now()], 'id = ?', [$row['id']]);
        }
        Api::ok(['status' => $row['status'] === 'disabled' ? 'disabled' : 'online'], $msg);
    }

    /** 启用 / 禁用 */
    public static function toggle(): void
    {
        Api::admin();
        $row = Storage::find(Api::int('id'));
        if (!$row) {
            Api::fail('实例不存在', 404);
        }
        $to = $row['status'] === 'disabled' ? 'online' : 'disabled';
        DB::update('storages', ['status' => $to, 'updated_at' => now()], 'id = ?', [$row['id']]);
        Api::ok(['status' => $to], $to === 'disabled' ? '已禁用：新业务不能再选用，已有文件仍可读取' : '已启用');
    }

    /** 删除：只有没有被业务绑定、也没有任何文件记录的实例才能删 */
    public static function delete(): void
    {
        Api::admin();
        $row = Storage::find(Api::int('id'));
        if (!$row) {
            Api::fail('实例不存在', 404);
        }
        if ($used = Storage::usedBy((int) $row['id'])) {
            Api::fail('「' . implode('、', $used) . '」正在使用这个实例，请先在业务配置中改用其他实例');
        }
        if ($n = Storage::refCount((int) $row['id'])) {
            Api::fail('还有 ' . $n . ' 个文件记录存放在这个实例中，删除会导致它们无法访问。可以改为「禁用」');
        }
        DB::delete('storages', 'id = ?', [$row['id']]);
        Api::ok([], '实例已删除（远程存储中的文件不受影响）');
    }

    /** 业务绑定：post / album / drive / backup → 实例 + 根目录 */
    public static function bind(): void
    {
        Api::admin();
        $saved = [];
        DB::tx(function () use (&$saved) {
            foreach (array_keys(Storage::BUSINESS) as $biz) {
                if (!isset($_POST[$biz . '_storage'])) {
                    continue;
                }
                $sid = (int) $_POST[$biz . '_storage'];
                $row = Storage::find($sid);
                if (!$row) {
                    Api::fail('「' . Storage::BUSINESS[$biz] . '」选择的实例不存在');
                }
                $old = Storage::bindings()[$biz] ?? null;
                if ($row['status'] !== 'online' && (!$old || (int) $old['storage_id'] !== $sid)) {
                    Api::fail('「' . $row['name'] . '」不在线，不能给「' . Storage::BUSINESS[$biz] . '」选用');
                }
                try {
                    $root = StoragePath::dir((string) ($_POST[$biz . '_root'] ?? '/'));
                } catch (RuntimeException $e) {
                    Api::fail(Storage::BUSINESS[$biz] . '根目录：' . $e->getMessage());
                }
                if ($old) {
                    DB::update('storage_bindings', ['storage_id' => $sid, 'root' => $root], 'business = ?', [$biz]);
                } else {
                    DB::insert('storage_bindings', ['business' => $biz, 'storage_id' => $sid, 'root' => $root]);
                }
                $saved[] = Storage::BUSINESS[$biz];
            }
        });
        if (!$saved) {
            Api::fail('没有需要保存的内容');
        }
        Api::ok([], '已保存：' . implode('、', $saved) . '。之后上传的新文件会存到新位置，已有文件仍在原处，不受影响');
    }

    /** 目录浏览器：列出子目录与文件，并按 path_hash 标注是否已入库 */
    public static function browse(): void
    {
        Api::admin();
        $sid = Api::int('storage_id');
        $row = Storage::find($sid);
        if (!$row) {
            Api::fail('请先选择存储实例');
        }
        $biz = (string) ($_POST['biz'] ?? '');
        if (!in_array($biz, ['', 'drive', 'album'], true)) {
            $biz = '';
        }
        try {
            $dir = StoragePath::dir((string) ($_POST['path'] ?? '/'));
            $drv = Storage::driver((int) $row['id']);
            $items = $drv->list($dir);
        } catch (Throwable $e) {
            Api::fail('读取目录失败：' . $e->getMessage());
        }

        $dirs = [];
        $dirItems = [];
        $rawFiles = [];
        $hashes = [];
        foreach ($items as $it) {
            $name = (string) ($it['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if (!empty($it['dir'])) {
                $dirs[] = $name;
                $dirItems[] = [
                    'name'     => $name,
                    'path'     => StoragePath::dir($dir . '/' . $name),
                    'modified' => (string) ($it['modified'] ?? ''),
                ];
            } else {
                $fullPath = StoragePath::clean($dir . '/' . $name);
                $hash = StoragePath::hash($fullPath);
                $hashes[] = $hash;
                $rawFiles[] = [
                    'name'     => $name,
                    'path'     => $fullPath,
                    'hash'     => $hash,
                    'size'     => (int) ($it['size'] ?? 0),
                    'modified' => (string) ($it['modified'] ?? ''),
                ];
            }
        }

        $importedSet = [];
        if ($biz !== '' && $hashes) {
            $table = $biz === 'album' ? 'photos' : 'drive_files';
            foreach (array_chunk(array_values(array_unique($hashes)), 200) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $rows = DB::all(
                    'SELECT path_hash FROM ' . DB::t($table) . " WHERE storage_id = ? AND path_hash IN ({$in})",
                    array_merge([$sid], $chunk)
                );
                foreach ($rows as $r) {
                    if (!empty($r['path_hash'])) {
                        $importedSet[(string) $r['path_hash']] = true;
                    }
                }
            }
        }

        $canZeroHttpDirectUrl = ($row['type'] === 'local' || $row['type'] === 's3');
        $fileItems = [];
        foreach ($rawFiles as $rf) {
            $ext = strtolower(pathinfo($rf['name'], PATHINFO_EXTENSION));
            $isImage = in_array($ext, Upload::IMAGE_EXT, true);
            $imported = isset($importedSet[$rf['hash']]);
            $directUrl = null;
            if ($biz === 'album' && $isImage && !$imported && $canZeroHttpDirectUrl) {
                try {
                    $directUrl = $drv->url($rf['path'], $row['type'] === 's3' ? 300 : 0);
                } catch (Throwable $e) {
                    $directUrl = null;
                }
            }
            $fileItems[] = [
                'name'       => $rf['name'],
                'path'       => $rf['path'],
                'size'       => $rf['size'],
                'size_human' => Storage::human($rf['size']),
                'modified'   => $rf['modified'],
                'ext'        => $ext,
                'kind'       => Upload::kind($ext),
                'icon'       => Upload::icon(Upload::kind($ext)),
                'denied'     => Upload::isHighRisk($rf['name'], ''),
                'is_image'   => $isImage,
                'imported'   => $imported,
                'direct_url' => $directUrl,
            ];
        }

        header('Cache-Control: no-store');
        Api::ok([
            'path'       => $dir,
            'dirs'       => $dirs,
            'files'      => count($fileItems),
            'dir_items'  => $dirItems,
            'file_items' => $fileItems,
        ], '');
    }

    public static function mkdir(): void
    {
        Api::admin();
        $row = Storage::find(Api::int('storage_id'));
        if (!$row) {
            Api::fail('请先选择存储实例');
        }
        if ($row['status'] !== 'online') {
            Api::fail('实例不在线，不能新建目录');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || !preg_match('/^[\w\-\.\x{4e00}-\x{9fa5}]{1,60}$/u', $name)) {
            Api::fail('文件夹名只能用中英文、数字、下划线、连字符和点');
        }
        try {
            $path = StoragePath::dir((string) ($_POST['path'] ?? '/') . '/' . $name);
            Storage::driver((int) $row['id'])->mkdir($path);
        } catch (Throwable $e) {
            Api::fail('创建失败：' . $e->getMessage());
        }
        Api::ok(['path' => $path], '文件夹已创建');
    }
}
