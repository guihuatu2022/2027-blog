<?php
/**
 * 前台网盘：列表、详情、解锁、下载、在线预览
 */
final class DriveController
{
    public static function index(array $params = []): void
    {
        $allCats = Category::list('drive');
        $cats = [];
        foreach ($allCats as $c) {
            if (is_admin() || ($c['visibility'] ?? 'public') !== 'private') {
                $cats[] = $c;
            }
        }
        $catSlug = (string) ($params['slug'] ?? '');
        $current = null;
        if ($catSlug === 'uncategorized') {
            $current = ['id' => 0, 'name' => '未分类', 'slug' => 'uncategorized'];
        } else {
            foreach ($cats as $c) {
                if ($c['slug'] === $catSlug) {
                    $current = $c;
                }
            }
        }
        if ($catSlug !== '' && $current === null) {
            View::notFound();
            return;
        }

        $vw = is_admin() ? '1 = 1' : "COALESCE(c.visibility, 'public') <> 'private'";
        $hasUncat = (int) DB::val(
            'SELECT COUNT(*) FROM ' . DB::t('drive_files') . ' f LEFT JOIN ' . DB::t('categories') . " c ON c.id = f.category_id WHERE {$vw} AND (f.category_id = 0 OR c.id IS NULL)"
        ) > 0;

        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $keep = http_build_query(array_filter(['q' => $q, 'page' => $page > 1 ? $page : null]));
        Url::canonical($current ? url('drive.cat', ['slug' => $current['slug']], $keep) : url('drive', [], $keep));

        $result = DriveFile::paginateFront($page, $current !== null ? (int) $current['id'] : null, $q, 24);

        View::render('front/drive', [
            'title'    => View::title($q !== '' ? '检索「' . $q . '」' : ($current ? $current['name'] : module_name('drive'))),
            'page'     => 'drive',
            'active'   => 'drive',
            'meta'     => FrontController::meta()['drive'],
            'cats'     => $cats,
            'hasUncat' => $hasUncat,
            'current'  => $current,
            'q'        => $q,
            'result'   => $result,
            'groups'   => $result['groups'],
            'volumes'  => $result['volumes'],
        ], 'front');
    }

    /** 构造展卷台所需的单文件元信息 */
    private static function previewMeta(array $row): array
    {
        $ext = strtolower(pathinfo((string) $row['name'], PATHINFO_EXTENSION));
        $mime = (string) ($row['mime'] ?? '');
        $kind = (string) ($row['file_type'] ?? '');
        $mode = Upload::previewMode($ext, $mime, $kind);
        $isPublic = ($row['visibility'] ?? 'public') === 'public' && ($row['category_visibility'] ?? 'public') === 'public';
        $officeUrl = '';
        if ($mode === 'office' && $isPublic) {
            $remote = Storage::publicRemoteUrl((int) $row['storage_id'], (string) $row['path']);
            if ($remote !== null) {
                $officeUrl = 'https://view.officeapps.live.com/op/embed.aspx?src=' . rawurlencode($remote);
            }
        }
        $dt = Time::local($row['created_at'] ?? '');
        $cnDate = Lunar::formatCnWithSolar($dt);
        return [
            'id'              => (int) $row['id'],
            'name'            => (string) $row['name'],
            'ext'             => $ext,
            'kind'            => $kind,
            'mode'            => $mode,
            'can_preview'     => $mode !== null,
            'size_human'      => Storage::human((int) ($row['size'] ?? 0)),
            'size'            => (int) ($row['size'] ?? 0),
            'downloads'       => (int) ($row['downloads'] ?? 0),
            'cn_date'         => $cnDate,
            'url'             => url('drive.download', ['id' => $row['id']], 'inline=1'),
            'proxy_url'       => url('drive.download', ['id' => $row['id']], 'inline=1&proxy=1'),
            'dl_url'          => url('drive.download', ['id' => $row['id']]),
            'lyrics_url'      => $mode === 'audio' ? url('drive.lyrics', ['id' => $row['id']]) : '',
            'preview_url'     => in_array($mode, ['md', 'office'], true) ? url('drive.preview', ['id' => $row['id']]) : '',
            'office_url'      => $officeUrl,
            'is_local_office' => $mode === 'office' && $officeUrl === '',
            'page_url'        => url('drive-file', ['id' => $row['id']]),
            'icon'            => Upload::icon($kind),
        ];
    }

