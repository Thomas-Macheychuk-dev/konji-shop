<?php

declare(strict_types=1);

namespace App\Support\Seo;

use App\Models\Product;
use App\Support\Products\DescriptionCode;
use Illuminate\Support\Str;

/**
 * Builds a product meta description from the product's own description text: whole sentences, no new
 * claims. Used to replace weak imported meta descriptions (empty, very short, supplier breadcrumbs,
 * supplier shop phrasing, scraped page tabs or generic boilerplate).
 */
final class ProductMetaDescription
{
    public const MIN_LENGTH = 70;

    public const MAX_LENGTH = 155;

    /**
     * Supplier shop wording and generic boilerplate removed from both old and new text.
     *
     * @var array<string, string>
     */
    private const SUPPLIER_PHRASES = [
        '/^Sklep\s+\S+\s+oferuje\s+/iu' => '',
        '/\s+w\s+Shop\s+Medi\b/iu' => '',
        '/\s*Sprawdź opis i parametry produktu w Ortezka\.pl\.?/iu' => '',
    ];

    /**
     * Sentences about the page, its photos or its downloads ("Kolor … pokazany jest w kwadracie obok zdjęcia",
     * "CE_Vicky_2024-07-23_pl.pdf") are not product facts.
     */
    private const PAGE_SENTENCE = '/zdjęci|kwadraci|modelk|klikn|poniżej|powyżej|w zakładce|przewiń|na stronie|w (naszym )?sklepie|skontaktuj się|user manual|pobierz|\.(pdf|docx?|xlsx?|zip)\b/iu';

    /**
     * Manufacturer, importer, advertiser and contact blocks ("Producent: …, ul. …, 03-310 Warszawa, www…") are not product descriptions.
     */
    private const CONTACT_SENTENCE = '/\b(producent|wytwórca|dystrybutor|importer|podmiot odpowiedzialny|podmiot prowadzący reklamę)\b\s*:|www\.|https?:|@|e-?mail|\btel\.|\bul\.\s|\b\d{2}-\d{3}\b|\bsp\.\s*z\s*o\.?\s*o|spółka jawna/iu';

    /**
     * Supplier page tabs and widgets scraped along with the description ("Opis Wskazania Dostępne rozmiary …").
     * Phrases such as "dostępne rozmiary" alone also occur in real descriptions, so only the tab labels count.
     */
    private const PAGE_CHROME = '/\bOpis Wskazania\b|Powiązane produkty|Masz jakieś pytania|Detale produktu/iu';

    /**
     * Parameter lists, size-table links, medical-device notices and collection names scraped with the
     * description ("Podatek VAT23,00%Kod EAN…", "Zobacz tabelę rozmiarową", "Kolekcja POWER PIECES"), and
     * a shop's menu scraped instead of it ("O sklepie O firmie Zamówienia…").
     */
    private const PARAMETER_SENTENCE = '/\b(VAT|EAN|SKU|Symbol|Numer katalogowy|Kod produktu|Parametry produktu|Dane produktu|Jednostka miary|Termin realizacji|Dostępność|O sklepie|wyrób medyczny)\b|tabel\p{L}* rozmiar|^Kolekcja\b|^(O firmie|Zamówienia|Warunki dostawy|Formy płatności|Gwarancja i reklamacje|Zwroty|Kontakt)\.?$/iu';

    /**
     * A sentence ends at . ! ? or … followed by a capital or a digit, but not after a Polish abbreviation:
     * "dotyka aż ok. 10% populacji" is one sentence.
     */
    private const SENTENCE_BREAK = '/(?<=[.!?…])(?<!\bok\.)(?<!\bnp\.)(?<!\btzw\.)(?<!\bm\.in\.)(?<!\bca\.)(?<!\bnr\.)(?<!\bdr\.)(?<!\bprof\.)(?<!\bwg\.)(?<!\bmin\.)(?<!\bmax\.)(?<!\broz\.)\s+(?=[\p{Lu}0-9„"])/u';

    /**
     * A list item's trailing comma or colon followed by an added full stop ("łydki,. Niewydolność").
     */
    private const BROKEN_PUNCTUATION = '/\s*[,;:]\s*\./u';

