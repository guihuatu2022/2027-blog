<?php
/**
 * 后台：备份设置、立即备份、列表、下载、还原、删除；以及给服务器定时任务用的 cron 入口
 */
final class BackupController
{
    public static function settings(): void
    {
        Api::admin();
        $freq = (string) ($_POST['backup_frequency'] ?? 'daily');
        $time = (string) ($_POST['backup_time'] ?? '03:00');
        $keep = (int) ($_POST['backup_keep'] ?? 7);
        if (!in_array($freq, ['daily', 'weekly', 'monthly', 'manual'], true)) {
            Api::fail('备份频率无效');
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            Api::fail('执行时间格式应为 03:00');
        }
        if ($keep < 1 || $keep > 365) {
            Api::fail('保留份数为 1–365');
        }
        $remote = trim((string) ($_POST['backup_remote_path'] ?? ''));
        if ($remote !== '') {
            try {
                $remote = StoragePath::dir($remote);
            } catch (RuntimeException $e) {
                Api::fail('远程备份路径：' . $e->getMessage());
            }
        }
        foreach ([
            'backup_enabled' => ($_POST['backup_enabled'] ?? '1') === '1' ? '1' : '0',
            'backup_frequency' => $freq, 'backup_time' => $time, 'backup_keep' => (string) $keep, 'backup_remote_path' => $remote,
            'backup_with_config' => ($_POST['backup_with_config'] ?? '0') === '1' ? '1' : '0',
            'backup_with_local' => ($_POST['backup_with_local'] ?? '0') === '1' ? '1' : '0',
        ] as $k => $v) {
            Settings::set($k, $v);
        }
        if ((string) setting('backup_cron_key', '') === '') {
            Settings::set('backup_cron_key', bin2hex(random_bytes(16)));
        }
        Api::ok([], '备份设置已保存');
    }

    public static function runNow(): void
    {
        Api::admin();
        session_write_close();
        try {
            $r = Backup::run('manual');
        } catch (Throwable $e) {
            Api::fail('备份失败：' . $e->getMessage());
        }
        Api::ok($r, '备份完成：' . $r['file'] . '（' . Storage::human($r['size']) . '）');
    }

    public static function download(array $p): void
    {
        Auth::requireAdmin();
        $b = DB::one('SELECT * FROM ' . DB::t('backups') . " WHERE id = ? AND status = 'ok'", [(int) $p['id']]);
        if (!$b) {
            View::notFound();
            return;
        }
        session_write_close();
        Storage::driver((int) $b['storage_id'])->stream((string) $b['path']);
    }

    public static function delete(): void
    {
        Api::admin();
        $b = DB::one('SELECT * FROM ' . DB::t('backups') . ' WHERE id = ?', [Api::int('id')]);
        if (!$b) {
            Api::fail('备份不存在', 404);
        }
        Backup::remove($b);
        Api::ok([], '备份已删除');
    }

    /** 从远程备份或本地上传备份还原（支持数据库 .json.gz 与本机附件 .zip） */
    public static function restore(): void
    {
        Api::admin();
        if (($_POST['confirm'] ?? '') !== '还原') {
            Api::fail('请输入「还原」两个字确认');
        }
        @set_time_limit(0);
        $tmp = StoragePath::tempFile('syres');
        $preBackup = null;
        $kind = '';
        $r = [];
        try {
            if (!empty($_FILES['file'])) {
                $f = Upload::files('file')[0];
                if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) {
                    throw new RuntimeException(Upload::errorText($f['error']));
                }
                $origName = (string) $f['name'];
                move_uploaded_file($f['tmp'], $tmp);
            } else {
                $b = DB::one('SELECT * FROM ' . DB::t('backups') . " WHERE id = ? AND status = 'ok'", [Api::int('id')]);
                if (!$b) {
                    throw new RuntimeException('备份不存在');
                }
                $origName = (string) $b['file'];
                self::fetch((int) $b['storage_id'], (string) $b['path'], $tmp);
            }

            $lower = strtolower($origName);
            if (substr($lower, -8) === '.json.gz') {
                $kind = 'db';
                Backup::meta($tmp);   // 先确认是有效数据库备份，再动当前数据
            } elseif (substr($lower, -4) === '.zip') {
                $kind = 'uploads';
                Backup::inspectUploadsZip($tmp);   // 先校验附件包，再动本机目录
            } else {
                throw new RuntimeException('仅支持还原数据库备份（.json.gz）或附件备份（.zip）');
            }

            try {
                $preBackup = Backup::run('before-restore');
            } catch (Throwable $e) {
                if (empty($_POST['force'])) {
                    throw new RuntimeException('还原前自动备份当前数据失败（' . $e->getMessage() . '）。为安全起见已停止还原；如确定要继续，请勾选「不备份当前数据，直接还原」');
                }
            }

            if ($kind === 'uploads') {
                session_write_close();
                $r = Backup::restoreUploads($tmp);
                App::migrateVaultFiles();
            } else {
                $oldAppKey = trim((string) ($_POST['old_app_key'] ?? ''));
                $r = Backup::restore($tmp, $oldAppKey);
                // 保留本次「还原前自动备份」记录，避免被旧数据库快照抹掉而变成孤儿文件
                if (is_array($preBackup) && !empty($preBackup['file'])) {
                    $exists = (int) DB::val('SELECT COUNT(*) FROM ' . DB::t('backups') . ' WHERE file = ?', [$preBackup['file']]);
                    if ($exists === 0) {
                        DB::insert('backups', [
                            'file'       => $preBackup['file'],
                            'size'       => (int) $preBackup['size'],
                            'storage_id' => (int) $preBackup['storage_id'],
                            'path'       => (string) $preBackup['path'],
                            'type'       => 'before-restore',
                            'status'     => 'ok',
                            'message'    => '还原前自动备份',
                            'created_at' => (string) $preBackup['created_at'],
                        ]);
                    }
                }
                Settings::set('vault_migrated', '0');
            }
        } catch (Throwable $e) {
            @unlink($tmp);
            Api::fail('还原失败：' . $e->getMessage() . '（当前数据未改动）');
        }
        @unlink($tmp);

