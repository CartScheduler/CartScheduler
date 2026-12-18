<?php

namespace App\Mail;

use Illuminate\Support\HtmlString;

/**
 * Text typed by a user, such as their name, made safe to put in a Markdown email.
 *
 * Blade's escaping only covers HTML, so CommonMark would still turn `[click](http://evil.test)` into a link, or
 * `![x](http://evil.test/x.png)` into an image. Markdown's characters are written as HTML entities, which CommonMark
 * shows as the plain characters, in text, link destinations and HTML blocks alike.
 */
final class MarkdownText
{
    /**
     * HTML's special characters, as `e()` writes them, and Markdown's. Applied in one pass, so no entity's own `&` or
     * `#` is escaped again.
     */
    private const ENTITIES = [
        '&' => '&amp;',
        '<' => '&lt;',
        '>' => '&gt;',
        '"' => '&quot;',
        "'" => '&#039;',
        '\\' => '&#92;',
        '`' => '&#96;',
        '*' => '&#42;',
        '_' => '&#95;',
        '[' => '&#91;',
        ']' => '&#93;',
        '(' => '&#40;',
        ')' => '&#41;',
        '!' => '&#33;',
        '#' => '&#35;',
        '~' => '&#126;',
        '|' => '&#124;',
        '{' => '&#123;',
        '}' => '&#125;',
    ];

    /**
     * HTML-escaped, then Markdown-escaped, ready to print with `{{ }}` in a Markdown mailable.
     */
    public static function escape(?string $text): HtmlString
    {
        return new HtmlString(self::escapeToString($text));
    }

    public static function escapeToString(?string $text): string
    {
        return strtr(mb_scrub((string) $text, 'UTF-8'), self::ENTITIES);
    }
}