    public static function isWeak(?string $meta): bool
    {
        $plain = self::squish((string) $meta);

        if (mb_strlen($plain) < self::MIN_LENGTH
            // peruka.pl's own meta description of a page with a stylesheet starts ".produkty { font-family: … }".
            || DescriptionCode::contains($plain)
            || preg_match(self::PAGE_CHROME, $plain) === 1
            || preg_match(self::BROKEN_PUNCTUATION, $plain) === 1
            || ShopPromoText::matches($plain)) {
            return true;
        }

        if (self::removeSupplierPhrases($plain) !== $plain) {
            return true;
        }

        // Breadcrumb-like imports ("Vermeiren Sprzęt przeciwodleżynowy Poduszki … VICAIR ACTIVE O2") have no sentence.
        return preg_match('/[.!?…]/u', $plain) !== 1 && mb_strlen($plain) < 120;
    }

    public static function build(?string $descriptionHtml, ?string $shortDescription, string $name): ?string
    {
        // The lenient pass only runs when the strict one finds nothing, so descriptions that already build keep
        // their text: it reads headings too (old-shop copy wrapped whole paragraphs in <h3>), joins list items
        // split mid-sentence at a comma and separates sentences glued together ("regulować.Wersje").
        foreach ([false, true] as $lenient) {
            foreach ([$descriptionHtml, $shortDescription] as $source) {
                if (ShopPromoText::matches($source)) {
                    continue;
                }

                $candidate = self::fromText(self::units((string) $source, $lenient), $name);

                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * A factual meta description from the product's own data, for products whose description has no usable
     * text: "{Name} marki {Brand} – {category}." followed by the short real sentences the description, short
     * description or old meta description do have, and the size range. Nothing is added that the product data
     * does not say. Expects categories.parent, attributeValues.attribute and variants.attributeValues.attribute
     * to be loaded.
     */
    public static function fromProductData(Product $product): ?string
    {
        $name = self::squish((string) $product->name);

        if ($name === '') {
            return null;
        }

        $brand = self::brand($product);
        $category = self::category($product);
        $sentences = self::shortSentences($product, $name);

        // A sentence that starts with the name says more than the name ("Prześcieradło jersey z gumą na materac
        // roz. 60x120 cm"), so it opens the description in its place.
        $opening = $name;

        foreach ($sentences as $index => $sentence) {
            if (str_starts_with(self::normalised($sentence), self::normalised($name))) {
                $opening = rtrim($sentence, '.');
                unset($sentences[$index]);

                break;
            }
        }

        $lead = $opening;

        if ($brand !== null && mb_stripos($name, $brand) === false) {
            $lead .= ' marki '.$brand;
        }

        if ($category !== null && mb_stripos($name, $category) === false) {
            $lead .= ' – '.self::lowerFirst($category);
        }

        $parts = [$lead.'.', ...array_values($sentences)];
        $sizes = self::sizes($product);

        if (count($sizes) > 1) {
            $parts[] = 'Rozmiary: '.(count($sizes) <= 5 ? implode(', ', $sizes) : $sizes[0].'–'.end($sizes)).'.';
        } elseif ($product->variants->count() > 1) {
            $parts[] = 'Sprawdź dostępne warianty.';
        }

        $text = '';

        foreach ($parts as $part) {
            $next = $text === '' ? $part : $text.' '.$part;

            if (mb_strlen($next) > self::MAX_LENGTH) {
                if ($text === '') {
                    $text = rtrim(Str::limit($next, self::MAX_LENGTH - 1, '', preserveWords: true), ' ,;:-–').'…';
                }

                continue;
            }

            $text = $next;
        }

        return mb_strlen($text) >= self::MIN_LENGTH && ! self::isWeak($text) ? $text : null;
    }

    /**
     * A stored description as rendered: plain text with broken list punctuation repaired. Valid long
     * descriptions are kept whole rather than truncated.
     */
    public static function clean(string $meta): string
    {
        return preg_replace(self::BROKEN_PUNCTUATION, '.', self::squish(strip_tags($meta))) ?? '';
    }

    /**
     * @param  list<string>  $units
     */
    private static function fromText(array $units, string $name): ?string
    {
        $text = '';

        foreach (self::sentences($units, $name) as $sentence) {
            $next = $text === '' ? $sentence : $text.' '.$sentence;

            if (mb_strlen($next) > self::MAX_LENGTH) {
                // Too little so far to stand alone: the sentence that does not fit is cut at a word boundary.
                if (mb_strlen($text) < self::MIN_LENGTH) {
                    $text = rtrim(Str::limit($next, self::MAX_LENGTH - 1, '', preserveWords: true), ' ,;:-–').'…';
                }

                break;
            }

            $text = $next;
        }

        return mb_strlen($text) >= self::MIN_LENGTH ? $text : null;
    }

    /**
     * The description's sentences, each ending in punctuation.
     *
     * @param  list<string>  $units
     * @return list<string>
     */
    private static function sentences(array $units, string $name, int $minLength = 25): array
    {
        $sentences = [];

        foreach ($units as $unit) {
            foreach (preg_split(self::SENTENCE_BREAK, $unit) ?: [] as $sentence) {
                $sentence = trim($sentence);

                // Skip fragments, lines that only repeat the product name, sentences about the page itself and
                // lead-ins to a list ("Dzięki bazie peruki zyskujesz:").
                if (mb_strlen($sentence) < $minLength
                    || mb_strtolower(rtrim($sentence, '.')) === mb_strtolower($name)
                    || preg_match(self::PAGE_SENTENCE, $sentence) === 1
                    || preg_match(self::CONTACT_SENTENCE, $sentence) === 1
                    || preg_match(self::PAGE_CHROME, $sentence) === 1
                    || str_ends_with($sentence, ':')
                    || self::isShouted($sentence)) {
                    continue;
                }

                // List items are often lowercase fragments ("miękkie, naturalne dziąsła") ending in a comma.
                $sentence = Str::ucfirst(rtrim($sentence, ' ,;'));
                $sentences[] = preg_match('/[.!?…]$/u', $sentence) === 1 ? $sentence : $sentence.'.';
            }
        }

        return $sentences;
    }

    /**
     * Visible description text as paragraph/list units, without tables or scripts. The strict reading also drops
     * headings; the lenient one keeps their text, joins a line ending in a comma to the next and separates
     * sentences with no space after the full stop.
     *
     * @return list<string>
     */
    private static function units(string $html, bool $lenient = false): array
    {
        // The Vermeiren importer appends manual/video links and a medical-device notice; neither describes the product.
        $html = preg_replace('#<section class="vermeiren-(documents|medical-notice)">.*?</section>#isu', ' ', $html) ?? '';

        if ($lenient) {
            $html = preg_replace('#<(table|script|style)\b[^>]*>.*?</\1>#isu', ' ', $html) ?? '';
            $html = preg_replace('#</?h[1-6]\b[^>]*>#iu', "\n", $html) ?? '';
        } else {
            $html = preg_replace('#<(h[1-6]|table|script|style)\b[^>]*>.*?</\1>#isu', ' ', $html) ?? '';
            // A paragraph holding only a short bold line ("<p><strong>Co go wyróżnia?</strong></p>") is a heading too.
            $html = preg_replace('#<p\b[^>]*>\s*(?:<span\b[^>]*>\s*)?<(strong|b)\b[^>]*>[^<]{1,120}</\1>\s*(?:</span>\s*)?</p>#iu', "\n", $html) ?? '';
        }

        $html = preg_replace('#<br\b[^>]*>|</(p|li|div|ul|ol|tr)>#iu', "\n", $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Bullet characters mark list items, inline or at the start of a line ("• wyposażone w …").
        $text = str_replace(['•', '▪', '●'], "\n", $text);

        $lines = array_values(array_filter(array_map(
            fn (string $line): string => self::removeSupplierPhrases(self::squish($line)),
            preg_split('/\n+/u', $text) ?: [],
        )));

        if (! $lenient) {
            return $lines;
        }

        $joined = [];

        foreach ($lines as $line) {
            $line = preg_replace('/(?<=\p{Ll}[.!?])(?=\p{Lu}\p{Ll})/u', ' ', $line) ?? $line;
            $last = array_key_last($joined);

            if ($last !== null && str_ends_with($joined[$last], ',')) {
                $joined[$last] .= ' '.$line;
            } else {
                $joined[] = $line;
            }
        }

        return $joined;
    }

    /**
     * Short real sentences for the fallback: from the description, the short description and the old meta
     * description, without parameter lists, size-table links, collection names or what the name already says.
     *
     * @return list<string>
     */
    private static function shortSentences(Product $product, string $name): array
    {
        $sources = [
            self::units((string) $product->description, true),
            self::units((string) $product->short_description, true),
        ];

        $sentences = self::distinctSentences($sources, $name);

        // The old meta description is a last resort: it can disagree with the description (another size).
        $old = self::removeSupplierPhrases(self::squish(strip_tags((string) $product->getRawOriginal('seo_description'))));

        // A breadcrumb-like old meta description has no sentence; only one that has is reused.
        if ($sentences === [] && preg_match('/[.!?]/u', $old) === 1 && ! ShopPromoText::matches($old)) {
            $sentences = self::distinctSentences([[$old]], $name);
        }

        return $sentences;
    }

    /**
     * @param  list<list<string>>  $sources
     * @return list<string>
     */
    private static function distinctSentences(array $sources, string $name): array
    {
        $sentences = [];
        $seen = [self::normalised($name)];

        foreach ($sources as $units) {
            foreach (self::sentences($units, $name, 10) as $sentence) {
                $key = self::normalised($sentence);

                // Fewer than three words is a label or menu item ("Warunki dostawy"), not a fact.
                if (substr_count($key, ' ') < 2 || preg_match(self::PARAMETER_SENTENCE, $sentence) === 1) {
                    continue;
                }

                // Nothing the name or an earlier sentence already says.
                foreach ($seen as $known) {
                    if (str_contains($known, $key)) {
                        continue 2;
                    }
                }

                $seen[] = $key;
                $sentences[] = $sentence;
            }
        }

        return $sentences;
    }

    /** The product's brand, without a company suffix ("Antar Spółka Jawna" → "Antar"). */
    private static function brand(Product $product): ?string
    {
        $value = $product->attributeValues
            ->first(fn ($value): bool => in_array($value->attribute?->slug, ['producent', 'marka'], true))
            ?->value;

        $brand = trim((string) preg_replace('/[\s,]+(sp\.?\s*z\s*o\.?\s*o\.?|spółka\s+jawna|sp\.?\s*j\.?|s\.?\s*a\.?)$/iu', '', self::squish((string) $value)));

        return $brand === '' ? null : $brand;
    }

    /**
     * The primary category's name, or its parent's when the leaf only qualifies it ("Dla dzieci", "Inne").
     */
    private static function category(Product $product): ?string
    {
        $category = $product->categories->sortByDesc(fn ($category): int => (int) $category->pivot?->is_primary)->first();

        for ($depth = 0; $category !== null && $depth < 4; $depth++, $category = $category->parent) {
            if ($category->status?->isActive() !== true) {
                return null;
            }

            $name = self::squish((string) $category->name);
            $first = mb_strtolower(Str::before($name, ' '));

            if ($name !== '' && ! in_array($first, ['specjalne', 'inne', 'pozostałe', 'dla', 'do', 'z', 'ze', 'na', 'nowości', 'okazje', 'wyprzedaż'], true)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * The product's sizes in their option order.
     *
     * @return list<string>
     */
    private static function sizes(Product $product): array
    {
        return $product->variants
            ->flatMap(fn ($variant) => $variant->attributeValues)
            ->filter(fn ($value): bool => preg_match('/^(rozmiar|size)/', Str::slug((string) $value->attribute?->name)) === 1)
            ->unique('id')
            ->sortBy('sort_order')
            ->map(fn ($value): string => self::squish((string) $value->value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private static function normalised(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)) ?? '');
    }

    /** "Fartuchy medyczne" → "fartuchy medyczne", but "USG" and "Pro-Med" keep their capitals. */
    private static function lowerFirst(string $text): string
    {
        $first = Str::before($text, ' ');

        if (preg_match('/^\p{Lu}\p{Ll}*$/u', $first) !== 1) {
            return $text;
        }

        return mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    /**
     * All-caps slogans ("POCZUJESZ ULGĘ W BÓLU STÓP") are headings, not sentences.
     */
    private static function isShouted(string $sentence): bool
    {
        return preg_match('/\p{Ll}/u', $sentence) !== 1 && preg_match('/\p{Lu}{4}/u', $sentence) === 1;
    }

    private static function removeSupplierPhrases(string $text): string
    {
        $clean = preg_replace(array_keys(self::SUPPLIER_PHRASES), array_values(self::SUPPLIER_PHRASES), $text) ?? $text;

        return $clean === $text ? $text : Str::ucfirst(trim($clean));
    }

    private static function squish(string $text): string
    {
        // Imported copy often has a space before punctuation ("sprawiają , że").
        return trim(preg_replace(['/\s+/u', '/\s+([,.;:!?])/u'], [' ', '$1'], $text) ?? '');
    }
}
