<?php
/**
 * 轻量 Markdown 解析（无第三方依赖）
 * 支持：标题、段落、换行、引用、有序/无序列表、待办清单、表格、代码块、行内代码、粗体、斜体、删除线、链接、图片与图注、分割线
 * 原文中的 HTML 一律转义，输出结果再经 Sanitizer 过滤，杜绝 XSS
 */
final class Markdown
{
    public static function toHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $text);
        $html = self::blocks($lines);
        return Sanitizer::clean($html);
    }

    private static function blocks(array $lines): string
    {
        $out = [];
        $n = count($lines);
        $i = 0;
        while ($i < $n) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // 代码块 ```
            if (preg_match('/^```\s*([\w\-]*)\s*$/', $line, $m)) {
                $buf = [];
                $i++;
                while ($i < $n && !preg_match('/^```\s*$/', $lines[$i])) {
                    $buf[] = $lines[$i];
                    $i++;
                }
                $i++;
                $lang = $m[1] !== '' ? ' class="language-' . e($m[1]) . '"' : '';
                $out[] = '<pre><code' . $lang . '>' . e(implode("\n", $buf)) . '</code></pre>';
                continue;
            }

            // 标题
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $lv = strlen($m[1]);
                $out[] = "<h{$lv}>" . self::inline($m[2]) . "</h{$lv}>";
                $i++;
                continue;
            }

            // 分割线
            if (preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line)) {
                $out[] = '<hr>';
                $i++;
                continue;
            }

            // 表格（表头行 + 分隔行）
            if ($i + 1 < $n && strpos($line, '|') !== false) {
                $aligns = self::parseTableAlign($lines[$i + 1]);
                if ($aligns !== null) {
                    $headers = self::splitTableRow($line);
                    if (count($headers) > 0 && count($headers) === count($aligns)) {
                        $thead = '<thead><tr>';
                        foreach ($headers as $idx => $cell) {
                            $cls = $aligns[$idx] !== '' ? ' class="text-' . $aligns[$idx] . '"' : '';
                            $thead .= '<th' . $cls . '>' . self::inline($cell) . '</th>';
                        }
                        $thead .= '</tr></thead>';
                        $i += 2;
                        $rowsHtml = [];
                        while ($i < $n && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                            if (preg_match('/^(#{1,6}\s|```|\s*>)/', $lines[$i])) {
                                break;
                            }
                            $cells = self::splitTableRow($lines[$i]);
                            $tr = '<tr>';
                            for ($c = 0; $c < count($headers); $c++) {
                                $cls = $aligns[$c] !== '' ? ' class="text-' . $aligns[$c] . '"' : '';
                                $tr .= '<td' . $cls . '>' . self::inline($cells[$c] ?? '') . '</td>';
                            }
                            $tr .= '</tr>';
                            $rowsHtml[] = $tr;
                            $i++;
                        }
                        $tbody = $rowsHtml ? '<tbody>' . implode('', $rowsHtml) . '</tbody>' : '';
                        $out[] = '<table>' . $thead . $tbody . '</table>';
                        continue;
                    }
                }
            }

            // 引用
            if (preg_match('/^\s*>/', $line)) {
                $buf = [];
                while ($i < $n && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $m)) {
                    $buf[] = $m[1];
                    $i++;
                }
                $out[] = '<blockquote>' . self::blocks($buf) . '</blockquote>';
                continue;
            }

            // 列表（支持 - [ ] / - [x] 待办清单）
            if (preg_match('/^\s*([-*+]|\d+[.)])\s+/', $line, $m)) {
                $ordered = ctype_digit(substr(trim($m[1]), 0, 1));
                $items = [];
                $hasTask = false;
                while ($i < $n && preg_match('/^\s*([-*+]|\d+[.)])\s+(.*)$/', $lines[$i], $m)) {
                    $itemBody = $m[2];
                    if (!$ordered && preg_match('/^\[([ xX])\]\s+(.*)$/', $itemBody, $tm)) {
                        $hasTask = true;
                        $done = strtolower($tm[1]) === 'x';
                        $items[] = '<li class="task-item' . ($done ? ' task-done' : '') . '"><span class="task-box"></span>' . self::inline($tm[2]) . '</li>';
                    } else {
                        $items[] = '<li>' . self::inline($itemBody) . '</li>';
                    }
                    $i++;
                }
                $tag = $ordered ? 'ol' : 'ul';
                $cls = (!$ordered && $hasTask) ? ' class="task-list"' : '';
                $out[] = "<{$tag}{$cls}>" . implode('', $items) . "</{$tag}>";
                continue;
            }

            // 单独一行的图片（带 "图注" 时输出带图注的相框）
            if (preg_match('/^\s*!\[([^\]]*)\]\(\s*([^)\s]+)(?:\s+"([^"]*)")?\s*\)\s*$/', $line, $im)) {
                $src = self::safeUrl($im[2]);
                if ($src !== '') {
                    $alt = e($im[1]);
                    $cap = isset($im[3]) ? trim($im[3]) : '';
                    if ($cap !== '') {
                        $out[] = '<figure><img src="' . e($src) . '" alt="' . $alt . '" loading="lazy"><figcaption class="image-caption">' . e($cap) . '</figcaption></figure>';
                    } else {
                        $out[] = '<img src="' . e($src) . '" alt="' . $alt . '" loading="lazy">';
                    }
                    $i++;
                    continue;
                }
            }

            // 段落：连续非空行合并，行内单换行转 <br>
            $buf = [];
            while ($i < $n && trim($lines[$i]) !== ''
                && !preg_match('/^(#{1,6}\s|```|\s*>|\s*([-*+]|\d+[.)])\s+)/', $lines[$i])
                && !($i + 1 < $n && strpos($lines[$i], '|') !== false && self::parseTableAlign($lines[$i + 1]) !== null)) {
                $buf[] = self::inline(rtrim($lines[$i]));
                $i++;
            }
            $out[] = '<p>' . implode('<br>', $buf) . '</p>';
        }
        return implode("\n", $out);
    }

    /** 拆分 Markdown 表格的一行（跳过反引号与转义管道符） */
    private static function splitTableRow(string $line): array
    {
        $s = trim($line);
        if (strlen($s) > 0 && $s[0] === '|') {
            $s = substr($s, 1);
        }
        if (strlen($s) > 0 && substr($s, -1) === '|' && substr($s, -2) !== '\\|') {
            $s = substr($s, 0, -1);
        }
        $cells = [];
        $cur = '';
        $inCode = false;
        $len = strlen($s);
        for ($k = 0; $k < $len; $k++) {
            $ch = $s[$k];
            if ($ch === '\\' && $k + 1 < $len && $s[$k + 1] === '|') {
                $cur .= '|';
                $k++;
                continue;
            }
            if ($ch === '`') {
                $inCode = !$inCode;
            }
            if ($ch === '|' && !$inCode) {
                $cells[] = trim($cur);
                $cur = '';
            } else {
                $cur .= $ch;
            }
        }
        $cells[] = trim($cur);
        return $cells;
    }

    /** 解析表格分隔行 | --- | :---: | ---: |，不合法返回 null */
    private static function parseTableAlign(string $line): ?array
    {
        if (strpos($line, '|') === false) {
            return null;
        }
        $cells = self::splitTableRow($line);
        if (!$cells) {
            return null;
        }
        $aligns = [];
        foreach ($cells as $c) {
            $c = str_replace(' ', '', $c);
            if (!preg_match('/^:?-{2,}:?$/', $c)) {
                return null;
            }
            $left = $c[0] === ':';
            $right = substr($c, -1) === ':';
            if ($left && $right) {
                $aligns[] = 'center';
            } elseif ($right) {
                $aligns[] = 'right';
            } else {
                $aligns[] = '';
            }
        }
        return $aligns;
    }

    private static function inline(string $s): string
    {
        // 先把行内代码抽出来，避免其中的符号被当作格式
        $codes = [];
        $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code>' . e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x01";
        }, $s);

        $s = e($s);

        // 图片 ![alt](url "title")
        $s = preg_replace_callback('/!\[([^\]]*)\]\(\s*([^)\s]+)(?:\s+&quot;([^)]*)&quot;)?\s*\)/', function ($m) {
            $src = self::safeUrl(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
            if ($src === '') {
                return $m[0];
            }
            $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $m[3] . '"' : '';
            return '<img src="' . e($src) . '" alt="' . $m[1] . '"' . $title . ' loading="lazy" decoding="async">';
        }, $s);

        // 链接 [text](url)
        $s = preg_replace_callback('/\[([^\]]+)\]\(\s*([^)\s]+)\s*\)/', function ($m) {
            $href = self::safeUrl(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
            if ($href === '') {
                return $m[1];
            }
            return '<a href="' . e($href) . '" target="_blank" rel="noopener nofollow">' . $m[1] . '</a>';
        }, $s);

        $s = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/', '<strong>$1$2</strong>', $s);
        $s = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $s);
        $s = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $s);

        return preg_replace_callback("/\x01(\d+)\x01/", function ($m) use ($codes) {
            return $codes[(int) $m[1]] ?? '';
        }, $s);
    }

    /** 只允许 http(s)、站内相对路径、mailto（剔除协议内控制字符，防止绕过） */
    public static function safeUrl(string $url): string
    {
        $url = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', '', $url));
        if ($url === '') {
            return '';
        }
        $probe = preg_replace('/[\x00-\x20\x7f\s]+/u', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($probe === '' || preg_match('/[\x00-\x1f\x7f]/', $probe)) {
            return '';
        }
        if (preg_match('#^(https?:)?//#i', $probe) || preg_match('#^(/|\./|\.\./|\#|\?)#', $probe)
            || preg_match('#^mailto:#i', $probe)) {
            if (preg_match('#^(https?:)?//#i', $url) || preg_match('#^(/|\./|\.\./|\#|\?)#', $url)
                || preg_match('#^mailto:#i', $url)) {
                return $url;
            }
            return '';
        }
        if (!preg_match('#^[^/?\#]*:#', $probe)) {
            return $url;
        }
        return '';
    }

    /** 生成纯文本摘要 */
    public static function excerpt(string $html, int $len = 120): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
        return mb_strlen($text) > $len ? mb_substr($text, 0, $len) . '...' : $text;
    }
}