    public static function show(array $p): void
    {
        $f = DriveFile::find((int) $p['id']);
        if (!$f) {
            if (ctype_digit((string) $p['id']) && Category::findBySlug('drive', (string) $p['id'])) {
                self::index(['slug' => (string) $p['id']]);
                return;
            }
            View::notFound();
            return;
        }
        if (!DriveFile::canView($f)) {
            View::notFound();
            return;
        }
        Url::canonical(url('drive-file', ['id' => $f['id']]));
        $collection = trim((string) ($f['collection'] ?? ''));
        $collectionItems = [];
        $playlist = [];
        if ($collection !== '') {
            $collectionItems = DriveFile::collectionItems((int) $f['category_id'], $collection);
            if (count($collectionItems) > 1) {
                foreach ($collectionItems as $item) {
                    $playlist[] = self::previewMeta($item);
                }
            }
        }
        $fileMeta = self::previewMeta($f);
        if (!$playlist) {
            $playlist = [$fileMeta];
        }
        View::render('front/drive-file', [
            'title'           => View::title($f['name']),
            'page'            => 'drive-file',
            'active'          => 'drive',
            'meta'            => FrontController::meta()['drive-file'],
            'file'            => $f,
            'fileMeta'        => $fileMeta,
            'collectionItems' => $collectionItems,
            'playlist'        => $playlist,
        ], 'front');
    }

