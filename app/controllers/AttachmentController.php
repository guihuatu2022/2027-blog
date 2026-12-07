<?php
/**
 * 文章附件：上传后按 年/月/日 自动归档；插图可直接插入正文
 */
final class AttachmentController
{
    public static function list(): void
    {
        Api::admin();
        $postId = Api::int('post_id');
        $rows = DB::all('SELECT a.*, s.name AS storage_name FROM ' . DB::t('attachments') . ' a LEFT JOIN ' . DB::t('storages')
            . " s ON s.id = a.storage_id WHERE a.owner_type = 'post' AND a.owner_id = ? ORDER BY a.id ASC", [$postId]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'], 'name' => $r['name'], 'size' => Storage::human((int) $r['size']), 'path' => $r['path'],
                'storage' => $r['storage_name'], 'image' => strpos((string) $r['mime'], 'image/') === 0,
                'url' => self::publicUrl((int) $r['id']),
            ];
        }
        Api::ok(['files' => $out], '');
    }

    public static function upload(): void
    {
        Api::admin();
        @set_time_limit(300);
        $postId = Api::int('post_id');
        if ($postId <= 0 || !Post::find($postId)) {
            Api::fail('请先保存文章（存为草稿即可），再上传附件');
        }
        $files = Upload::files('file');
        if (!$files) {
            Api::fail('没有收到文件，可能超过了服务器上传上限（' . ini_get('upload_max_filesize') . '）');
        }
        $f = $files[0];
        $webpTmp = null;
        $cleanTmp = null;
        try {
            list(, $mime) = Upload::check($f, false);
            Upload::checkWebSafe((string) $f['name'], $mime);
            $uploadFile = $f['tmp'];
            $uploadName = (string) $f['name'];
            $uploadMime = $mime;
            $fileSize = (int) $f['size'];
            if (strpos($mime, 'image/') === 0) {
                $webpTmp = ($mime !== 'image/gif' && $mime !== 'image/webp')
                    ? Image::toWebp($f['tmp'], 85)
                    : null;
                if ($webpTmp !== null) {
                    $uploadFile = $webpTmp;
                    $fileSize = (int) filesize($webpTmp);
                    $uploadName = Image::webpFilename($uploadName);
                    $uploadMime = 'image/webp';
                } else {
                    $cleanTmp = Image::stripGps($f['tmp']);
                    if ($cleanTmp !== null) {
                        $uploadFile = $cleanTmp;
                        $fileSize = (int) filesize($cleanTmp);
                    }
                }
            }
            list($sid, $path, $final) = Storage::upload('post', date('Y/m/d'), $uploadFile, $uploadName, $uploadMime);
            $postRow = Post::find($postId);
            $isPublicPost = $postRow && $postRow['status'] === 'publish' && $postRow['visibility'] === 'public' && (string) $postRow['published_at'] <= now();
            Storage::syncPrivacy($sid, $path, !$isPublicPost);
        } catch (Throwable $e) {
            Api::fail('「' . $f['name'] . '」上传失败：' . $e->getMessage());
        } finally {
            if ($webpTmp) {
                @unlink($webpTmp);
            }
            if ($cleanTmp) {
                @unlink($cleanTmp);
            }
        }
        $id = DB::insert('attachments', [
            'owner_type' => 'post', 'owner_id' => $postId, 'storage_id' => $sid, 'path' => $path, 'name' => $final,
            'size' => $fileSize, 'mime' => mb_substr($uploadMime, 0, 100), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Api::ok(['id' => $id, 'url' => self::publicUrl($id), 'image' => strpos($uploadMime, 'image/') === 0, 'name' => $final, 'size' => Storage::human($fileSize)], '已上传');
    }

    /**
     * 插入正文用的网址：只用路径（/index.php/media/attachment/1），不带域名
     * 这样换域名、开关伪静态时旧链接依然能用（旧格式地址会被兼容）
     */
    private static function publicUrl(int $id): string
    {
        return url('media.attachment', ['id' => $id]);
    }

    public static function delete(): void
    {
        Api::admin();
        DB::delete('attachments', "id = ? AND owner_type = 'post'", [Api::int('id')]);
        Api::ok([], '已从文章移除（存储中的文件保留）');
    }

    /** 前台访问附件：跟随文章权限 */
    public static function serve(array $p): void
    {
        $a = DB::one('SELECT * FROM ' . DB::t('attachments') . " WHERE id = ? AND owner_type = 'post'", [(int) $p['id']]);
        $post = $a ? Post::find((int) $a['owner_id']) : null;
        if (!$a || !$post || !Post::canView($post) || !Post::unlocked($post)) {
            http_response_code(404);
            exit;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $public = $post['visibility'] === 'public' && $post['status'] === 'publish' && (string) $post['published_at'] <= now();
            // 图片在正文里直接显示；其他文件以下载方式打开
            $isImage = strpos((string) $a['mime'], 'image/') === 0 && !Upload::isHighRisk((string) $a['name'], (string) $a['mime']);
            Storage::serve((int) $a['storage_id'], (string) $a['path'], $public, (string) $a['name'], $isImage);
        } catch (Throwable $e) {
            App::log('附件输出失败 #' . $a['id'] . '：' . $e->getMessage());
            http_response_code(502);
            exit;
        }
    }
}
