<?php
/**
 * 备份与还原
 * 格式：.json.gz —— 第一行是说明（版本、表前缀、时间），之后每行一条记录 {"t":表名,"r":{字段:值}}
 * 与数据库类型无关，所以 MySQL ↔ SQLite 可以互相还原
 * 可选附带：本机上传的文件（另外打成 .zip，需要 zip 扩展）
 */
final class Backup
{
    const PREFIX = 'suiyue-';

    /** 生成备份到临时文件，返回 [路径, 文件名] */
    public static function dump(bool $withConfig, ?string $stamp = null): array
    {
        @set_time_limit(0);
        $stamp = $stamp ?: date('Ymd-His');
        $name = self::PREFIX . $stamp . '.json.gz';
        $tmp = StoragePath::tempFile('sybak');
        $gz = gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new RuntimeException('无法创建备份文件，请检查 zlib 扩展');
        }
        $appKey = (string) App::config('app_key', '');
        $meta = [
            'suiyue'     => SY_VERSION,
            'schema'     => Schema::VERSION,
            'driver'     => DB::driver(),
            'time'       => gmdate('c'),
            'app_key_fp' => $appKey !== '' ? substr(hash('sha256', $appKey), 0, 12) : '',
            'tables'     => [],
        ];
        if ($withConfig && $appKey !== '') {
            $meta['app_key'] = $appKey;
        }
        $skip = ['login_attempts'];
        if (!$withConfig) {
            $skip[] = 'storages';
            $skip[] = 'storage_bindings';
        }
        $tables = array_diff(array_keys(Schema::tables()), $skip);
        foreach ($tables as $t) {
            $meta['tables'][$t] = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t($t));
        }
        gzwrite($gz, json_encode(['meta' => $meta], JSON_UNESCAPED_UNICODE) . "\n");
        foreach ($tables as $t) {
            // 分批读取，大库也不会占满内存
            $last = 0;
            do {
                $rows = DB::all('SELECT * FROM ' . DB::t($t) . ' WHERE id > ? ORDER BY id ASC LIMIT 500', [$last]);
                foreach ($rows as $r) {
                    gzwrite($gz, json_encode(['t' => $t, 'r' => $r], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
                    $last = (int) $r['id'];
                }
            } while (count($rows) === 500);
        }
        gzclose($gz);
        return [$tmp, $name];
    }

    /** 读出备份说明（不还原） */
    public static function meta(string $file): array
    {
        $gz = @gzopen($file, 'rb');
        if (!$gz) {
            throw new RuntimeException('无法读取备份文件');
        }
        $line = gzgets($gz, 1 << 20);
        gzclose($gz);
        $m = json_decode((string) $line, true);
        if (!is_array($m) || !isset($m['meta']['suiyue'])) {
            throw new RuntimeException('这不是岁月博客的备份文件');
        }
        return $m['meta'];
    }

    /**
     * 还原：先清空备份里包含的表，再逐行插入；整个过程在事务中，失败自动回滚
     * 若源站与当前 config.php 的 app_key 不同，自动将 settings 与 storages 中的密文用新密钥重新加密入库
     */
    public static function restore(string $file, string $manualAppKey = ''): array
    {
        @set_time_limit(0);
        $meta = self::meta($file);
        if ((int) ($meta['schema'] ?? 0) > Schema::VERSION) {
            throw new RuntimeException('这份备份来自更新版本的岁月博客（结构版本 ' . $meta['schema'] . '），请先升级程序再还原');
        }
        $curKey = (string) App::config('app_key', '');
        $sourceKey = trim((string) ($meta['app_key'] ?? ''));
        if ($sourceKey === '' && trim($manualAppKey) !== '') {
            $sourceKey = trim($manualAppKey);
        }
        $needRekey = $sourceKey !== '' && $curKey !== '' && !hash_equals($sourceKey, $curKey);
        $rekeyed = 0;
        $unreadableSecrets = 0;

        $defs = Schema::tables();
        $tables = array_intersect(array_keys($meta['tables'] ?? []), array_keys($defs));
        $counts = [];
        $pdo = DB::pdo();
        // MySQL 的 TRUNCATE/DDL 会隐式提交，这里统一用 DELETE，保证能回滚
        DB::tx(function () use ($file, $tables, $defs, &$counts, $pdo, $sourceKey, $curKey, $needRekey, &$rekeyed, &$unreadableSecrets) {
            foreach ($tables as $t) {
                DB::q('DELETE FROM ' . DB::t($t));
                $counts[$t] = 0;
            }
            $gz = gzopen($file, 'rb');
            gzgets($gz, 1 << 20);   // 跳过说明行
            $stmts = [];
            while (!gzeof($gz)) {
                $line = gzgets($gz, 1 << 24);
                if ($line === false || trim($line) === '') {
                    continue;
                }
                $rec = json_decode($line, true);
                if (!is_array($rec) || !isset($rec['t'], $rec['r']) || !in_array($rec['t'], $tables, true)) {
                    continue;
                }
                $t = $rec['t'];
                $row = $rec['r'];
                if ($t === 'settings' && isset($row['value']) && is_string($row['value']) && strpos($row['value'], Secret::PREFIX) === 0) {
                    if ($needRekey) {
                        $plain = Secret::decryptWithKey($row['value'], $sourceKey);
                        if ($plain !== null) {
                            $row['value'] = Secret::encrypt($plain);
                            $rekeyed++;
                        } else {
                            $unreadableSecrets++;
                        }
                    } elseif ($sourceKey === '' && Secret::decryptWithKey($row['value'], $curKey) === null) {
                        $unreadableSecrets++;
                    }
                } elseif ($t === 'storages' && isset($row['config']) && is_string($row['config']) && $row['config'] !== '') {
                    $cfg = json_decode($row['config'], true);
                    if (is_array($cfg)) {
                        $sType = (string) ($row['type'] ?? '');
                        $secretKeys = Storage::SECRET_FIELDS[$sType] ?? [];
                        $changed = false;
                        foreach ($cfg as $ck => $cv) {
                            if (!is_string($cv) || strpos($cv, Secret::PREFIX) !== 0) {
                                continue;
                            }
                            if ($secretKeys && !in_array($ck, $secretKeys, true) && strpos($cv, Secret::PREFIX) !== 0) {
                                continue;
                            }
                            if ($needRekey) {
                                $plain = Secret::decryptWithKey($cv, $sourceKey);
                                if ($plain !== null) {
                                    $cfg[$ck] = Secret::encrypt($plain);
                                    $changed = true;
                                    $rekeyed++;
                                } else {
                                    $unreadableSecrets++;
                                }
                            } elseif ($sourceKey === '' && Secret::decryptWithKey($cv, $curKey) === null) {
                                $unreadableSecrets++;
                            }
                        }
                        if ($changed) {
                            $row['config'] = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        }
                    }
                }

                $cols = array_values(array_intersect(array_keys($row), array_keys($defs[$t]['cols'])));
                $key = $t . ':' . implode(',', $cols);
                if (!isset($stmts[$key])) {
                    $q = array_map([DB::dialect(), 'quote'], $cols);
                    $stmts[$key] = $pdo->prepare('INSERT INTO ' . DB::t($t) . ' (' . implode(',', $q) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
                }
                $vals = [];
                foreach ($cols as $col) {
                    $vals[] = $row[$col];
                }
                $stmts[$key]->execute($vals);
                $counts[$t]++;
            }
            gzclose($gz);
        });
        // SQLite 的自增计数在 DELETE + 指定 id 插入后会自动跟上；MySQL 也会自动调整 AUTO_INCREMENT
        if ((int) ($meta['schema'] ?? 0) < Schema::VERSION) {
            Schema::migrate();
        } else {
            Settings::set('db_version', (string) Schema::VERSION);
        }
        Settings::reload();
        Storage::resetCache();
        $curFp = $curKey !== '' ? substr(hash('sha256', $curKey), 0, 12) : '';
        $bakFp = (string) ($meta['app_key_fp'] ?? '');
        $keyMismatch = $unreadableSecrets > 0 || ($sourceKey === '' && $bakFp !== '' && $curFp !== '' && !hash_equals($bakFp, $curFp));
        return [
            'meta'               => $meta,
            'counts'             => $counts,
            'key_mismatch'       => $keyMismatch,
            'rekeyed'            => $rekeyed,
            'unreadable_secrets' => $unreadableSecrets,
        ];
    }

    /** 把本机 uploads/ 及私有隔离目录打包（自动跳过 backup/ 避免递归自包含） */
    public static function zipUploads(?string $stamp = null, array $excludeDirs = []): ?array
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $stamp = $stamp ?: date('Ymd-His');
        $tmp = StoragePath::tempFile('syzip');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            return null;
        }
        $skipTop = array_unique(array_merge(['backup'], $excludeDirs));
        $sources = [
            ['dir' => SY_ROOT . '/uploads', 'prefix' => 'uploads/', 'skipBackup' => true],
            ['dir' => (defined('SY_DATA') ? SY_DATA : SY_ROOT . '/data') . '/vault/uploads', 'prefix' => 'vault-uploads/', 'skipBackup' => true],
        ];
        $n = 0;
        foreach ($sources as $src) {
            $dir = rtrim($src['dir'], '/');
            if (!is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile()) {
                    continue;
                }
                $fname = $f->getFilename();
                if ($fname === '.htaccess' || $fname === 'index.html') {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
                $top = explode('/', $rel, 2)[0];
                if ($src['skipBackup'] && in_array(strtolower($top), $skipTop, true)) {
                    continue;
                }
                $zip->addFile($f->getPathname(), $src['prefix'] . $rel);
                $n++;
                if ($n % 150 === 0) {
                    $zip->close();
                    if ($zip->open($tmp) !== true) {
                        @unlink($tmp);
                        return null;
                    }
                }
            }
        }
        $zip->close();
        if ($n === 0) {
            @unlink($tmp);
            return null;
        }
        return [$tmp, self::PREFIX . $stamp . '-uploads.zip'];
    }

    /** 校验附件备份包（.zip）结构与路径安全性，防止路径穿越和可执行脚本注入 */
    public static function inspectUploadsZip(string $file): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未启用 ZipArchive 扩展，无法还原附件备份包');
        }
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('附件备份包损坏或格式无效');
        }
        try {
            $total = 0;
            $pub = 0;
            $vault = 0;
            $bytes = 0;
            $skipped = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rawName = (string) $zip->getNameIndex($i);
                $stat = $zip->statIndex($i) ?: [];
                $parsed = self::parseUploadZipEntry($rawName, $stat);
                if (!empty($parsed['skip'])) {
                    if (!empty($parsed['security'])) {
                        $skipped++;
                    }
                    continue;
                }
                $total++;
                if ($parsed['bucket'] === 'vault') {
                    $vault++;
                } else {
                    $pub++;
                }
                $bytes += (int) $parsed['size'];
            }
            if ($total === 0) {
                throw new RuntimeException('这不是有效的岁月博客附件备份包（未找到 uploads/ 或 vault-uploads/ 文件）');
            }
            return [
                'files'   => $total,
                'uploads' => $pub,
                'vault'   => $vault,
                'bytes'   => $bytes,
                'skipped' => $skipped,
            ];
        } finally {
            $zip->close();
        }
    }

    /** 将本机附件备份包（-uploads.zip）安全流式还原到 uploads/ 与 data/vault/uploads/ */
    public static function restoreUploads(string $file): array
    {
        @set_time_limit(0);
        self::inspectUploadsZip($file);
        App::ensureProtectedDirs();

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('无法打开附件备份包');
        }
        $pubRoot = SY_ROOT . '/uploads';
        $vaultRoot = (defined('SY_DATA') ? SY_DATA : SY_ROOT . '/data') . '/vault/uploads';
        $restored = 0;
        $skipped = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rawName = (string) $zip->getNameIndex($i);
                $stat = $zip->statIndex($i) ?: [];
                $parsed = self::parseUploadZipEntry($rawName, $stat);
                if (!empty($parsed['skip'])) {
                    if (!empty($parsed['security'])) {
                        $skipped++;
                    }
                    continue;
                }
                $isVault = $parsed['bucket'] === 'vault';
                $dest = ($isVault ? $vaultRoot : $pubRoot) . '/' . $parsed['rel'];
                $dir = dirname($dest);
                if (!is_dir($dir) && !@mkdir($dir, $isVault ? 0750 : 0755, true)) {
                    throw new RuntimeException('无法创建还原目录：' . dirname($parsed['rel']));
                }
                if (is_link($dir) || is_link($dest)) {
                    $skipped++;
                    continue;
                }
                $in = $zip->getStream($rawName);
                if (!$in) {
                    throw new RuntimeException('读取压缩条目失败：' . $parsed['rel']);
                }
                $tmpPart = StoragePath::tempFile('syu');
                if ($tmpPart === false) {
                    fclose($in);
                    throw new RuntimeException('无法创建还原临时文件');
                }
                $out = @fopen($tmpPart, 'wb');
                if (!$out) {
                    fclose($in);
                    @unlink($tmpPart);
                    throw new RuntimeException('无法写入还原临时文件');
                }
                $copied = @stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                if ($copied === false) {
                    @unlink($tmpPart);
                    throw new RuntimeException('解压文件失败：' . $parsed['rel']);
                }
                if (!@rename($tmpPart, $dest)) {
                    if (!@copy($tmpPart, $dest)) {
                        @unlink($tmpPart);
                        throw new RuntimeException('写入还原文件失败：' . $parsed['rel']);
                    }
                    @unlink($tmpPart);
                }
                @chmod($dest, $isVault ? 0640 : 0644);
                $restored++;
            }
        } finally {
            $zip->close();
            App::ensureProtectedDirs();
        }
        return ['restored' => $restored, 'skipped' => $skipped];
    }

    /** 解析并校验 zip 条目路径（防 Zip Slip、符号链接与可执行脚本） */
    private static function parseUploadZipEntry(string $rawName, array $stat): array
    {
        if ($rawName === '' || substr($rawName, -1) === '/' || substr($rawName, -1) === '\\') {
            return ['skip' => true, 'security' => false];
        }
        if (strpos($rawName, "\0") !== false) {
            throw new RuntimeException('附件备份包包含非法文件名，已中止还原');
        }
        $norm = str_replace('\\', '/', $rawName);
        if ($norm[0] === '/' || preg_match('#^[a-zA-Z]:#', $norm)) {
            throw new RuntimeException('附件备份包包含绝对路径，已中止还原');
        }
        $extAttr = (int) ($stat['external_attributes'] ?? 0);
        if ((($extAttr >> 16) & 0170000) === 0120000) {
            return ['skip' => true, 'security' => true];
        }
        if (strpos($norm, 'uploads/') === 0) {
            $bucket = 'uploads';
            $rel = substr($norm, 8);
        } elseif (strpos($norm, 'vault-uploads/') === 0) {
            $bucket = 'vault';
            $rel = substr($norm, 14);
        } else {
            return ['skip' => true, 'security' => false];
        }
        if ($rel === '') {
            return ['skip' => true, 'security' => false];
        }
        $segs = explode('/', $rel);
        foreach ($segs as $seg) {
            if ($seg === '..') {
                throw new RuntimeException('附件备份包包含越权路径（..），已中止还原');
            }
            if ($seg === '' || $seg === '.') {
                return ['skip' => true, 'security' => true];
            }
        }
        $fname = $segs[count($segs) - 1];
        $fnameLower = strtolower($fname);
        if ($fnameLower === '.htaccess' || $fnameLower === 'index.html' || $fnameLower === '.ds_store' || $fnameLower === 'thumbs.db') {
            return ['skip' => true, 'security' => false];
        }
        $topLower = strtolower($segs[0]);
        if ($topLower === 'backup' || $topLower === '_private') {
            return ['skip' => true, 'security' => false];
        }
        $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
        foreach (Upload::DENY_EXT as $denyExt) {
            if ($ext === $denyExt || strpos($fnameLower, '.' . $denyExt . '.') !== false) {
                return ['skip' => true, 'security' => true];
            }
        }
        if (Upload::isHighRisk($fname, '')) {
            $bucket = 'vault';
        }
        return [
            'skip'   => false,
            'bucket' => $bucket,
            'rel'    => $rel,
            'size'   => (int) ($stat['size'] ?? 0),
        ];
    }

    // ---------- 执行一次备份（手动或定时） ----------

    public static function run(string $type = 'manual'): array
    {
        $lock = SY_DATA . '/backup.lock';
        $fp = @fopen($lock, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('另一个备份正在进行中');
        }
        $files = [];
        try {
            $stamp = date('Ymd-His');
            $createdAt = now();
            list($row, $root) = Storage::forBusiness('backup');
            $remote = trim((string) setting('backup_remote_path', ''));
            $dir = $remote !== '' ? StoragePath::dir($remote) : $root;
            $drv = Storage::driver((int) $row['id']);
            list($tmp, $name) = self::dump(setting('backup_with_config', '1') === '1', $stamp);
            $files[] = $tmp;
            $drv->put($dir . $name, $tmp, 'application/gzip');
            $size = (int) filesize($tmp);
            $id = DB::insert('backups', ['file' => $name, 'size' => $size, 'storage_id' => (int) $row['id'], 'path' => $dir . $name,
                'type' => $type, 'status' => 'ok', 'message' => null, 'created_at' => $createdAt]);
            if (setting('backup_with_local', '0') === '1') {
                $excludeTop = [];
                if ($row['type'] === 'local') {
                    $top = explode('/', trim($dir, '/'), 2)[0];
                    if ($top !== '') {
                        $excludeTop[] = strtolower($top);
                    }
                }
                if ($z = self::zipUploads($stamp, $excludeTop)) {
                    $files[] = $z[0];
                    $drv->put($dir . $z[1], $z[0], 'application/zip');
                    DB::insert('backups', ['file' => $z[1], 'size' => (int) filesize($z[0]), 'storage_id' => (int) $row['id'], 'path' => $dir . $z[1],
                        'type' => $type, 'status' => 'ok', 'message' => '本机上传文件', 'created_at' => $createdAt]);
                }
            }
            self::prune();
            Settings::set('backup_last_at', $createdAt);
            Settings::set('backup_last_msg', 'ok');
            return [
                'id'         => $id,
                'file'       => $name,
                'size'       => $size,
                'storage_id' => (int) $row['id'],
                'path'       => $dir . $name,
                'created_at' => $createdAt,
            ];
        } catch (Throwable $e) {
            Settings::set('backup_last_at', now());
            Settings::set('backup_last_msg', mb_substr($e->getMessage(), 0, 300));
            DB::insert('backups', ['file' => '（失败）', 'size' => 0, 'storage_id' => 0, 'path' => '', 'type' => $type, 'status' => 'fail',
                'message' => mb_substr($e->getMessage(), 0, 500), 'created_at' => now()]);
            throw $e;
        } finally {
            foreach ($files as $f) {
                @unlink($f);
            }
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /** 只保留最近 N 份成功的数据库备份，超出的从远程删除 */
    public static function prune(): void
    {
        $keep = max(1, (int) setting('backup_keep', '7'));
        $rows = DB::all('SELECT * FROM ' . DB::t('backups') . " WHERE status = 'ok' AND file LIKE ? ORDER BY created_at DESC, id DESC", ['%.json.gz']);
        foreach (array_slice($rows, $keep) as $old) {
            self::remove($old);
            // 同一时间打包的上传文件 zip 一并清理
            $zip = str_replace('.json.gz', '-uploads.zip', (string) $old['file']);
            foreach (DB::all('SELECT * FROM ' . DB::t('backups') . ' WHERE file = ?', [$zip]) as $z) {
                self::remove($z);
            }
        }
        // 失败记录只留最近 20 条
        $fails = DB::all('SELECT id FROM ' . DB::t('backups') . " WHERE status = 'fail' ORDER BY id DESC");
        foreach (array_slice($fails, 20) as $f) {
            DB::delete('backups', 'id = ?', [$f['id']]);
        }
    }

    public static function remove(array $b): void
    {
        if ($b['status'] === 'ok' && $b['path'] !== '') {
            try {
                Storage::driver((int) $b['storage_id'])->delete((string) $b['path']);
            } catch (Throwable $e) {
                App::log('删除远程备份失败：' . $e->getMessage());
            }
        }
        DB::delete('backups', 'id = ?', [$b['id']]);
    }

    /** 是否到了自动备份的时间 */
    public static function due(): bool
    {
        if (setting('backup_enabled', '1') !== '1') {
            return false;
        }
        $freq = (string) setting('backup_frequency', 'daily');
        if ($freq === 'manual') {
            return false;
        }
        $time = (string) setting('backup_time', '03:00');
        $now = new DateTime();
        $target = new DateTime($now->format('Y-m-d') . ' ' . (preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '03:00'));
        if ($freq === 'weekly') {
            $target->modify('monday this week ' . $target->format('H:i'));
        } elseif ($freq === 'monthly') {
            $target->modify('first day of this month ' . $target->format('H:i'));
        }
        if ($now < $target) {
            // 若今天计划时刻未到，回溯检查上一周期的计划窗口，避免 23:xx 无访客而跨天漏跑
            if ($freq === 'daily') {
                $target->modify('-1 day');
            } elseif ($freq === 'weekly') {
                $target->modify('-7 days');
            } elseif ($freq === 'monthly') {
                $target->modify('-1 month');
            }
        }
        $last = Time::local((string) setting('backup_last_at', ''));
        return !$last || $last < $target;
    }
}
