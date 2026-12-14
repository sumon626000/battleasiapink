<?php

namespace App\Support\M17;

/**
 * Module 17 — small, safe markdown renderer for CMS content.
 * Escapes everything first, then whitelists: # / ## / ### headings, paragraphs, - / 1. lists, > quotes, **bold**, *italic*,
 * `code`, [links](internal path or https://), horizontal rule (---). No raw HTML, no images inline (use the image field).
 */
class Markdown
{
    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^/(?!/)[A-Za-z0-9/_\-.?=&%\#~]*$#', $url)) {
            return $url;
        }
        if (preg_match('#^https://[^\s<>"\']+$#i', $url)) {
            return $url;
        }
        if (preg_match('#^mailto:[^\s<>"\']+@[^\s<>"\']+$#i', $url)) {
            return $url;
        }

        return null;
    }

    private static function inline(string $s): string
    {
        $s = htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
        $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<![*\w])\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $s);

        return preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $url = self::safeUrl(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (! $url) {
                return $m[1];
            }
            $ext = str_starts_with($url, 'https://') ? ' target="_blank" rel="noopener noreferrer"' : '';

            return '<a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"'.$ext.'>'.$m[1].'</a>';
        }, $s);
    }

    public static function render(?string $md): string
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) $md);
        $out = [];
        $para = [];
        $list = null; // 'ul' | 'ol'
        $flushPara = function () use (&$para, &$out) {
            if ($para) {
                $out[] = '<p>'.implode('<br>', array_map([self::class, 'inline'], $para)).'</p>';
                $para = [];
            }
        };
        $closeList = function () use (&$list, &$out) {
            if ($list) {
                $out[] = "</{$list}>";
                $list = null;
            }
        };
        foreach ($lines as $line) {
            $t = rtrim($line);
            if (trim($t) === '') {
                $flushPara();
                $closeList();

                continue;
            }
            if (preg_match('/^(#{1,3})\s+(.+)$/', $t, $m)) {
                $flushPara();
                $closeList();
                $lvl = strlen($m[1]) + 1; // # -> h2 (page h1 is the title)
                $out[] = "<h{$lvl}>".self::inline($m[2])."</h{$lvl}>";

                continue;
            }
            if (preg_match('/^\s*---+\s*$/', $t)) {
                $flushPara();
                $closeList();
                $out[] = '<hr>';

                continue;
            }
            if (preg_match('/^\s*[-*]\s+(.+)$/', $t, $m) || preg_match('/^\s*\d+[.)]\s+(.+)$/', $t, $m2)) {
                $flushPara();
                $type = isset($m[1]) && preg_match('/^\s*[-*]\s+/', $t) ? 'ul' : 'ol';
                $text = $type === 'ul' ? $m[1] : $m2[1];
                if ($list !== $type) {
                    $closeList();
                    $out[] = "<{$type}>";
                    $list = $type;
                }
                $out[] = '<li>'.self::inline($text).'</li>';

                continue;
            }
            if (preg_match('/^>\s?(.*)$/', $t, $m)) {
                $flushPara();
                $closeList();
                $out[] = '<blockquote>'.self::inline($m[1]).'</blockquote>';

                continue;
            }
            $closeList();
            $para[] = $t;
        }
        $flushPara();
        $closeList();

        return implode("\n", $out);
    }

    /** Plain text (for meta descriptions, search text, snapshots). */
    public static function plain(?string $md, int $max = 0): string
    {
        $s = (string) $md;
        $s = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $s);
        $s = preg_replace('/[#>*`_]+/', '', $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s));

        return $max > 0 && mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)).'…' : $s;
    }
}
