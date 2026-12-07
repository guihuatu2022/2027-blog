<?php
/**
 * 免费 / 兼容 AI 写作助手客户端（由后端代理请求，API Key 仅在服务端解密）
 * 支持三类接口：
 *  - gemini     : Google Gemini generateContent
 *  - cloudflare : Cloudflare Workers AI（支持原生 /accounts/{id}/ai/run/... 及 /v1 OpenAI 兼容端点）
 *  - openai     : OpenAI 及任意兼容 /chat/completions 接口
 */
final class AiClient
{
    const TIMEOUT = 45;
    const MAX_INPUT_CHARS = 24000;
    const PROVIDERS = [
        'gemini'     => 'Google Gemini',
        'cloudflare' => 'Cloudflare Workers AI',
        'openai'     => 'OpenAI 兼容接口',
    ];

    public static function defaultModel(string $provider): string
    {
        switch ($provider) {
            case 'gemini':
                return 'gemini-2.5-flash';
            case 'cloudflare':
                return '@cf/meta/llama-3.1-8b-instruct';
            case 'openai':
            default:
                return 'gpt-4o-mini';
        }
    }

    public static function defaultBaseUrl(string $provider): string
    {
        switch ($provider) {
            case 'gemini':
                return 'https://generativelanguage.googleapis.com';
            case 'cloudflare':
                return 'https://api.cloudflare.com/client/v4';
            case 'openai':
            default:
                return 'https://api.openai.com/v1';
        }
    }

    /** 读取系统设置中的 AI 配置（允许测试连通性时传入未保存表单的临时覆盖值） */
    public static function fromSettings(array $overrides = []): array
    {
        $provider = trim((string) ($overrides['provider'] ?? Settings::get('ai_provider', 'gemini')));
        if (!isset(self::PROVIDERS[$provider])) {
            $provider = 'gemini';
        }
        $baseUrl = trim((string) ($overrides['base_url'] ?? Settings::get('ai_base_url', '')));
        $accountId = trim((string) ($overrides['account_id'] ?? Settings::get('ai_account_id', '')));
        $model = trim((string) ($overrides['model'] ?? Settings::get('ai_model', '')));
        if ($model === '') {
            $model = self::defaultModel($provider);
        }
        $plainKey = trim((string) ($overrides['api_key'] ?? ''));
        if ($plainKey === '') {
            $enc = trim((string) Settings::get('ai_api_key_enc', ''));
            $plainKey = $enc !== '' ? trim(Secret::decrypt($enc)) : '';
        }
        return [
            'enabled'    => Settings::get('ai_enabled', '0') === '1',
            'provider'   => $provider,
            'base_url'   => $baseUrl,
            'account_id' => $accountId,
            'model'      => $model,
            'api_key'    => $plainKey,
        ];
    }

    /** 检查是否已具备可用凭证 */
    public static function isReady(?array $cfg = null): bool
    {
        $cfg = $cfg ?? self::fromSettings();
        if (!$cfg['enabled'] || $cfg['api_key'] === '') {
            return false;
        }
        if ($cfg['provider'] === 'cloudflare' && strpos($cfg['base_url'], '/v1') === false && $cfg['account_id'] === '') {
            return false;
        }
        return true;
    }

