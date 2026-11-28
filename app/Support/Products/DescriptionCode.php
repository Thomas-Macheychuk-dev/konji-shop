<?php

declare(strict_types=1);

namespace App\Support\Products;

/**
 * Page code that reaches product texts from supplier shops: <style> and <script> blocks, and stylesheet rules as
 * plain text (".produkty { font-family: …; color: #333; }"), which peruka.pl puts into the meta description it
 * builds from such a page and which we take as the short description.
 */
final class DescriptionCode
{
    private const BLOCKS = '#<(style|script)\b[^>]*>.*?</\1>#isu';

    /**
     * A selector list followed by declarations: ".a, .b > p { color: #333; margin: 0 auto }". Selector parts are
     * classes, ids or tag names, so the words of a sentence before a rule stay.
     */
    private const SELECTOR = '(?:[.#][a-z][\w-]*|(?<![\p{L}\d-])(?:p|div|span|ul|ol|li|h[1-6]|strong|em|table|tr|td|th|img|body|section|article)(?![\p{L}\d-]))(?::[a-z-]+)?';

    private const RULES = '/'.self::SELECTOR.'(?:\s*[,>+~]?\s*'.self::SELECTOR.')*\s*\{(?:\s*[a-z-]+\s*:[^{};<>]+;?)+\s*\}/iu';

    public static function contains(?string $text): bool
    {
        return $text !== null && (preg_match(self::BLOCKS, $text) === 1 || preg_match(self::RULES, $text) === 1);
    }

    /** The text without page code; null when nothing but code and punctuation was left. */
    public static function remove(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = preg_replace(self::BLOCKS, ' ', $text) ?? $text;
        $text = preg_replace(self::RULES, ' ', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        // "… } ." leaves its full stop behind.
        $text = preg_replace('/^[\s.,;:]+/u', '', $text) ?? $text;

        return preg_match('/[\p{L}\d]/u', strip_tags($text)) === 1 ? $text : null;
    }
}
