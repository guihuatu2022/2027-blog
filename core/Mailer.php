<?php
/**
 * 极简 SMTP 发信（支持 SSL 465 / STARTTLS 587 / 明文 25），不依赖第三方库
 * 支持 text/plain + text/html (multipart/alternative) 古典宣纸信笺模板；
 * 用于测试发信、新留言通知博主与博主回复自动通知访客
 */
final class Mailer
{
    /**
     * 读取并组装发信配置（支持传入表单未保存的临时覆盖值）
     *
     * @throws RuntimeException 当必填参数缺失或格式无效时抛出明确提示
     */
    public static function fromSettings(array $overrides = [], bool $requireMailTo = true): array
    {
        $pick = static function (string $key, string $default = '') use ($overrides): string {
            if (array_key_exists($key, $overrides)) {
                return trim((string) $overrides[$key]);
            }
            return trim((string) setting($key, $default));
        };

        $host = str_replace(["\r", "\n"], '', $pick('smtp_host', ''));
        $portRaw = $pick('smtp_port', '465');
        $port = ctype_digit($portRaw) ? (int) $portRaw : (int) $portRaw;
        if ($port < 1 || $port > 65535) {
            $port = 465;
        }
        $secure = $pick('smtp_secure', 'ssl');
        if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
            $secure = 'ssl';
        }
        $user = str_replace(["\r", "\n"], '', $pick('smtp_user', ''));
        $passOverride = array_key_exists('smtp_pass', $overrides) ? (string) $overrides['smtp_pass'] : '';
        if ($passOverride !== '') {
            $pass = $passOverride;
        } else {
            $enc = (string) setting('smtp_pass', '');
            $pass = $enc !== '' ? Secret::decrypt($enc) : '';
        }
        $from = str_replace(["\r", "\n"], '', $pick('smtp_from', ''));
        if ($from === '') {
            $from = $user;
        }
        $mailTo = str_replace(["\r", "\n"], '', $pick('mail_to', ''));

