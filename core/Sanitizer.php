<?php
/**
 * HTML 白名单过滤（Markdown 输出与历史文章都会经过这里）
 * 只保留安全的标签和属性，去掉脚本、事件属性、危险链接
 */
final class Sanitizer
{
    const TAGS = [
        'p' => [], 'br' => [], 'hr' => [], 'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'del' => [], 'sub' => [], 'sup' => [],
        'blockquote' => [], 'pre' => [], 'code' => ['class'], 'ul' => ['class'], 'ol' => [], 'li' => ['class'],
        'a' => ['href', 'title', 'target', 'rel'], 'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['class'], 'td' => ['class'],
        'figure' => [], 'figcaption' => ['class'], 'span' => ['class'], 'div' => ['class'],
    ];
    /** 允许的 class（原稿正文样式用到的） */
    const CLASSES = ['image-caption', 'language-', 'task-list', 'task-item', 'task-done', 'task-box', 'text-left', 'text-center', 'text-right'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        if (!class_exists('DOMDocument')) {
            return self::fallback($html);
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="sy-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('sy-root');
        if (!$root) {
            return self::fallback($html);
        }
        self::walk($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $c) {
            $children[] = $c;
        }
        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!($child instanceof DOMElement)) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'link', 'meta', 'base'], true)) {
                $node->removeChild($child);
                continue;
            }
            if (!array_key_exists($tag, self::TAGS)) {
                // 未知标签：保留文字，去掉标签
                self::walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $allowed = self::TAGS[$tag];
            $attrs = [];
            foreach ($child->attributes as $a) {
                $attrs[] = $a->nodeName;
            }
            foreach ($attrs as $name) {
                $lname = strtolower($name);
                $value = $child->getAttribute($name);
                if (!in_array($lname, $allowed, true)) {
                    $child->removeAttribute($name);
                    continue;
                }
                if (in_array($lname, ['href', 'src'], true)) {
                    $safe = Markdown::safeUrl($value);
                    if ($safe === '') {
                        $child->removeAttribute($name);
                    } elseif ($safe !== $value) {
                        $child->setAttribute($name, $safe);
                    }
                }
                if ($lname === 'class') {
                    $keep = array_filter(preg_split('/\s+/', $value), function ($c) {
                        foreach (self::CLASSES as $ok) {
                            if ($c === $ok || (substr($ok, -1) === '-' && strpos($c, $ok) === 0)) {
                                return true;
                            }
                        }
                        return false;
                    });
                    if ($keep) {
                        $child->setAttribute('class', implode(' ', $keep));
                    } else {
                        $child->removeAttribute('class');
                    }
                }
            }
            if ($tag === 'a') {
                $href = $child->getAttribute('href');
                if (preg_match('#^(https?:)?//#i', $href)) {
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener nofollow');
                }
            }
            if ($tag === 'img' && !$child->hasAttribute('loading')) {
                $child->setAttribute('loading', 'lazy');
            }
            self::walk($child);
        }
    }

    /** 没有 DOM 扩展时的退路：只留基本标签，并去掉全部属性（图片、链接会丢失属性） */
    private static function fallback(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed)[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<p><br><hr><h1><h2><h3><h4><h5><h6><strong><b><em><i><u><s><del><blockquote><pre><code><ul><ol><li>');
        return preg_replace('#<(\w+)\s[^>]*>#', '<$1>', $html);
    }
}
