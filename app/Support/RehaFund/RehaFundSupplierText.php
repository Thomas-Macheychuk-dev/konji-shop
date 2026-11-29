<?php

declare(strict_types=1);

namespace App\Support\RehaFund;

/**
 * RehaFund appends its own address to most descriptions ("Producent: Reha Fund
 * sp. z o. o., ul. Staniewicka 14…", "Podmiot prowadzący reklamę: Reha Fund…").
 * That block describes the supplier, not the product, and would name RehaFund
 * as the advertiser on our shop. A "Producent:" line naming another
 * manufacturer is product information and stays. Shared by the scraper and
 * `rehafund:repair-descriptions`.
 */
final class RehaFundSupplierText
{
    /** Removes the "Opis towaru" tab-label heading at the start of a description block. */
    public static function withoutTabLabelHeading(string $html): string
    {
        return preg_replace('#^\s*<h[1-6]\b[^>]*>\s*Opis\s+towaru\s*</h[1-6]>\s*#isu', '', $html) ?? $html;
    }

    /**
     * Supplier label naming RehaFund ("Importer: Reha Fund…", "<strong>Dystrybutor:</strong> Reha Fund…")
     * or the advertiser line, as it appears inside a paragraph's HTML.
     */
    private const SUPPLIER_LABEL_HTML = '(?:<strong>\s*)?(?:(?:Producent|Wytw\p{L}rca|Dystrybutor|Importer)\s*:?\s*(?:</strong>)?\s*:?\s*Reha\s*Fund|Podmiot\s+prowadz\p{L}*\s+reklam)';

    /**
     * @param  list<string>|null  $removed  plain text of every removed part, for previews
     */
    public static function withoutSupplierContactParagraphs(string $html, ?array &$removed = null): string
    {
        $removed = [];

        $html = preg_replace_callback(
            '#<p\b[^>]*>((?:(?!</p>).)*)</p>#isu',
            function (array $match) use (&$removed): string {
                $text = self::plainText($match[1]);

                if (self::isSupplierContactText($text)) {
                    $removed[] = $text;

                    return '';
                }

                // A paragraph can start with the real manufacturer and only then name
                // RehaFund ("Producent: Yuwell … Importer: Reha Fund …"): keep the start.
                if (preg_match('#(?:\s|<br\s*/?>|&nbsp;)*'.self::SUPPLIER_LABEL_HTML.'#isu', $match[1], $label, PREG_OFFSET_CAPTURE) !== 1) {
                    return $match[0];
                }

                $removed[] = self::plainText(substr($match[1], $label[0][1]));

                return str_replace($match[1], rtrim(substr($match[1], 0, $label[0][1])), $match[0]);
            },
            $html
        ) ?? $html;

        return preg_replace('#<p>\s*(?:&nbsp;|\x{00a0})?\s*</p>#iu', '', $html) ?? $html;
    }

    /** Text that is only the RehaFund supplier / advertiser block. */
    public static function isSupplierContactText(string $text): bool
    {
        if (preg_match('/^Podmiot\s+prowadz\p{L}*\s+reklam\p{L}*\b/iu', $text) === 1) {
            return true;
        }

        return preg_match('/^(?:Producent|Wytw\p{L}rca|Dystrybutor|Importer)\s*:?\s*Reha\s*Fund/iu', $text) === 1;
    }

    /**
     * Plain text without the supplier block. Meta descriptions repeat that block,
     * and pages without a description fall back to the shop name ("REHA FUND Sp. z o.o.").
     */
    public static function withoutSupplierBoilerplate(string $text): string
    {
        $text = self::normalize($text);
        $text = preg_replace('/\s*(?:Producent|Wytw\p{L}rca|Dystrybutor|Importer)\s*:\s*Reha\s*Fund.*$/isu', '', $text) ?? $text;
        $text = preg_replace('/\s*Podmiot\s+prowadz\p{L}*\s+reklam\p{L}*\b.*$/isu', '', $text) ?? $text;

        if (preg_match('/^Reha\s*Fund\s+sp\.?\s*z\s*o\.?\s*o\.?$/iu', trim($text, " \t\n\r\0\x0B,")) === 1) {
            return '';
        }

        return trim($text);
    }

    /** Plain text of an HTML fragment, with a space kept between blocks. */
    public static function plainText(?string $html): string
    {
        if ($html === null) {
            return '';
        }

        $html = preg_replace('#<br\s*/?>|</(?:p|li|h[1-6]|div|tr|td|th)>#iu', '$0 ', $html) ?? $html;

        return self::normalize(strip_tags($html));
    }

    private static function normalize(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\x{00a0}/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