        if ($host === '') {
            throw new RuntimeException('请填写 SMTP 服务器地址');
        }
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('请填写有效的发件地址或 SMTP 账号');
        }
        if ($user !== '' && $pass === '') {
            throw new RuntimeException('请填写 SMTP 密码 / 授权码');
        }
        if ($requireMailTo && ($mailTo === '' || !filter_var($mailTo, FILTER_VALIDATE_EMAIL))) {
            throw new RuntimeException('请填写有效的接收通知邮箱');
        }

        return [
            'host'    => $host,
            'port'    => $port,
            'secure'  => $secure,
            'user'    => $user,
            'pass'    => $pass,
            'from'    => $from,
            'mail_to' => $mailTo,
        ];
    }

    /** 发送邮件（支持纯文本 + 内联宣纸 HTML 双格式 multipart/alternative） */
    public static function send(string $to, string $subject, string $text, string $html = '', ?array $cfg = null): void
    {
        $to = str_replace(["\r", "\n"], '', trim($to));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('收件人邮箱格式不正确');
        }
        if ($cfg === null) {
            $cfg = self::fromSettings([], false);
        }
        $host = (string) $cfg['host'];
        $port = (int) $cfg['port'];
        $secure = (string) $cfg['secure'];
        $user = (string) $cfg['user'];
        $pass = (string) $cfg['pass'];
        $from = (string) $cfg['from'];

        $subject = str_replace(["\r", "\n"], ' ', trim($subject));
        $site = str_replace(["\r", "\n"], ' ', trim((string) setting('blog_title', '岁月博客'))) ?: '岁月博客';

        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException('连接邮件服务器失败：' . $errstr);
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp) {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $c, array $ok) use ($fp, $read) {
            if ($c !== '') {
                fwrite($fp, $c . "\r\n");
            }
            $r = $read();
            if (!in_array((int) substr($r, 0, 3), $ok, true)) {
                throw new RuntimeException('SMTP 错误：' . trim($r));
            }
            return $r;
        };
        try {
            $cmd('', [220]);
            $ehlo = 'EHLO ' . (preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost');
            $cmd($ehlo, [250]);
            if ($secure === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS 失败');
                }
                $cmd($ehlo, [250]);
            }
            if ($user !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode($user), [334]);
                $cmd(base64_encode($pass), [235]);
            }
            $cmd('MAIL FROM:<' . $from . '>', [250]);
            $cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $cmd('DATA', [354]);
            $headers = [
                'Date: ' . date('r'),
                'From: =?UTF-8?B?' . base64_encode($site) . '?= <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . (parse_url('http://' . $host, PHP_URL_HOST) ?: 'suiyue') . '>',
            ];
            if ($html !== '') {
                $boundary = 'sy_alt_' . bin2hex(random_bytes(10));
                $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
                $mimeBody = "This is a multi-part message in MIME format.\r\n\r\n"
                    . '--' . $boundary . "\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($text)) . "\r\n"
                    . '--' . $boundary . "\r\n"
                    . "Content-Type: text/html; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($html)) . "\r\n"
                    . '--' . $boundary . '--';
            } else {
                $headers[] = 'Content-Type: text/plain; charset=UTF-8';
                $headers[] = 'Content-Transfer-Encoding: base64';
                $mimeBody = chunk_split(base64_encode($text));
            }
            $body = implode("\r\n", $headers) . "\r\n\r\n" . $mimeBody;
            $cmd($body . "\r\n.", [250]);
            $cmd('QUIT', [221]);
        } finally {
            fclose($fp);
        }
    }

    /** 发送测试邮件（无需先保存，支持前端传入临时表单参数） */
    public static function sendTest(array $overrides = []): string
    {
        $cfg = self::fromSettings($overrides, true);
        $to = $cfg['mail_to'];
        $site = trim((string) setting('blog_title', '岁月博客')) ?: '岁月博客';
        $base = self::siteBase();
        $secureLabels = ['ssl' => 'SSL (465)', 'tls' => 'STARTTLS (587)', 'none' => '明文 (25)'];
        $secLabel = $secureLabels[$cfg['secure']] ?? $cfg['secure'];
        $timeStr = Time::date(now(), true);

        $subject = '【' . $site . '】测试邮件 · 驿传已通';
        $text = "展信安好：\n\n"
            . "收到这封邮件，说明「{$site}」的 SMTP 发信参数已配置妥当，可用于接收新留言提醒及向访客发送回复通知。\n\n"
            . "发件服务器：{$cfg['host']}:{$cfg['port']}（{$secLabel}）\n"
            . "发件人地址：{$cfg['from']}\n"
            . "收件人地址：{$to}\n"
            . "发送时间：{$timeStr}\n\n"
            . "—— {$site} · {$base}\n";

        $html = self::renderPaperMail([
            'site'       => $site,
            'seal'       => self::sealChar($site),
            'kicker'     => '驿传试信',
            'heading'    => '鸿雁已通，发信配置验证成功',
            'badge'      => '测试邮件',
            'badge_tone' => 'teal',
            'intro'      => '展信安好：收到这封测试信笺，说明当前填写的 SMTP 发信参数已经可以正常工作，新留言提醒与悄悄话回复通知均可顺利送达。',
            'blocks'     => [
                [
                    'label' => '本次测试发信参数',
                    'tone'  => 'meta',
                    'rows'  => [
                        ['SMTP 服务器', $cfg['host'] . ':' . $cfg['port'] . '（' . $secLabel . '）'],
                        ['发件地址', $cfg['from']],
                        ['收件地址', $to],
                        ['发信时间', $timeStr],
                    ],
                ],
            ],
            'note'       => '若您在页面点击「发送测试邮件」前修改过参数，别忘了回到弹窗点击「保存设置」使配置持久化。',
            'actions'    => [
                ['text' => '访问网站首页', 'url' => $base . '/', 'primary' => true],
            ],
            'footer'     => $site . ' · 岁月静好，见字如晤',
        ]);

        self::send($to, $subject, $text, $html, $cfg);
        return $to;
    }

    /** 新留言 / 评论通知博主（在页面输出完成后发送，不拖慢访客） */
    public static function notifyComment(array $c, array $target): void
    {
        if (setting('mail_enabled', '0') !== '1') {
            return;
        }
        $to = trim((string) setting('mail_to', ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $site = trim((string) setting('blog_title', '岁月博客')) ?: '岁月博客';
        $author = trim((string) ($c['author'] ?? '访客'));
        $email = trim((string) ($c['email'] ?? ''));
        $content = (string) ($c['content'] ?? '');
        $isPrivate = !empty($c['is_private']);
        $isPending = ($c['status'] ?? '') === 'pending';
        $base = self::siteBase();
        $viewUrl = $base . (string) ($target['url'] ?? '/') . '#c' . (int) ($c['id'] ?? 0);
        $adminUrl = $base . url('admin/comments');
        $targetTitle = (string) ($target['title'] ?? '站点留言');
        $who = $email !== '' ? ($author . '（' . $email . '）') : $author;
        $timeStr = Time::date(now(), true);

        $title = '【' . $site . '】' . ($isPrivate ? '[悄悄话] ' : '') . $author . ' 在「' . $targetTitle . '」留了言';
        $text = $who . ' 写道：' . "\n\n"
            . $content . "\n\n"
            . ($isPending ? "状态：这条留言目前处于待审核状态，审核通过后方会显示。\n" : '')
            . ($isPrivate ? "隐私：这是一条悄悄话，仅博主与留言者本人可见。\n" : '')
            . '位置：' . $targetTitle . "\n"
            . '查看：' . $viewUrl . "\n"
            . '管理：' . $adminUrl . "\n";

        $badges = [];
        if ($isPrivate) {
            $badges[] = '悄悄话 · 仅博主可见';
        }
        if ($isPending) {
            $badges[] = '待审核';
        }
        $html = self::renderPaperMail([
            'site'       => $site,
            'seal'       => self::sealChar($site),
            'kicker'     => $isPrivate ? '密笺呈览' : '鸿雁来信',
            'heading'    => $author . ' 在「' . $targetTitle . '」写下新' . ($isPrivate ? '悄悄话' : '留笺'),
            'badge'      => implode(' · ', $badges),
            'badge_tone' => $isPrivate ? 'red' : ($isPending ? 'gold' : 'teal'),
            'intro'      => '收到一封来自访客的新消息，来信摘要与正文如下：',
            'blocks'     => [
                [
                    'label' => '来信人信息',
                    'tone'  => 'meta',
                    'rows'  => array_values(array_filter([
                        ['访客署名', $author],
                        $email !== '' ? ['留存邮箱', $email] : null,
                        ['所在页面', $targetTitle],
                        ['投递时间', $timeStr],
                    ])),
                ],
                [
                    'label'   => $isPrivate ? '悄悄话正文' : '留言正文',
                    'tone'    => $isPrivate ? 'whisper' : 'quote',
                    'content' => $content,
                ],
            ],
            'note'       => $isPrivate
                ? '此为访客悄悄话，您在后台或前台回信后，系统会自动将原留言与您的回复一并寄送至对方邮箱。'
                : ($isPending ? '当前开启了评论先审核，需在留言管理点击「通过」后才会在前台展示。' : ''),
            'actions'    => [
                ['text' => '前往后台回复', 'url' => $adminUrl, 'primary' => true],
                ['text' => '查看原文位置', 'url' => $viewUrl, 'primary' => false],
            ],
            'footer'     => $site . ' · 新留言提醒',
        ]);

        self::dispatchAsync($to, $title, $text, $html, '留言通知邮件发送失败');
    }

    /** 博主回复访客后自动发信通知（含访客原留言 + 博主回复对照，悄悄话标注私密送达） */
    public static function notifyReply(array $parent, string $replyContent, array $target): void
    {
        if (setting('mail_enabled', '0') !== '1') {
            return;
        }
        if (!empty($parent['is_admin'])) {
            return;
        }
        $to = trim((string) ($parent['email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $site = trim((string) setting('blog_title', '岁月博客')) ?: '岁月博客';
        $guestName = trim((string) ($parent['author'] ?? '朋友')) ?: '朋友';
        $origContent = trim((string) ($parent['content'] ?? ''));
        $replyText = trim($replyContent);
        $isPrivate = !empty($parent['is_private']);
        $targetTitle = (string) ($target['title'] ?? '站点留言');
        $base = self::siteBase();
        $viewUrl = $base . (string) ($target['url'] ?? '/') . (!$isPrivate ? ('#c' . (int) ($parent['id'] ?? 0)) : '');
        $origTime = Time::date((string) ($parent['created_at'] ?? ''), true);
        $replyTime = Time::date(now(), true);

        $subject = '【' . $site . '】' . ($isPrivate ? '悄悄话回信：' : '博主回复了你在「' . $targetTitle . '」的留言');
        $text = "{$guestName}，展信安好：\n\n"
            . "您在「{$site} · {$targetTitle}」的留言收到了博主的新回信。\n"
            . ($isPrivate ? "\n【隐私提示】本条对话为悄悄话，仅通过邮件私密送达给您，不会在网站公开展示。\n" : '')
            . "\n---------------- 您当时的留言" . ($origTime !== '' ? "（{$origTime}）" : '') . " ----------------\n"
            . $origContent . "\n"
            . "\n---------------- 博主的回信（{$replyTime}） ----------------\n"
            . $replyText . "\n"
            . "------------------------------------------------------\n\n"
            . ($isPrivate ? "访问博客：{$base}/\n" : "查看对话现场：{$viewUrl}\n")
            . "\n—— {$site}\n";

        $html = self::renderPaperMail([
            'site'       => $site,
            'seal'       => self::sealChar($site),
            'kicker'     => $isPrivate ? '私密回笺' : '博主回信',
            'heading'    => $guestName . '，见字如晤',
            'badge'      => $isPrivate ? '悄悄话 · 仅邮件私密送达' : '收到新回复',
            'badge_tone' => $isPrivate ? 'red' : 'teal',
            'intro'      => '您在「' . $site . ' · ' . $targetTitle . '」写下的' . ($isPrivate ? '悄悄话' : '留言') . '已收到博主回信，完整对话如下：',
            'blocks'     => [
                [
                    'label'   => '您当时的留言' . ($origTime !== '' ? ' · ' . $origTime : ''),
                    'tone'    => 'quote',
                    'content' => $origContent,
                ],
                [
                    'label'   => '博主的回信 · ' . $replyTime,
                    'tone'    => 'reply',
                    'content' => $replyText,
                ],
            ],
            'note'       => $isPrivate
                ? '私密提示：本条对话为悄悄话，仅通过邮件私密送达给您，不会在网站前台公开展示；后续访客也无法查看您的来信与回信内容。'
                : '本邮件由系统在博主回复后自动寄出，欢迎点击下方按钮回到原文页继续交流。',
            'actions'    => [
                $isPrivate
                    ? ['text' => '回到「' . $site . '」首页', 'url' => $base . '/', 'primary' => true]
                    : ['text' => '前往网页查看完整对话', 'url' => $viewUrl, 'primary' => true],
            ],
            'footer'     => $site . ' · 见字如晤，纸短情长',
        ]);

        self::dispatchAsync($to, $subject, $text, $html, '回复通知邮件发送失败');
    }

    /** 注册请求结束后的异步发信（配合 fastcgi_finish_request 避免阻塞页面响应） */
    private static function dispatchAsync(string $to, string $subject, string $text, string $html, string $errPrefix): void
    {
        register_shutdown_function(function () use ($to, $subject, $text, $html, $errPrefix) {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            try {
                Mailer::send($to, $subject, $text, $html);
            } catch (Throwable $e) {
                App::log($errPrefix . '：' . $e->getMessage());
            }
        });
    }

    private static function siteBase(): string
    {
        return (Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    private static function sealChar(string $site): string
    {
        $custom = trim((string) setting('site_seal_text', ''));
        if ($custom !== '') {
            return mb_substr($custom, 0, 1, 'UTF-8');
        }
        return mb_substr($site, 0, 1, 'UTF-8') ?: '岁';
    }

    private static function escHtml(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function safeHttpUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('#^https?://#i', $url) ? self::escHtml($url) : '#';
    }

    /**
     * 统一古典宣纸风 HTML 邮件模板（全内联 CSS Table 布局，兼容 QQ/163/Gmail 等主流客户端）
     */
    private static function renderPaperMail(array $tpl): string
    {
        $rawSite = (string) ($tpl['site'] ?? '岁月博客');
        $site = self::escHtml($rawSite);
        $seal = self::escHtml((string) ($tpl['seal'] ?? '岁'));
        $kicker = self::escHtml((string) ($tpl['kicker'] ?? '鸿雁传书'));
        $heading = self::escHtml((string) ($tpl['heading'] ?? ''));
        $badge = trim((string) ($tpl['badge'] ?? ''));
        $badgeTone = (string) ($tpl['badge_tone'] ?? 'teal');
        $intro = self::escHtml((string) ($tpl['intro'] ?? ''));
        $note = trim((string) ($tpl['note'] ?? ''));
        $footer = self::escHtml((string) ($tpl['footer'] ?? $rawSite));

        $badgeStyles = [
            'red'  => 'background:#fdf2f0;color:#8b3a3a;border:1px solid #dfb6ae;',
            'gold' => 'background:#fbf6e9;color:#8a6318;border:1px solid #dfcca0;',
            'teal' => 'background:#f1f6f5;color:#4a6b65;border:1px solid #bfd2cd;',
        ];
        $badgeCss = $badgeStyles[$badgeTone] ?? $badgeStyles['teal'];
        $badgeHtml = $badge !== ''
            ? '<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;line-height:1.5;' . $badgeCss . '">' . self::escHtml($badge) . '</span>'
            : '';

        $blocksHtml = '';
        foreach ((array) ($tpl['blocks'] ?? []) as $blk) {
            $bLabel = self::escHtml((string) ($blk['label'] ?? ''));
            $tone = (string) ($blk['tone'] ?? 'quote');
            if (!empty($blk['rows']) && is_array($blk['rows'])) {
                $rowsHtml = '';
                foreach ($blk['rows'] as $row) {
                    $rk = self::escHtml((string) ($row[0] ?? ''));
                    $rv = self::escHtml((string) ($row[1] ?? ''));
                    $rowsHtml .= '<tr>'
                        . '<td style="padding:5px 12px 5px 0;width:92px;vertical-align:top;font-size:13px;color:#787268;white-space:nowrap;">' . $rk . '</td>'
                        . '<td style="padding:5px 0;vertical-align:top;font-size:13px;color:#2c2c2c;word-break:break-all;">' . $rv . '</td>'
                        . '</tr>';
                }
                $blocksHtml .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;background:#f8f3e8;border:1px solid #e6dec6;border-radius:6px;">'
                    . '<tr><td style="padding:14px 16px;">'
                    . ($bLabel !== '' ? '<div style="margin:0 0 8px;font-size:12px;font-weight:700;color:#8b3a3a;letter-spacing:1px;">' . $bLabel . '</div>' : '')
                    . '<table width="100%" cellpadding="0" cellspacing="0" border="0">' . $rowsHtml . '</table>'
                    . '</td></tr></table>';
                continue;
            }
            $bodyHtml = nl2br(self::escHtml((string) ($blk['content'] ?? '')));
            if ($tone === 'reply') {
                $boxStyle = 'background:#fbf7ee;border:1px solid #dcd3b2;border-left:4px solid #8b3a3a;';
                $labelColor = '#8b3a3a';
            } elseif ($tone === 'whisper') {
                $boxStyle = 'background:#fdf8f5;border:1px dashed #c89d95;border-left:4px solid #8b3a3a;';
                $labelColor = '#8b3a3a';
            } else {
                $boxStyle = 'background:#f7f2e6;border:1px solid #e6dec6;border-left:4px solid #bfa57d;';
                $labelColor = '#6e6558';
            }
            $blocksHtml .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;' . $boxStyle . 'border-radius:6px;">'
                . '<tr><td style="padding:14px 18px;">'
                . ($bLabel !== '' ? '<div style="margin:0 0 8px;font-size:12px;font-weight:700;color:' . $labelColor . ';">' . $bLabel . '</div>' : '')
                . '<div style="font-size:15px;line-height:1.8;color:#2c2c2c;word-break:break-word;">' . $bodyHtml . '</div>'
                . '</td></tr></table>';
        }

        $noteHtml = '';
        if ($note !== '') {
            $noteHtml = '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;background:#f7f4ec;border:1px dashed #d3c8aa;border-radius:6px;">'
                . '<tr><td style="padding:11px 15px;font-size:13px;line-height:1.7;color:#5d574f;">'
                . self::escHtml($note)
                . '</td></tr></table>';
        }

        $actionsHtml = '';
        if (!empty($tpl['actions']) && is_array($tpl['actions'])) {
            $btns = '';
            foreach ($tpl['actions'] as $act) {
                $txt = self::escHtml((string) ($act['text'] ?? '查看'));
                $href = self::safeHttpUrl((string) ($act['url'] ?? '#'));
                $isPrimary = !empty($act['primary']);
                $btnStyle = $isPrimary
                    ? 'display:inline-block;margin:0 10px 8px 0;padding:10px 22px;background:#8b3a3a;color:#fdfbf6;text-decoration:none;border-radius:4px;font-size:14px;font-weight:700;border:1px solid #8b3a3a;'
                    : 'display:inline-block;margin:0 10px 8px 0;padding:10px 20px;background:#fdfbf6;color:#8b3a3a;text-decoration:none;border-radius:4px;font-size:14px;font-weight:700;border:1px solid #c9b796;';
                $btns .= '<a href="' . $href . '" target="_blank" style="' . $btnStyle . '">' . $txt . '</a>';
            }
            $actionsHtml = '<div style="padding:4px 0 6px;">' . $btns . '</div>';
        }

        $fontFamily = "'PingFang SC','Hiragino Sans GB','Microsoft YaHei','Noto Serif SC',Georgia,serif";
        return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
            . '<body style="margin:0;padding:0;background-color:#f3ede0;color:#2c2c2c;font-family:' . $fontFamily . ';">'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3ede0;padding:28px 14px;">'
            . '<tr><td align="center">'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#fdfbf6;border:1px solid #dcd3b2;border-radius:8px;overflow:hidden;">'
            // 顶部朱砂金线装饰眉
            . '<tr><td style="height:4px;background-color:#8b3a3a;font-size:0;line-height:0;">&nbsp;</td></tr>'
            // 信笺抬头（网站名称 + 朱砂印章）
            . '<tr><td style="padding:22px 26px 16px;border-bottom:1px dashed #dcd3b2;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td style="vertical-align:middle;">'
            . '<div style="font-size:12px;color:#8b3a3a;letter-spacing:2px;margin:0 0 4px;">' . $kicker . '</div>'
            . '<div style="font-size:19px;font-weight:700;color:#2c2c2c;letter-spacing:1px;">' . $site . '</div>'
            . '</td>'
            . '<td align="right" style="vertical-align:middle;width:44px;">'
            . '<div style="width:38px;height:38px;line-height:38px;text-align:center;background:#8b3a3a;color:#fdfbf6;font-size:18px;font-weight:700;border-radius:4px;border:1px solid #6e2929;">' . $seal . '</div>'
            . '</td>'
            . '</tr></table>'
            . '</td></tr>'
            // 正文主区
            . '<tr><td style="padding:24px 26px 20px;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px;"><tr>'
            . '<td style="vertical-align:middle;font-size:18px;font-weight:700;color:#2c2c2c;line-height:1.45;">' . $heading . '</td>'
            . ($badgeHtml !== '' ? '<td align="right" style="vertical-align:middle;white-space:nowrap;padding-left:10px;">' . $badgeHtml . '</td>' : '')
            . '</tr></table>'
            . ($intro !== '' ? '<p style="margin:0 0 18px;font-size:14px;line-height:1.8;color:#524d45;">' . $intro . '</p>' : '')
            . $blocksHtml
            . $noteHtml
            . $actionsHtml
            . '</td></tr>'
            // 信尾页脚
            . '<tr><td style="padding:14px 26px;background:#f7f1e3;border-top:1px solid #e6dec6;font-size:12px;line-height:1.6;color:#787268;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td>' . $footer . '</td>'
            . '<td align="right" style="color:#9a9080;">纸短情长 · 此信由系统代寄</td>'
            . '</tr></table>'
            . '</td></tr>'
            . '</table>'
            . '</td></tr></table>'
            . '</body></html>';
    }
}