    /** 下载：?inline=1 用于安全的在线预览；?proxy=1 用于文本/Markdown/代码/CSV/LRC 同源中转（<=2MB） */
    public static function download(array $p): void
    {
        $f = DriveFile::find((int) $p['id']);
        if (!$f || !DriveFile::canView($f)) {
            http_response_code(404);
            exit('文件不存在');
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $mime = (string) ($f['mime'] ?? '');
        $highRisk = Upload::isHighRisk((string) $f['name'], $mime);
        $isProxy = !$highRisk && !empty($_GET['proxy']);
        $public = !$highRisk && $f['visibility'] === 'public' && ($f['category_visibility'] ?? 'public') === 'public';

        if ($isProxy) {
            if (!Upload::isSafeInline($ext, $mime, 'txt')) {
                http_response_code(403);
                exit('该文件类型不支持同源文本中转');
            }
            if ((int) $f['size'] > 2 * 1024 * 1024) {
                http_response_code(413);
                exit('文件超过 2MB 在线阅读限制，请直接下载查看');
            }
            Storage::$forceTextPlain = true;
            session_write_close();
            try {
                Storage::streamDirect((int) $f['storage_id'], (string) $f['path'], $public, true);
            } catch (Throwable $e) {
                App::log('网盘中转失败 #' . $f['id'] . '：' . $e->getMessage());
                http_response_code(502);
                exit('存储暂时无法访问，请稍后再试');
            }
            return;
        }

        $inline = !$highRisk && !empty($_GET['inline']) && Upload::isSafeInline($ext, $mime, (string) $f['file_type']);
        if ($inline && ((string) $f['file_type'] === 'txt' || Upload::isSafeInline($ext, $mime, 'txt'))) {
            Storage::$forceTextPlain = true;
        }
        if (!$inline) {
            $key = 'dl_' . $f['id'];
            if (empty($_SESSION[$key]) || time() - (int) $_SESSION[$key] > 600) {
                $_SESSION[$key] = time();
                DB::q('UPDATE ' . DB::t('drive_files') . ' SET downloads = downloads + 1 WHERE id = ?', [$f['id']]);
            }
        }
        session_write_close();
        try {
            Storage::serve((int) $f['storage_id'], (string) $f['path'], $public, (string) $f['name'], $inline);
        } catch (Throwable $e) {
            App::log('网盘下载失败 #' . $f['id'] . '：' . $e->getMessage());
            http_response_code(502);
            exit('存储暂时无法访问，请稍后再试');
        }
    }

    /** 三级歌词匹配接口：1.同分类/同目录同名 .lrc -> 2.lrclib.net 后端代理（含缓存） -> 3.无歌词 */
    public static function lyrics(array $p): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        $f = DriveFile::find((int) $p['id']);
        if (!$f || !DriveFile::canView($f)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'msg' => '文件不存在'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // 第 1 级 A：同分类/同目录已入库同名 .lrc 文件（严格校验权限）
        $localLrc = DriveFile::findLocalLyrics($f);
        if ($localLrc && (int) ($localLrc['size'] ?? 0) <= 512 * 1024) {
            try {
                $raw = Storage::readLimited((int) $localLrc['storage_id'], (string) $localLrc['path'], 512 * 1024);
                if ($raw !== null) {
                    $txt = trim(self::toUtf8($raw));
                    if ($txt !== '') {
                        echo json_encode([
                            'ok'       => true,
                            'source'   => 'local',
                            'synced'   => (bool) preg_match('/\[\d{1,3}:\d{2}/', $txt),
                            'lyrics'   => $txt,
                            'lrc_name' => (string) $localLrc['name'],
                        ], JSON_UNESCAPED_UNICODE);
                        return;
                    }
                }
            } catch (Throwable $e) {
                App::log('读取本地歌词失败 #' . $localLrc['id'] . '：' . $e->getMessage());
            }
        }

        // 第 1 级 B：同存储同目录伴生 .lrc 直读（无需入库，严格限定 <= 512KB）
        $directLrc = self::readDirectStorageLyrics($f);
        if ($directLrc !== null) {
            echo json_encode($directLrc, JSON_UNESCAPED_UNICODE);
            return;
        }

        // 第 2 级：后台开启联网歌词时，后端代理查询 lrclib.net（超时 4 秒 + 缓存）
        if (setting('drive_lyrics_api_enabled', '1') === '1') {
            session_write_close();
            $hit = self::fetchLrclib((string) $f['name']);
            if ($hit !== null) {
                echo json_encode([
                    'ok'     => true,
                    'source' => 'lrclib',
                    'synced' => $hit['synced'],
                    'lyrics' => $hit['lyrics'],
                ], JSON_UNESCAPED_UNICODE);
                return;
            }
        }

        // 第 3 级：无歌词
        echo json_encode(['ok' => true, 'source' => 'none', 'synced' => false, 'lyrics' => ''], JSON_UNESCAPED_UNICODE);
    }

    /** 直接从同存储同目录读取未入库的同名伴生 .lrc 歌词（<= 512KB，受当前音频权限保护） */
    private static function readDirectStorageLyrics(array $f): ?array
    {
        $path = str_replace('\\', '/', trim((string) ($f['path'] ?? '')));
        if ($path === '') {
            return null;
        }
        $sid = (int) ($f['storage_id'] ?? 0);
        $dir = str_replace('\\', '/', dirname($path));
        $prefix = ($dir === '.' || $dir === '') ? '' : ($dir === '/' ? '/' : rtrim($dir, '/') . '/');
        $stems = array_values(array_unique(array_filter([
            pathinfo(basename($path), PATHINFO_FILENAME),
            pathinfo((string) ($f['name'] ?? ''), PATHINFO_FILENAME),
        ], 'strlen')));
        if (!$stems) {
            return null;
        }
        try {
            $drv = Storage::driver($sid);
        } catch (Throwable $e) {
            return null;
        }
        foreach ($stems as $stem) {
            foreach (['lrc', 'LRC'] as $ext) {
                $candPath = $prefix . $stem . '.' . $ext;
                try {
                    if (!$drv->exists($candPath)) {
                        continue;
                    }
                    $raw = Storage::readLimited($sid, $candPath, 512 * 1024);
                    if ($raw === null) {
                        continue;
                    }
                    $txt = trim(self::toUtf8($raw));
                    if ($txt !== '') {
                        return [
                            'ok'       => true,
                            'source'   => 'local',
                            'synced'   => (bool) preg_match('/\[\d{1,3}:\d{2}/', $txt),
                            'lyrics'   => $txt,
                            'lrc_name' => $stem . '.' . $ext,
                        ];
                    }
                } catch (Throwable $e) {
                    App::log('直读存储伴生歌词失败 #' . $f['id'] . '：' . $e->getMessage());
                }
            }
        }
        return null;
    }

    /** 安全文本/文档结构化预览接口（Markdown 经 Sanitizer 过滤、本地/私有 DOCX/XLSX 轻量解析） */
    public static function previewData(array $p): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        $f = DriveFile::find((int) $p['id']);
        if (!$f || !DriveFile::canView($f)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'msg' => '文件不存在'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $mime = (string) ($f['mime'] ?? '');
        if (Upload::isHighRisk((string) $f['name'], $mime)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => '出于安全限制，该文件类型禁止在线预览'], JSON_UNESCAPED_UNICODE);
            return;
        }
        session_write_close();

