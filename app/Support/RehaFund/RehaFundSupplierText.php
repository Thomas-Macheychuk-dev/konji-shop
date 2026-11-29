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

    public static function withoutSupplierContactParagraphs(string $html): string
    {
        $html = preg_replace_callback(
            '#<p\b[^>]*>((?:(?!</p>).)*)</p>#isu',
            fn (array $match): string => self::isSupplierContactText(self::plainText($match[1])) ? '' : $match[0],
            $html
        ) ?? $html;

        return preg_replace('#<p>\s*(?:&nbsp;|\x{00a0})?\s*</p>#iu', '', $html) ?? $html;
    }

    public static function isSupplierContactText(string $text): bool
    {
        if (preg_match('/^Podmiot\s+prowadz\p{L}*\s+reklam\p{L}*\b/iu', $text) === 1) {
            return true;
        }

        return preg_match('/^(?:Producent|Wytw\p{L}rca|Dystrybutor|Importer)\s*:/iu', $text) === 1
            && preg_match('/Reha\s*Fund|Staniewicka/iu', $text) === 1;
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