        if ($kind === 'uploads') {
            $msg = '附件还原完成，共恢复 ' . (int) ($r['restored'] ?? 0) . ' 个本机文件';
            if (!empty($r['skipped'])) {
                $msg .= '（跳过 ' . (int) $r['skipped'] . ' 个不安全或无效条目）';
            }
            Api::ok([
                'kind'     => 'uploads',
                'reload'   => true,
                'restored' => (int) ($r['restored'] ?? 0),
                'skipped'  => (int) ($r['skipped'] ?? 0),
            ], $msg);
        }

        // 数据库还原后用户表与解锁会话已过期：清空敏感会话并重新登录
        Auth::logout();
        $n = array_sum($r['counts']);
        $msg = '还原完成，共恢复 ' . $n . ' 条数据（来自 ' . ($r['meta']['time'] ?? '') . '）。请用备份时的密码重新登录';
        if (!empty($r['rekeyed'])) {
            $msg .= '；已自动迁移 ' . (int) $r['rekeyed'] . ' 项加密存储/邮件/AI 密钥，立即可用';
        }
        if (!empty($r['key_mismatch'])) {
            $msg .= '；提示：备份内有旧加密配置未能自动解密（请填写源站 old_app_key 后重新还原，或到对应设置重新填写密码）';
        }
        Api::ok(['kind' => 'db', 'url' => url('home', [], 'login=1'), 'key_mismatch' => !empty($r['key_mismatch']), 'rekeyed' => (int) ($r['rekeyed'] ?? 0)], $msg);
    }

    /** 把远程文件取到本地临时文件 */
    private static function fetch(int $sid, string $path, string $dest): void
    {
        $drv = Storage::driver($sid);
        if ($drv instanceof LocalDriver) {
            $abs = $drv->localFile($path);
            if ($abs === null || !@copy($abs, $dest)) {
                throw new RuntimeException('读取本机备份文件失败');
            }
            return;
        }
        $url = (string) $drv->url($path, 600);
        Http::downloadToFile($url, $dest, 300);
    }

    /** 一键导出全部文章为标准 YAML FrontMatter Markdown（优先打包 ZIP，无 ZipArchive 时退化为汇总 .md） */
    public static function exportMarkdown(): void
    {
        Api::admin();
        session_write_close();
        @set_time_limit(0);

        $rows = DB::all(
            'SELECT p.*, COALESCE(c.name, \'\') AS category_name FROM ' . DB::t('posts') . ' p'
            . ' LEFT JOIN ' . DB::t('categories') . ' c ON c.id = p.category_id'
            . ' ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC'
        );
        if (!$rows) {
            Api::fail('目前还没有可导出的文章', 404);
        }

        $usedPaths = [];
        $files = [];
        foreach ($rows as $row) {
            $utc = trim((string) ($row['published_at'] ?: $row['created_at'] ?: now()));
            $dt = Time::local($utc) ?: new DateTime('now');
            $year = $dt->format('Y');
            $ymd = $dt->format('Y-m-d');
            $safeTitle = self::safeExportFilename((string) ($row['title'] ?? ''), (int) $row['id']);
            $entry = "{$year}/{$ymd}-{$safeTitle}.md";
            if (isset($usedPaths[$entry])) {
                $entry = "{$year}/{$ymd}-{$safeTitle}-" . (int) $row['id'] . '.md';
            }
            $usedPaths[$entry] = true;
            $files[] = [
                'path' => $entry,
                'body' => self::buildMarkdownDocument($row, $dt->format('Y-m-d H:i:s')),
            ];
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $stamp = (new DateTime('now'))->format('Ymd_His');

        if (class_exists('ZipArchive')) {
            $tmp = StoragePath::tempFile('symd');
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                @unlink($tmp);
                Api::fail('创建导出压缩包失败', 500);
            }
            foreach ($files as $f) {
                $zip->addFromString($f['path'], $f['body']);
            }
            if (!$zip->close() || !is_file($tmp)) {
                @unlink($tmp);
                Api::fail('生成导出压缩包失败', 500);
            }
            $fname = "suiyue-posts-md-{$stamp}.zip";
            header('Content-Type: application/zip');
            header("Content-Disposition: attachment; filename=\"{$fname}\"; filename*=UTF-8''" . rawurlencode($fname));
            header('Content-Length: ' . filesize($tmp));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            readfile($tmp);
            @unlink($tmp);
            exit;
        }

        $fname = "suiyue-posts-{$stamp}.md";
        header('Content-Type: text/markdown; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"{$fname}\"; filename*=UTF-8''" . rawurlencode($fname));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        foreach ($files as $idx => $f) {
            if ($idx > 0) {
                echo "\n\n";
            }
            echo "<!-- file: {$f['path']} -->\n" . $f['body'];
        }
        exit;
    }

    private static function buildMarkdownDocument(array $row, string $localDate): string
    {
        $title = trim((string) ($row['title'] ?? '无题'));
        $category = trim((string) ($row['category_name'] ?? ''));
        if ($category === '') {
            $category = '未分类';
        }
        $tags = Post::parseTags((string) ($row['tags'] ?? ''));
        $weather = trim((string) ($row['weather'] ?? ''));
        $mood = trim((string) ($row['mood'] ?? ''));
        $vis = trim((string) ($row['visibility'] ?? 'public'));
        $status = trim((string) ($row['status'] ?? 'publish'));

        $body = (string) ($row['content'] ?? '');
        if (($row['editor'] ?? 'md') === 'html') {
            $body = Post::htmlToMarkdown($body);
        }
        $body = str_replace("\r\n", "\n", trim($body));

        $lines = [
            '---',
            'title: ' . self::yamlScalar($title),
            'date: ' . $localDate,
            'category: ' . self::yamlScalar($category),
        ];
        if ($tags) {
            $lines[] = 'tags:';
            foreach ($tags as $t) {
                $lines[] = '  - ' . self::yamlScalar($t);
            }
        } else {
            $lines[] = 'tags: []';
        }
        $lines[] = 'weather: ' . self::yamlScalar($weather);
        $lines[] = 'mood: ' . self::yamlScalar($mood);
        $lines[] = 'visibility: ' . self::yamlScalar($vis);
        $lines[] = 'status: ' . self::yamlScalar($status);
        $lines[] = '---';

        return implode("\n", $lines) . "\n\n" . $body . "\n";
    }

    private static function yamlScalar(string $v): string
    {
        $escaped = str_replace(
            ['\\', '"', "\r", "\n", "\t"],
            ['\\\\', '\\"', '\\r', '\\n', '\\t'],
            $v
        );
        return '"' . $escaped . '"';
    }

    private static function safeExportFilename(string $title, int $id): string
    {
        $clean = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', $title);
        $clean = preg_replace('/\s+/u', ' ', trim((string) $clean));
        $clean = trim(str_replace(['..'], '-', $clean), " .-\t");
        if ($clean === '') {
            return 'post-' . $id;
        }
        if (mb_strlen($clean, 'UTF-8') > 80) {
            $clean = rtrim(mb_substr($clean, 0, 80, 'UTF-8'), " .-");
        }
        return $clean !== '' ? $clean : ('post-' . $id);
    }

    /**
     * 服务器定时任务入口：/cron/backup?key=xxx
     * 宝塔「计划任务 → 访问URL」每小时访问一次即可，到点才会真正备份
     */
    public static function cron(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        $key = (string) setting('backup_cron_key', '');
        if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
            http_response_code(403);
            exit("forbidden\n");
        }
        if (!Backup::due() && empty($_GET['force'])) {
            exit("not due\n");
        }
        try {
            $r = Backup::run('auto');
            exit('ok ' . $r['file'] . "\n");
        } catch (Throwable $e) {
            http_response_code(500);
            exit('fail ' . $e->getMessage() . "\n");
        }
    }
}