        if ($ext === 'md' || $ext === 'markdown') {
            if ((int) $f['size'] > 2 * 1024 * 1024) {
                echo json_encode(['ok' => false, 'msg' => '文件超过 2MB 在线阅读限制，请直接下载查看'], JSON_UNESCAPED_UNICODE);
                return;
            }
            try {
                $raw = Storage::readLimited((int) $f['storage_id'], (string) $f['path'], 2 * 1024 * 1024);
                if ($raw === null) {
                    echo json_encode(['ok' => false, 'msg' => '读取文件失败或超过大小限制'], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $text = self::toUtf8($raw);
                echo json_encode([
                    'ok'   => true,
                    'type' => 'md',
                    'html' => Markdown::toHtml($text),
                    'raw'  => $text,
                ], JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                App::log('Markdown 预览失败 #' . $f['id'] . '：' . $e->getMessage());
                echo json_encode(['ok' => false, 'msg' => '预览解析失败，请下载查看'], JSON_UNESCAPED_UNICODE);
            }
            return;
        }

        if ($ext === 'docx' || $ext === 'xlsx') {
            if (!class_exists('ZipArchive')) {
                echo json_encode(['ok' => false, 'msg' => '服务器未启用 ZipArchive 扩展，请下载后本地查看'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if ((int) $f['size'] > 5 * 1024 * 1024) {
                echo json_encode(['ok' => false, 'msg' => '文档超过 5MB 本地解析限制，请点击下载后用本地软件打开'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $tmp = null;
            try {
                $tmp = Storage::readToTempFile((int) $f['storage_id'], (string) $f['path'], 5 * 1024 * 1024);
                if ($tmp === null) {
                    echo json_encode(['ok' => false, 'msg' => '读取文档失败或超过 5MB 限制，请直接下载查看'], JSON_UNESCAPED_UNICODE);
                    return;
                }
                if ($ext === 'docx') {
                    $html = self::parseDocx($tmp);
                    echo json_encode(['ok' => true, 'type' => 'docx', 'html' => $html], JSON_UNESCAPED_UNICODE);
                } else {
                    $sheets = self::parseXlsx($tmp);
                    echo json_encode(['ok' => true, 'type' => 'xlsx', 'sheets' => $sheets], JSON_UNESCAPED_UNICODE);
                }
            } catch (Throwable $e) {
                App::log('Office 本地解析失败 #' . $f['id'] . '：' . $e->getMessage());
                echo json_encode(['ok' => false, 'msg' => '文档格式较复杂，暂无法本地解析，请直接下载查看'], JSON_UNESCAPED_UNICODE);
            } finally {
                if ($tmp !== null && is_file($tmp)) {
                    @unlink($tmp);
                }
            }
            return;
        }

        echo json_encode(['ok' => false, 'msg' => '该格式暂不支持本地结构化预览，请下载后查看'], JSON_UNESCAPED_UNICODE);
    }

    private static function toUtf8(string $raw): string
    {
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            return substr($raw, 3);
        }
        if (strncmp($raw, "\xFF\xFE", 2) === 0 && function_exists('mb_convert_encoding')) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (strncmp($raw, "\xFE\xFF", 2) === 0 && function_exists('mb_convert_encoding')) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8') && function_exists('mb_convert_encoding')) {
            $conv = @mb_convert_encoding($raw, 'UTF-8', 'GB18030,GBK,BIG5,ISO-8859-1');
            if (is_string($conv) && $conv !== '') {
                return $conv;
            }
        }
        return $raw;
    }

    private static function cleanLyricsQuery(string $filename): string
    {
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        // 去掉常见曲目编号前缀（如 "01. "、"01 - "、"[01] "）
        $stem = preg_replace('/^\s*(?:\[\d{1,3}\]|\d{1,3}\s*[\.\-_、])\s*/u', '', $stem);
        // 去掉常见音质/版本后缀方括号或圆括号说明，保留歌名与歌手
        $stem = preg_replace('/\s*[\[\(【（](?:flac|mp3|wav|ape|hq|sq|lossless|320k|128k|无损|高音质)[\]\)】）]\s*/iu', ' ', $stem);
        $stem = trim(preg_replace('/\s+/u', ' ', str_replace('_', ' ', (string) $stem)));
        return mb_substr($stem, 0, 80, 'UTF-8');
    }

    private static function fetchLrclib(string $filename): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $query = self::cleanLyricsQuery($filename);
        if ($query === '') {
            return null;
        }
        $cacheDir = (defined('SY_DATA') ? SY_DATA : (SY_ROOT . '/data')) . '/cache/lyrics';
        $cacheFile = $cacheDir . '/' . sha1($query) . '.json';
        if (is_file($cacheFile)) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['exp']) && (int) $cached['exp'] > time()) {
                return !empty($cached['hit']) ? $cached['hit'] : null;
            }
        }

        $url = 'https://lrclib.net/api/search?q=' . rawurlencode($query);
        $resp = '';
        $code = 0;
        try {
            $safe = Http::assertPublicUrl($url);
            $r = Http::request('GET', $url, [
                'Accept'     => 'application/json',
                'User-Agent' => 'SuiyueBlog/' . (defined('SY_VERSION') ? SY_VERSION : '1.1'),
            ], null, 4, null, $safe['curl_opts'] + [CURLOPT_CONNECTTIMEOUT => 2]);
            $resp = (string) $r['body'];
            $code = (int) $r['status'];
        } catch (Throwable $e) {
            $resp = '';
            $code = 0;
        }

        $hit = null;
        if ($resp !== '' && $code >= 200 && $code < 300) {
            $list = json_decode($resp, true);
            if (is_array($list)) {
                foreach ($list as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $synced = trim((string) ($item['syncedLyrics'] ?? ''));
                    if ($synced !== '') {
                        $hit = ['synced' => true, 'lyrics' => $synced];
                        break;
                    }
                }
                if ($hit === null) {
                    foreach ($list as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $plain = trim((string) ($item['plainLyrics'] ?? ''));
                        if ($plain !== '') {
                            $hit = ['synced' => false, 'lyrics' => $plain];
                            break;
                        }
                    }
                }
            }
        }

        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0700, true);
        }
        if (is_dir($cacheDir)) {
            $ttl = $hit !== null ? 7 * 86400 : 6 * 3600;
            @file_put_contents($cacheFile, json_encode(['exp' => time() + $ttl, 'hit' => $hit], JSON_UNESCAPED_UNICODE));
        }
        return $hit;
    }