    /** 校验基础地址是否合法且指向公网 HTTP/HTTPS 目标 */
    public static function validateBaseUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return 'Base URL 格式无效，请填写以 http:// 或 https:// 开头的完整地址';
        }
        try {
            Http::assertPublicUrl($url);
        } catch (Throwable $e) {
            return 'Base URL 不安全或无法解析公网地址：' . $e->getMessage();
        }
        return null;
    }

    /** 校验目标公网地址并固定解析 IP 后发送 POST JSON 请求 */
    private static function postJson(string $url, array $headers, string $payload, int $timeout): array
    {
        $safe = Http::assertPublicUrl($url);
        return Http::request('POST', $url, $headers, $payload, $timeout, null, $safe['curl_opts']);
    }

    /** 校验目标公网地址并固定解析 IP 后发送 GET JSON 请求 */
    private static function getJson(string $url, array $headers, int $timeout = 20): array
    {
        $safe = Http::assertPublicUrl($url);
        return Http::request('GET', $url, $headers, '', $timeout, null, $safe['curl_opts']);
    }

    /** 自动拉取当前服务商可用模型列表（支持 Gemini / Cloudflare / OpenAI 兼容） */
    public static function listModels(array $cfg): array
    {
        try {
            $apiKey = trim((string) ($cfg['api_key'] ?? ''));
            if ($apiKey === '') {
                throw new RuntimeException('请先填写 API Key');
            }
            $provider = (string) ($cfg['provider'] ?? 'gemini');
            $baseErr = self::validateBaseUrl((string) ($cfg['base_url'] ?? ''));
            if ($baseErr !== null) {
                throw new RuntimeException($baseErr);
            }

            $models = [];
            if ($provider === 'gemini') {
                $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('gemini'), '/');
                $base = preg_replace('#/models(?:/[^/?]+(?::generateContent)?)?$#i', '', $base);
                $url = preg_match('#/v1(beta)?$#i', $base)
                    ? ($base . '/models?pageSize=100')
                    : ($base . '/v1beta/models?pageSize=100');
                $resp = self::getJson($url, ['x-goog-api-key' => $apiKey], 20);
                $data = self::decodeJsonResponse($resp, 'Gemini');
                foreach ((array) ($data['models'] ?? []) as $m) {
                    if (!is_array($m) || empty($m['name'])) {
                        continue;
                    }
                    $methods = (array) ($m['supportedGenerationMethods'] ?? []);
                    if ($methods && !in_array('generateContent', $methods, true)) {
                        continue;
                    }
                    $id = preg_replace('#^models/#', '', (string) $m['name']);
                    if ($id === '') {
                        continue;
                    }
                    $disp = trim((string) ($m['displayName'] ?? ''));
                    $models[$id] = [
                        'id'    => $id,
                        'label' => ($disp !== '' && $disp !== $id) ? ($id . ' (' . $disp . ')') : $id,
                    ];
                }
            } elseif ($provider === 'cloudflare') {
                $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('cloudflare'), '/');
                if (preg_match('#/v1(/chat/completions)?$#i', $base) || strpos($base, '/v1/') !== false) {
                    $models = self::fetchOpenAiModels($base, $apiKey);
                } else {
                    $acc = trim((string) ($cfg['account_id'] ?? ''));
                    if ($acc === '') {
                        throw new RuntimeException('使用 Cloudflare Workers AI 原生接口需要填写 Account ID');
                    }
                    $baseRoot = preg_replace('#/accounts/[^/]+/ai(?:/.*)?$#i', '', $base);
                    $url = rtrim($baseRoot, '/') . '/accounts/' . rawurlencode($acc) . '/ai/models/search?per_page=100';
                    $resp = self::getJson($url, ['Authorization' => 'Bearer ' . $apiKey], 20);
                    $data = self::decodeJsonResponse($resp, 'Cloudflare Workers AI');
                    foreach ((array) ($data['result'] ?? []) as $m) {
                        if (!is_array($m) || empty($m['name'])) {
                            continue;
                        }
                        $taskName = strtolower((string) ($m['task']['name'] ?? ''));
                        if ($taskName !== '' && strpos($taskName, 'text') === false && strpos($taskName, 'chat') === false) {
                            continue;
                        }
                        $id = trim((string) $m['name']);
                        if ($id !== '') {
                            $models[$id] = ['id' => $id, 'label' => $id];
                        }
                    }
                }
            } else {
                $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('openai'), '/');
                $models = self::fetchOpenAiModels($base, $apiKey);
            }

            $list = array_values($models);
            usort($list, static function (array $a, array $b): int {
                return strcmp($a['id'], $b['id']);
            });
            return ['ok' => true, 'models' => $list];
        } catch (Throwable $e) {
            return ['ok' => false, 'msg' => '获取模型列表失败：' . $e->getMessage()];
        }
    }

    private static function fetchOpenAiModels(string $base, string $apiKey): array
    {
        $root = preg_replace('#/chat/completions$#i', '', rtrim($base, '/'));
        $url = preg_match('#/models$#i', $root) ? $root : ($root . '/models');
        $resp = self::getJson($url, ['Authorization' => 'Bearer ' . $apiKey], 20);
        $data = self::decodeJsonResponse($resp, 'OpenAI 兼容接口');
        $rows = isset($data['data']) && is_array($data['data'])
            ? $data['data']
            : (($data && array_keys($data) === range(0, count($data) - 1)) ? $data : []);
        $out = [];
        foreach ($rows as $m) {
            if (is_string($m) && trim($m) !== '') {
                $id = trim($m);
                $out[$id] = ['id' => $id, 'label' => $id];
            } elseif (is_array($m) && !empty($m['id'])) {
                $id = trim((string) $m['id']);
                if ($id !== '') {
                    $out[$id] = ['id' => $id, 'label' => $id];
                }
            }
        }
        return $out;
    }

    /** 后台连通性测试 */
    public static function test(array $cfg): array
    {
        try {
            $reply = self::complete(
                'You are a connectivity test assistant. Reply briefly in plain text.',
                '请仅回复：连接正常',
                $cfg,
                0.1,
                25
            );
            $preview = mb_substr(trim($reply), 0, 60, 'UTF-8');
            return [
                'ok'    => true,
                'msg'   => '连通成功（' . (self::PROVIDERS[$cfg['provider']] ?? $cfg['provider']) . ' · ' . $cfg['model'] . '）' . ($preview !== '' ? '：' . $preview : ''),
                'model' => $cfg['model'],
                'reply' => $preview,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'msg' => '连通测试失败：' . $e->getMessage()];
        }
    }

    /**
     * 写文章页 AI 辅助四合一（拟纲续写 / 润色改写 / 整理排版 / 提要摘签）
     *
     * @param string $task  write | revise | format | excerpt_tags（兼容旧名 polish / rewrite）
     * @param array  $input title, content, selection, before, after, submode, instruction, site_tags
     */
    public static function assist(string $task, array $input, ?array $cfg = null): array
    {
        $cfg = $cfg ?? self::fromSettings();
        if (!$cfg['enabled']) {
            throw new RuntimeException('请先在「系统设置 → 基础设置 → AI 写作助手」中启用并配置接口');
        }

        // 兼容旧任务名：polish/rewrite 统一收敛到 revise
        if ($task === 'polish') {
            $task = 'revise';
            $input['submode'] = $input['submode'] ?? 'full';
        } elseif ($task === 'rewrite') {
            $task = 'revise';
            $input['submode'] = $input['submode'] ?? 'selection';
        }

        $spec = self::buildAssistSpec($task, $input);
        $raw = self::complete($spec['sys'], $spec['usr'], $cfg, $spec['temp']);

        if (!empty($spec['json_meta'])) {
            $meta = self::parseExcerptAndTags($raw);
            $meta['task'] = $task;
            $meta['site_tags'] = $spec['site_tags'] ?? [];
            return $meta;
        }

        $text = self::stripOuterMarkdownFence($raw);
        $out = ['task' => $task, 'text' => $text];

        if (!empty($spec['tokens'])) {
            $restored = self::restoreMarkdownTokens($text, $spec['tokens']);
            $out['text'] = $restored['text'];
            $out['protected_total'] = $restored['protected_total'];
            $out['missing_count'] = $restored['missing_count'];
            if ($restored['missing_count'] > 0) {
                $out['warning'] = '检测到 AI 返回中丢失了 ' . $restored['missing_count'] . ' 处原稿图片/链接或代码块，请对照原文检查后手动补回。';
            }
        }
        return $out;
    }

    /** 配置表驱动组装四类任务 Prompt 与媒介占位保护 */
    private static function buildAssistSpec(string $task, array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $content = self::clipText((string) ($input['content'] ?? ''), self::MAX_INPUT_CHARS);
        $selection = self::clipText((string) ($input['selection'] ?? ''), 8000);
        $before = self::clipText((string) ($input['before'] ?? ''), 1500, true);
        $after = self::clipText((string) ($input['after'] ?? ''), 600, false);
        $submode = trim((string) ($input['submode'] ?? ''));
        $instruction = trim((string) ($input['instruction'] ?? ''));

        $essayStyle = "你是个人中文日常博客作者的案头笔友。文风必须平实克制、真诚自然、有生活细节与留白感；"
            . "严禁使用「总而言之」「不仅如此」「值得一提的是」「在这个快节奏的时代」「让我们一起」「仿佛一幅画卷」等翻译腔、升华鸡汤与空洞排比，不要喊口号或堆砌形容词。";

        switch ($task) {
            case 'write':
                if (!in_array($submode, ['outline', 'continue', 'expand'], true)) {
                    $submode = trim($content) === '' ? 'outline' : 'continue';
                }
                if ($submode === 'outline') {
                    if ($title === '' && $instruction === '' && trim($content) === '') {
                        throw new RuntimeException('请先填写文章标题，或在补充指令中写明想写的主题灵感');
                    }
                    $sys = $essayStyle . "\n请根据标题与思路为作者拟定简洁实用的博客写作提纲：\n"
                        . "1. 使用 3 到 5 个 ## 二级小标题，每节附 2–3 条简短要点（每条不超过 20 字）；\n"
                        . "2. 贴合个人随笔/札记结构，不写假大空的引言与总结口号，直接输出纯 Markdown 提纲。";
                    $usr = ($title !== '' ? "文章标题：{$title}\n" : '')
                        . ($instruction !== '' ? "写作灵感/方向：{$instruction}\n" : '')
                        . (trim($content) !== '' ? "\n[已有笔记/草稿参考]\n" . self::clipText($content, 4000) : '');
                    return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.6];
                }

                if ($submode === 'expand') {
                    $basis = trim($selection) !== '' ? $selection : $content;
                    if (trim($basis) === '' && $title === '' && $instruction === '') {
                        throw new RuntimeException('请先写入提纲要点或在正文选中要扩写的条目');
                    }
                    $tokens = [];
                    $safeBasis = self::protectMarkdownTokens($basis, $tokens);
                    $sys = $essayStyle . "\n请将给出的提纲或简短要点扩写成自然连贯的个人随笔正文：\n"
                        . "1. 保持第一人称日常记述口吻，紧扣既有要点展开细节，不虚构夸张情节；\n"
                        . "2. 原文中所有形如 [[SY_TOKEN_N]] 的系统占位符（尤其是英文半角方括号）必须原样保留，严禁修改或转为全角括号【】；直接输出扩写后的纯 Markdown 正文。";
                    $usr = ($title !== '' ? "文章标题：{$title}\n" : '')
                        . ($instruction !== '' ? "扩写要求：{$instruction}\n" : '')
                        . "\n[待扩写提纲/片段]\n" . $safeBasis;
                    return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.6, 'tokens' => $tokens];
                }

                // continue：光标处续写
                if (trim($before) === '' && trim($content) === '' && $title === '' && $instruction === '') {
                    throw new RuntimeException('请先写几句上文或填写标题，再在光标处续写');
                }
                if (trim($before) === '' && trim($content) !== '') {
                    $before = self::clipText($content, 1500, true);
                }
                $sys = $essayStyle . "\n请紧接[上文参考]在光标处自然续写 1 到 3 段（约 200–400 字）：\n"
                    . "1. 无缝延续作者当前人称、时态与叙事节奏，如有[下文参考]则做好自然过渡；\n"
                    . "2. 只输出新续写的这一段内容，严禁重复上文或改写全文，不要附带任何解释。";
                $usr = ($title !== '' ? "文章标题：{$title}\n" : '')
                    . ($instruction !== '' ? "续写方向：{$instruction}\n" : '')
                    . ($before !== '' ? "\n[上文参考]\n{$before}\n" : '')
                    . ($after !== '' ? "\n[下文参考]\n{$after}\n" : '');
                return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.65];

            case 'revise':
                $isPartial = ($submode === 'selection' || $submode === 'paragraph') && trim($selection) !== '';
                $target = $isPartial ? $selection : $content;
                if (trim($target) === '') {
                    throw new RuntimeException('请先撰写一些正文或选中需要改写的段落');
                }
                $tokens = [];
                $safeTarget = self::protectMarkdownTokens($target, $tokens);
                $sys = $essayStyle . "\n请对用户指定的正文片段或文章进行纠错、精简与润色：\n"
                    . "1. 保持作者原本口吻、人格视角与事实细节，修正错别字与不当标点；\n"
                    . "2. 原文中所有形如 [[SY_TOKEN_N]] 的系统占位符（尤其是英文半角双层方括号）必须原样保留位置与编号，严禁修改、删去或转为全角括号【】；\n"
                    . ($isPartial
                        ? "3. 仅输出修改后的[待改写内容]本身，不要重复上下文，不要附带修改说明。"
                        : "3. 直接输出修改后的完整纯 Markdown 正文，不要附带说明或清单。");
                $req = $instruction !== '' ? $instruction : '修正错别字与不当标点，润色文辞使其更自然凝练';
                if ($isPartial) {
                    $ctxBefore = self::clipText((string) ($input['before'] ?? ''), 1200, true);
                    $ctxAfter = self::clipText((string) ($input['after'] ?? ''), 1200, false);
                    $usr = ($title !== '' ? "文章标题：{$title}\n" : '')
                        . "修改要求：{$req}\n"
                        . ($ctxBefore !== '' ? "\n[上文参考]\n{$ctxBefore}\n" : '')
                        . "\n[待改写内容]\n{$safeTarget}\n"
                        . ($ctxAfter !== '' ? "\n[下文参考]\n{$ctxAfter}\n" : '');
                } else {
                    $usr = ($title !== '' ? "文章标题：{$title}\n" : '')
                        . "修改要求：{$req}\n\n原文如下：\n{$safeTarget}";
                }
                return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.45, 'tokens' => $tokens];

            case 'format':
                if (trim($content) === '') {
                    throw new RuntimeException('请先撰写一些正文再进行整理排版');
                }
                $tokens = [];
                $safeContent = self::protectMarkdownTokens($content, $tokens);
                $sys = "你是严谨的中文博客 Markdown 排版助手。请整理用户文章的 Markdown 格式：\n"
                    . "1. 梳理合理的二级/三级小标题（仅使用 ## / ###，勿用 #）、段落空行、列表与引用块 > 层级及规范中文标点与中英文间距；\n"
                    . "2. 严禁删改原意、严禁虚构内容；\n"
                    . "3. 原文中所有形如 [[SY_TOKEN_N]] 的系统占位符为受保护的代码/图片/链接，必须原样保留位置、英文半角方括号 [[ 和 ]] 及编号，严禁转为全角括号【】或删改；\n"
                    . "4. 直接输出整理后的纯 Markdown 全文，不要包裹在额外代码块里，也不要附带开场白或解释。";
                $usr = ($title !== '' ? "文章标题：{$title}\n\n" : '')
                    . ($instruction !== '' ? "补充排版要求：{$instruction}\n\n" : '')
                    . "原文如下：\n" . $safeContent;
                return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.25, 'tokens' => $tokens];

            case 'excerpt_tags':
                if (trim($content) === '' && $title === '') {
                    throw new RuntimeException('请先填写标题或正文，再生成摘要与标签');
                }
                $siteTags = [];
                foreach ((array) ($input['site_tags'] ?? []) as $st) {
                    $st = trim((string) $st);
                    if ($st !== '') {
                        $siteTags[] = $st;
                    }
                }
                $siteTags = array_values(array_unique(array_slice($siteTags, 0, 40)));
                $sys = "你是个人博客编目助手。请根据文章标题与正文提炼一句平实凝练的摘要和 3 到 5 个核心标签。\n"
                    . "1. 摘要控制在 60–120 字，直述文章核心内容，不用「本文讲述了」「作者探讨了」等第三人称套话，不带引号或 Markdown 符号；\n"
                    . "2. 若下文提供了「站内已有常用标签」，请优先从中挑选语义契合的标签（避免制造同义碎片词），确实没有合适标签时再补充 1–2 个新词；\n"
                    . "3. 严格只返回一个合法 JSON 对象：{\"excerpt\":\"...\",\"tags\":[\"标签1\",\"标签2\"]}";
                $usr = ($title !== '' ? "标题：{$title}\n\n" : '')
                    . ($siteTags ? "站内已有常用标签（请优先复用）：" . implode('、', $siteTags) . "\n\n" : '')
                    . "正文：\n" . self::clipText($content, 10000);
                return ['sys' => $sys, 'usr' => $usr, 'temp' => 0.3, 'json_meta' => true, 'site_tags' => $siteTags];

            default:
                throw new RuntimeException('未知的 AI 操作类型');
        }
    }

    /**
     * 程序级抽离并保护 Markdown 中的代码块、行内代码、图片、链接与 HTML 媒体标签
     * 抽取顺序：fenced 代码块 → 行内代码 → HTML 媒体标签 → Markdown 图片/链接
     */
    public static function protectMarkdownTokens(string $text, array &$tokens): string
    {
        $tokens = [];
        $push = static function (string $raw) use (&$tokens): string {
            $id = count($tokens);
            $tokens[$id] = $raw;
            return "[[SY_TOKEN_{$id}]]";
        };

        // 1. fenced 代码块（``` / ~~~）
        $text = (string) preg_replace_callback(
            '/(?m)^[ \t]*(`{3,}|~{3,})[^\r\n]*\r?\n(?:[\s\S]*?\r?\n)?[ \t]*\1[ \t]*$/',
            static function (array $m) use ($push): string {
                return $push($m[0]);
            },
            $text
        );

        // 2. 行内代码（`code` 或 ``code``）
        $text = (string) preg_replace_callback(
            '/(`+)([^\r\n`]+?)\1/',
            static function (array $m) use ($push): string {
                return $push($m[0]);
            },
            $text
        );

        // 3. HTML 媒体标签（<img> / <audio> / <video> / <iframe>）
        $text = (string) preg_replace_callback(
            '/<(?:audio|video|iframe)\b[^>]*>[\s\S]*?<\/(?:audio|video|iframe)>|<img\b[^>]*\/?>/i',
            static function (array $m) use ($push): string {
                return $push($m[0]);
            },
            $text
        );

        // 4. Markdown 图片、图片链接 [![alt](img)](href) 与普通/下载链接 [text](url)
        $text = (string) preg_replace_callback(
            '/!\[[^\r\n\]]*\]\((?:[^()\r\n]|\([^)\r\n]*\))+\)|\[(?:!\[[^\r\n\]]*\]\((?:[^()\r\n]|\([^)\r\n]*\))+\)|[^\r\n\[\]])+\]\((?:[^()\r\n]|\([^)\r\n]*\))+\)/',
            static function (array $m) use ($push): string {
                return $push($m[0]);
            },
            $text
        );

        return $text;
    }

    /**
     * 还原受保护的 Markdown 占位符并检测完整性（兼容模型误将 [[...]] 转为全角【】或单括号的情况）
     *
     * @return array{text: string, protected_total: int, missing_count: int, missing_tokens: array}
     */
    public static function restoreMarkdownTokens(string $text, array $tokens): array
    {
        if (!$tokens) {
            return ['text' => $text, 'protected_total' => 0, 'missing_count' => 0, 'missing_tokens' => []];
        }
        $seen = [];
        $restored = (string) preg_replace_callback(
            '/[\[【［]{1,2}\s*SY_TOKEN_(\d+)\s*[\]】］]{1,2}/u',
            static function (array $m) use ($tokens, &$seen): string {
                $id = (int) $m[1];
                if (array_key_exists($id, $tokens)) {
                    $seen[$id] = true;
                    return $tokens[$id];
                }
                return $m[0];
            },
            $text
        );

        $missing = [];
        foreach ($tokens as $id => $orig) {
            if (empty($seen[$id])) {
                $missing[] = $orig;
            }
        }
        return [
            'text'            => $restored,
            'protected_total' => count($tokens),
            'missing_count'   => count($missing),
            'missing_tokens'  => $missing,
        ];
    }

    /** 底层统一模型调用 */
    public static function complete(string $systemPrompt, string $userPrompt, array $cfg, float $temperature = 0.4, int $timeout = self::TIMEOUT): string
    {
        if (trim((string) ($cfg['api_key'] ?? '')) === '') {
            throw new RuntimeException('尚未配置 AI API Key');
        }
        $provider = (string) ($cfg['provider'] ?? 'gemini');
        $baseErr = self::validateBaseUrl((string) ($cfg['base_url'] ?? ''));
        if ($baseErr !== null) {
            throw new RuntimeException($baseErr);
        }

        if ($provider === 'gemini') {
            return self::callGemini($systemPrompt, $userPrompt, $cfg, $temperature, $timeout);
        }
        if ($provider === 'cloudflare') {
            return self::callCloudflare($systemPrompt, $userPrompt, $cfg, $temperature, $timeout);
        }
        return self::callOpenAiCompat($systemPrompt, $userPrompt, $cfg, $temperature, $timeout);
    }

    private static function callGemini(string $sys, string $usr, array $cfg, float $temp, int $timeout): string
    {
        $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('gemini'), '/');
        $model = trim((string) $cfg['model']) ?: self::defaultModel('gemini');
        if (preg_match('#:generateContent$#i', $base)) {
            $url = $base;
        } elseif (preg_match('#/v1(beta)?$#i', $base)) {
            $url = $base . '/models/' . rawurlencode($model) . ':generateContent';
        } else {
            $url = $base . '/v1beta/models/' . rawurlencode($model) . ':generateContent';
        }

        $payload = json_encode([
            'systemInstruction' => ['parts' => [['text' => $sys]]],
            'contents'          => [['role' => 'user', 'parts' => [['text' => $usr]]]],
            'generationConfig'  => ['temperature' => $temp],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $resp = self::postJson($url, [
            'Content-Type'   => 'application/json',
            'x-goog-api-key' => $cfg['api_key'],
        ], $payload, $timeout);

        $data = self::decodeJsonResponse($resp, 'Gemini');
        $parts = $data['candidates'][0]['content']['parts'] ?? null;
        if (!is_array($parts)) {
            $reason = (string) ($data['candidates'][0]['finishReason'] ?? $data['promptFeedback']['blockReason'] ?? '');
            if ($reason !== '') {
                throw new RuntimeException('Gemini 未返回文本内容（状态：' . $reason . '）');
            }
            throw new RuntimeException('Gemini 返回数据缺少有效文本内容');
        }
        $out = '';
        foreach ($parts as $p) {
            if (!empty($p['thought'])) {
                continue;
            }
            if (isset($p['text']) && is_string($p['text'])) {
                $out .= $p['text'];
            }
        }
        $out = trim($out);
        if ($out === '') {
            throw new RuntimeException('Gemini 返回内容为空');
        }
        return $out;
    }

    private static function callCloudflare(string $sys, string $usr, array $cfg, float $temp, int $timeout): string
    {
        $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('cloudflare'), '/');
        $model = trim((string) $cfg['model']) ?: self::defaultModel('cloudflare');

        // 支持用户填写 Cloudflare /ai/v1 OpenAI 兼容网关地址
        if (preg_match('#/v1(/chat/completions)?$#i', $base) || strpos($base, '/v1/') !== false) {
            return self::callOpenAiCompat($sys, $usr, [
                'base_url' => $base,
                'model'    => $model,
                'api_key'  => $cfg['api_key'],
            ], $temp, $timeout);
        }

        $acc = trim((string) ($cfg['account_id'] ?? ''));
        if ($acc === '') {
            throw new RuntimeException('使用 Cloudflare Workers AI 原生接口需要填写 Account ID');
        }
        $modelPath = implode('/', array_map('rawurlencode', explode('/', ltrim($model, '/'))));
        if (strpos($base, '/ai/run') !== false) {
            $url = preg_match('#/ai/run$#', $base) ? ($base . '/' . $modelPath) : $base;
        } else {
            $url = $base . '/accounts/' . rawurlencode($acc) . '/ai/run/' . $modelPath;
        }

        $payload = json_encode([
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => $usr],
            ],
            'temperature' => $temp,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $resp = self::postJson($url, [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $cfg['api_key'],
        ], $payload, $timeout);

        $data = self::decodeJsonResponse($resp, 'Cloudflare Workers AI');
        if (isset($data['result']['response']) && is_string($data['result']['response'])) {
            $txt = trim($data['result']['response']);
            if ($txt !== '') {
                return $txt;
            }
        }
        if (isset($data['choices'][0]['message']['content'])) {
            $txt = trim((string) $data['choices'][0]['message']['content']);
            if ($txt !== '') {
                return $txt;
            }
        }
        throw new RuntimeException('Cloudflare Workers AI 返回格式异常或内容为空');
    }

    private static function callOpenAiCompat(string $sys, string $usr, array $cfg, float $temp, int $timeout): string
    {
        $base = rtrim($cfg['base_url'] !== '' ? $cfg['base_url'] : self::defaultBaseUrl('openai'), '/');
        $model = trim((string) $cfg['model']) ?: self::defaultModel('openai');
        $url = preg_match('#/chat/completions$#i', $base) ? $base : ($base . '/chat/completions');

        $payload = json_encode([
            'model'    => $model,
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => $usr],
            ],
            'temperature' => $temp,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $resp = self::postJson($url, [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $cfg['api_key'],
        ], $payload, $timeout);

        $data = self::decodeJsonResponse($resp, 'OpenAI 兼容接口');
        $content = $data['choices'][0]['message']['content'] ?? null;
        if (is_array($content)) {
            $buf = '';
            foreach ($content as $part) {
                if (is_array($part) && isset($part['text'])) {
                    $buf .= (string) $part['text'];
                }
            }
            $content = $buf;
        }
        $txt = trim((string) $content);
        if ($txt === '') {
            throw new RuntimeException('接口未返回有效回复文本');
        }
        return $txt;
    }

    private static function decodeJsonResponse(array $resp, string $providerName): array
    {
        $status = (int) ($resp['status'] ?? 0);
        $raw = (string) ($resp['body'] ?? '');
        $data = json_decode($raw, true);
        if ($status < 200 || $status >= 300) {
            $errMsg = '';
            if (is_array($data)) {
                if (!empty($data['error']['message'])) {
                    $errMsg = (string) $data['error']['message'];
                } elseif (!empty($data['errors'][0]['message'])) {
                    $errMsg = (string) $data['errors'][0]['message'];
                } elseif (!empty($data['message'])) {
                    $errMsg = (string) $data['message'];
                }
            }
            if ($errMsg === '' && $raw !== '') {
                $errMsg = trim(mb_substr(strip_tags($raw), 0, 140, 'UTF-8'));
            }
            throw new RuntimeException("{$providerName} 返回 HTTP {$status}" . ($errMsg !== '' ? '：' . $errMsg : ''));
        }
        if (!is_array($data)) {
            throw new RuntimeException("{$providerName} 返回非 JSON 响应");
        }
        if (isset($data['success']) && $data['success'] === false && !empty($data['errors'][0]['message'])) {
            throw new RuntimeException("{$providerName} 报错：" . (string) $data['errors'][0]['message']);
        }
        return $data;
    }

    /** 仅剥离模型意外将整篇回答包在 ```markdown ... ``` 最外层的情况 */
    private static function stripOuterMarkdownFence(string $text): string
    {
        $trimmed = trim($text);
        if (preg_match('/^```(?:markdown|md|text)?\s*\r?\n([\s\S]*?)\r?\n```\s*$/i', $trimmed, $m)) {
            // 仅当内部不再含未闭合围栏时剥离，避免误伤文章末尾代码块
            if (substr_count($m[1], '```') % 2 === 0) {
                return trim($m[1]);
            }
        }
        return $trimmed;
    }

    /** 解析 JSON 摘要与标签（兼容包裹代码块或文本混合输出） */
    private static function parseExcerptAndTags(string $raw): array
    {
        $clean = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $clean, $m)) {
            $clean = trim($m[1]);
        }
        $decoded = json_decode($clean, true);
        if (!is_array($decoded) && preg_match('/\{[\s\S]*\}/', $clean, $jm)) {
            $decoded = json_decode($jm[0], true);
        }
        $excerpt = '';
        $tagsRaw = '';
        if (is_array($decoded)) {
            $excerpt = trim((string) ($decoded['excerpt'] ?? $decoded['summary'] ?? ''));
            $t = $decoded['tags'] ?? '';
            if (is_array($t)) {
                $tagsRaw = implode(',', array_map('strval', $t));
            } else {
                $tagsRaw = (string) $t;
            }
        } else {
            // 文本兜底
            if (preg_match('/摘要[：:]\s*(.+)/u', $clean, $em)) {
                $excerpt = trim($em[1]);
            } else {
                $excerpt = trim(strip_tags($clean));
            }
            if (preg_match('/标签[：:]\s*(.+)/u', $clean, $tm)) {
                $tagsRaw = trim($tm[1]);
            }
        }
        $excerpt = preg_replace('/\s+/u', ' ', $excerpt);
        if (mb_strlen($excerpt, 'UTF-8') > 200) {
            $excerpt = rtrim(mb_substr($excerpt, 0, 197, 'UTF-8')) . '…';
        }
        return [
            'excerpt' => (string) $excerpt,
            'tags'    => Post::normalizeTags($tagsRaw),
        ];
    }

    private static function clipText(string $text, int $maxChars, bool $fromEnd = false): string
    {
        $text = trim($text);
        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }
        if ($fromEnd) {
            return '…' . mb_substr($text, -$maxChars, null, 'UTF-8');
        }
        return mb_substr($text, 0, $maxChars, 'UTF-8') . "\n…";
    }
}