    /** 轻量解析 DOCX 为安全 HTML */
    private static function parseDocx(string $tmpFile): string
    {
        $zip = new ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            throw new RuntimeException('无法打开 DOCX 文件');
        }
        $xmlStr = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xmlStr === false) {
            throw new RuntimeException('DOCX 缺少正文结构');
        }
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!($xml instanceof SimpleXMLElement)) {
            throw new RuntimeException('DOCX XML 解析失败');
        }
        $wNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $body = $xml->children($wNs)->body ?? null;
        if (!$body) {
            return '';
        }
        $renderPara = static function ($p) use ($wNs): string {
            $pChildren = $p->children($wNs);
            $style = '';
            if (isset($pChildren->pPr->pStyle)) {
                $attrs = $pChildren->pPr->pStyle->attributes($wNs);
                $style = (string) ($attrs['val'] ?? '');
            }
            $inner = '';
            foreach ($p->children($wNs) as $nodeName => $node) {
                if ($nodeName !== 'r') {
                    continue;
                }
                $rChildren = $node->children($wNs);
                $txt = '';
                foreach ($rChildren as $rcName => $rc) {
                    if ($rcName === 't') {
                        $txt .= e((string) $rc);
                    } elseif ($rcName === 'br') {
                        $txt .= '<br>';
                    } elseif ($rcName === 'tab') {
                        $txt .= '&emsp;';
                    }
                }
                if ($txt === '') {
                    continue;
                }
                if (isset($rChildren->rPr->b)) {
                    $txt = '<strong>' . $txt . '</strong>';
                }
                if (isset($rChildren->rPr->i)) {
                    $txt = '<em>' . $txt . '</em>';
                }
                $inner .= $txt;
            }
            if (trim(strip_tags($inner)) === '') {
                return '';
            }
            if (preg_match('/^(?:Heading|标题)?([1-4])$/i', $style, $m)) {
                $lv = (int) $m[1];
                return "<h{$lv}>{$inner}</h{$lv}>";
            }
            return '<p>' . $inner . '</p>';
        };

        $out = [];
        foreach ($body->children($wNs) as $tag => $el) {
            if ($tag === 'p') {
                $h = $renderPara($el);
                if ($h !== '') {
                    $out[] = $h;
                }
            } elseif ($tag === 'tbl') {
                $trs = [];
                foreach ($el->children($wNs)->tr ?? [] as $tr) {
                    $tds = [];
                    foreach ($tr->children($wNs)->tc ?? [] as $tc) {
                        $parts = [];
                        foreach ($tc->children($wNs)->p ?? [] as $tp) {
                            $ph = $renderPara($tp);
                            if ($ph !== '') {
                                $parts[] = $ph;
                            }
                        }
                        $tds[] = '<td>' . ($parts ? implode('', $parts) : '') . '</td>';
                    }
                    if ($tds) {
                        $trs[] = '<tr>' . implode('', $tds) . '</tr>';
                    }
                }
                if ($trs) {
                    $out[] = '<table><tbody>' . implode('', $trs) . '</tbody></table>';
                }
            }
        }
        return Sanitizer::clean($out ? implode("\n", $out) : '<p>（文档正文为空）</p>');
    }

    /** 轻量解析 XLSX（最多 8 个工作表、每表最多 300 行） */
    private static function parseXlsx(string $tmpFile): array
    {
        $zip = new ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            throw new RuntimeException('无法打开 XLSX 文件');
        }
        $loadXml = static function ($name) use ($zip) {
            $s = $zip->getFromName($name);
            if ($s === false) {
                return null;
            }
            $prev = libxml_use_internal_errors(true);
            $x = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            return ($x instanceof SimpleXMLElement) ? $x : null;
        };

        $shared = [];
        if (($ss = $loadXml('xl/sharedStrings.xml')) !== null) {
            foreach ($ss->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string) $si->t;
                } else {
                    $buf = '';
                    foreach ($si->r as $r) {
                        $buf .= (string) ($r->t ?? '');
                    }
                    $shared[] = $buf;
                }
            }
        }

        $targets = [];
        $rels = [];
        if (($rx = $loadXml('xl/_rels/workbook.xml.rels')) !== null) {
            foreach ($rx->Relationship as $rel) {
                $t = ltrim((string) ($rel['Target'] ?? ''), '/');
                if (strpos($t, 'xl/') !== 0) {
                    $t = 'xl/' . $t;
                }
                $rels[(string) ($rel['Id'] ?? '')] = $t;
            }
        }
        if (($wb = $loadXml('xl/workbook.xml')) !== null) {
            $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            foreach ($wb->sheets->sheet ?? [] as $idx => $sh) {
                $rAttrs = $sh->attributes($rNs);
                $rid = (string) ($rAttrs['id'] ?? '');
                $path = $rels[$rid] ?? ('xl/worksheets/sheet' . ($idx + 1) . '.xml');
                $targets[] = ['name' => (string) ($sh['name'] ?? ('Sheet' . ($idx + 1))), 'path' => $path];
                if (count($targets) >= 8) {
                    break;
                }
            }
        }
        if (!$targets) {
            $targets[] = ['name' => 'Sheet1', 'path' => 'xl/worksheets/sheet1.xml'];
        }

        $colIndex = static function (string $ref): int {
            if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
                return 0;
            }
            $letters = strtoupper($m[1]);
            $idx = 0;
            for ($i = 0; $i < strlen($letters); $i++) {
                $idx = $idx * 26 + (ord($letters[$i]) - 64);
            }
            return max(0, $idx - 1);
        };

        $sheets = [];
        foreach ($targets as $t) {
            $ws = $loadXml($t['path']);
            if ($ws === null) {
                continue;
            }
            $rows = [];
            $maxCols = 0;
            $truncated = false;
            foreach ($ws->sheetData->row ?? [] as $rowNode) {
                if (count($rows) >= 300) {
                    $truncated = true;
                    break;
                }
                $rowArr = [];
                foreach ($rowNode->c ?? [] as $c) {
                    $ci = $colIndex((string) ($c['r'] ?? ''));
                    if ($ci >= 40) {
                        continue;
                    }
                    $type = (string) ($c['t'] ?? '');
                    $val = '';
                    if ($type === 's') {
                        $val = $shared[(int) ($c->v ?? 0)] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($c->is->t)) {
                            $val = (string) $c->is->t;
                        } else {
                            foreach ($c->is->r ?? [] as $ir) {
                                $val .= (string) ($ir->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string) ($c->v ?? '0')) === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $val = (string) ($c->v ?? '');
                    }
                    $rowArr[$ci] = $val;
                    if ($ci + 1 > $maxCols) {
                        $maxCols = $ci + 1;
                    }
                }
                if ($rowArr) {
                    $filled = [];
                    for ($k = 0; $k < $maxCols; $k++) {
                        $filled[] = $rowArr[$k] ?? '';
                    }
                    $rows[] = $filled;
                } else {
                    $rows[] = [];
                }
            }
            foreach ($rows as &$r) {
                while (count($r) < $maxCols) {
                    $r[] = '';
                }
            }
            unset($r);
            $sheets[] = ['name' => $t['name'], 'rows' => $rows, 'truncated' => $truncated];
        }
        $zip->close();
        return $sheets;
    }
}
