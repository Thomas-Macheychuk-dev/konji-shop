<?php

declare(strict_types=1);

namespace App\Services\Peruka;

/**
 * In several peruka.pl lines (Hair Up, Delicious, Coffee) the main product photo is a close-up of the hair
 * colour, not the wig. A list of wigs then shows a page of hair samples. The owner wants the hairstyle first
 * (16 November 2026): the model photo comes first, the colour sample stays in the gallery.
 *
 * Peruka.pl names its files: a colour sample is a colour code ("15-23-6R.jpg", "61.jpg", "6-8-4R-hh.jpg"), or
 * a stock number ("PER001757-52732.jpg", "Hai001468-69110.jpg") when it is the main photo. Gallery photos
 * with stock numbers ("Hai001421-68241.jpg") show the wig, as do photos named after the model
 * ("Pudding-01.jpg", "JELLY-8-14-6R-front-900x900.jpg"). Ellen Wille stock numbers ("ELL000733-68960.jpg") and
 * "dop…" ones work like the others: the main photo is the sample (LIA MONO PART II, HUGO, 28 November 2026). The
 * cap ("baza-tresy-…") and length ("-dlugosci.webp") charts are shared by every product.
 */
final class PerukaPhotoOrder
{
    /** A colour code, or a stock number. A stock number is a colour sample only as the main photo. */
    public static function isColourSample(?string $url): bool
    {
        return self::isColourCode($url) || self::isStockNumber($url);
    }

    /**
     * A file that is always a colour sample, wherever it is: a colour code, also Ellen Wille's men's colours with
     * an "M" and a letter suffix ("M14S.jpg", "M3S.jpg" for Steven), a EuroBeauty code ("EuroBeauty-24H613-900x900.jpg")
     * or an Ellen Wille colour name ("sahara-beige.jpg", "darkchocolate-mix.jpg").
     */
    public static function isColourCode(?string $url): bool
    {
        $stem = self::stem($url);

        if (self::isEuroBeauty($url)) {
            return true;
        }

        return self::isColourName($stem)
            || (preg_match('/^m?\d+[a-z]{0,2}(?:[-_]\d*[a-z]{0,2})*$/i', $stem) === 1 && ! self::isStockNumber($url));
    }

    /**
     * The first photo is surely a colour sample, so the photos can be reordered on any run: a colour code or
     * colour name, or a photo the model's name is missing from (see isUnnamedSample()). A stock number is left
     * out: after a reorder a model photo with one can be first.
     *
     * @param  list<string|null>  $urls
     */
    public static function startsWithSample(array $urls, ?string $productSlug = null): bool
    {
        return $urls !== [] && (self::isColourCode($urls[0]) || self::hasBeautyShot($urls) || self::isUnnamedSample($urls, $productSlug));
    }

    /**
     * Ellen Wille names wig photos after the model ("stevia-sahara-beige-mix-01.jpg") and the colour sample after
     * the colour, in spellings no list keeps up with ("champagner.jpg"). So a first photo without digits that
     * lacks the model's name, the first word of the product slug, while a later photo has it, is the sample.
     *
     * @param  list<string|null>  $urls
     */
    private static function isUnnamedSample(array $urls, ?string $productSlug): bool
    {
        $model = mb_strtolower(explode('-', (string) $productSlug)[0]);
        $first = mb_strtolower(self::stem($urls[0] ?? null));

        // A beauty shot is a model photo, also when peruka.pl misspells the model ("bem-metallic-…-bs.jpg" for BEAM).
        if (mb_strlen($model) < 3 || $first === '' || str_ends_with($first, '-bs') || preg_match('/\d/', $first) === 1 || str_contains($first, $model) || self::isChart($urls[0])) {
            return false;
        }

        foreach (array_slice($urls, 1) as $url) {
            if (str_contains(mb_strtolower(self::stem($url)), $model) && ! self::isChart($url)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ellen Wille pairs the colour sample "ginger-mono-pearl-mix.jpg" with the beauty shot
     * "ginger-mono-pearl-mix-bs.jpg" of the same name.
     *
     * @param  list<string|null>  $urls
     */
    private static function hasBeautyShot(array $urls): bool
    {
        $first = mb_strtolower(self::stem($urls[0] ?? null));

        if ($first === '') {
            return false;
        }

        foreach (array_slice($urls, 1) as $url) {
            if (mb_strtolower(self::stem($url)) === $first.'-bs') {
                return true;
            }
        }

        return false;
    }

    /** A EuroBeauty party wig colour sample: "EuroBeauty-14-900x900.jpg", "EuroBeauty-H16-613-900x900.jpg". */
    private static function isEuroBeauty(?string $url): bool
    {
        return preg_match('/^eurobeauty[-_][a-z0-9]+(?:[-_][a-z0-9]+)*$/i', self::stem($url)) === 1;
    }

    /**
     * Every part of the name is a colour word, alone or run together ("sandyblonde", "lightbernstein"), as in
     * Ellen Wille's colour names (28 November 2026). A model photo has the model's name or a number in it
     * ("cayenne-bernstein-mix-02.jpg", "turn-mono-part-hotmocca-rooted-bs.jpg").
     */
    private static function isColourName(string $stem): bool
    {
        $words = 'dark|light|middle|mittel|hell|hot|pastel|silver|platinum|platin|ivory|candy|toffee|ginger|golden|gold|ice|cosmo|nature'
            .'|smoke|smoky|snow|stone|pearl|champagne|bernstein|sandy|sand|blonde|blond|chocolate|espresso|mocca|mokka|coffee|cappuccino'
            .'|brown|braun|rot|red|black|white|grey|gray|beige|sahara|bahama|caramel|nougat|hazelnut|hazel|nut|auburn|cinnamon|tobacco'
            .'|tabac|salt|pepper|rosewood|rose|mahogany|mahagoni|chestnut|cherry|plum|lavender|safran|saffron|flame|fire|storm|cognac'
            .'|wine|vino|teak|copper|chilli|chili|mango|tizian|mint|powder|honey|cream|berry|granat|blue|multi|metallic|silk'
            // German spellings in Ellen Wille's file names ("champagner.jpg", "lightchampagner.jpg").
            .'|champagner|schokolade|schoko|karamell|kupfer|kastanie|dunkel|schwarz|weiss|grau|silber|perl|natur|haselnuss'
            .'|nuss|honig|zimt|mandel|aubergine|kirsch|blau|rosa|lila|asch|ash'
            // Polish ones on hair clips and accessories ("zimny-bez.jpg", "jasny-braz.jpg", "czarny.jpg").
            .'|jasny|ciemny|sredni|średni|zimny|cieply|ciepły|braz|brąz|bez|beż|czarny|bialy|biały|szary|siwy|rudy|popielaty|zloty|złoty'
            .'|miedziany|kasztanowy|rozowy|różowy|grafitowy|platynowy|miodowy|karmelowy|czekoladowy'
            .'|srebrny|bezowy|beżowy|kremowy|ecru|perlowy|perłowy|bordowy|czerwony|zielony|niebieski|granatowy|fioletowy|zolty|żółty'
            .'|mix|rooted|shaded|shad|lighted|tipped|toned|frosted|tone';

        return preg_match('/^(?:(?:'.$words.')+)(?:[-_](?:(?:'.$words.')+))*$/i', $stem) === 1;
    }

    /**
     * "PER001757-52732", "Hai001468-69110", and bare "002095-17622" or "0277-17386": a leading zero or four
     * digits, then at least three. Colour codes have shorter groups ("830-131-14", "26-27-19-8R").
     */
    public static function isStockNumber(?string $url): bool
    {
        return preg_match('/^(?:(?:per|hai|ell|dop)\d{4,}-\d+|(?:0\d*|\d{4,})-\d{3,})$/i', self::stem($url)) === 1;
    }

    /**
     * The colour sample among photos in order: the second photo after order() moved a model photo in front of it,
     * otherwise the first. The second is checked first: a model photo moved in front can have a stock number too
     * ("Hai001470-69096.jpg" before the sample "Hai001470-69111.jpg").
     *
     * @param  list<string|null>  $urls
     */
    public static function colourSampleIndex(array $urls): ?int
    {
        foreach ([1, 0] as $index) {
            if (isset($urls[$index]) && self::isColourSample($urls[$index])) {
                return $index;
            }
        }

        return null;
    }

    public static function isChart(?string $url): bool
    {
        return preg_match('/baza|tresy|dlugosc/i', self::stem($url)) === 1;
    }

    /**
     * The order of the photos with the first model photo in front, when the first photo is a colour sample.
     * Otherwise the order is unchanged.
     *
     * @param  list<string|null>  $urls
     * @return list<int>
     */
    public static function order(array $urls, ?string $productSlug = null): array
    {
        $indexes = array_keys($urls);

        if ($urls === [] || (! self::isColourSample($urls[0]) && ! self::hasBeautyShot($urls) && ! self::isUnnamedSample($urls, $productSlug))) {
            return $indexes;
        }

        // EuroBeauty names all its colour samples so; its wig photos are numbered "1.jpg", "3.jpg" (MODEL 2423V).
        $euroBeauty = self::isEuroBeauty($urls[0]);

        $stems = array_map(fn (?string $url): string => mb_strtolower(self::stem($url)), $urls);

        foreach (array_slice($urls, 1, preserve_keys: true) as $index => $url) {
            // A photo with a beauty shot of the same name is that colour's sample.
            $sample = ($euroBeauty ? self::isEuroBeauty($url) : self::isColourCode($url))
                || in_array($stems[$index].'-bs', $stems, true);

            if (! $sample && ! self::isChart($url)) {
                return [$index, ...array_values(array_diff($indexes, [$index]))];
            }
        }

        return $indexes;
    }

    public static function fileName(?string $url): string
    {
        return basename(rawurldecode((string) parse_url((string) $url, PHP_URL_PATH)));
    }

    private static function stem(?string $url): string
    {
        $stem = pathinfo(self::fileName($url), PATHINFO_FILENAME);

        return preg_replace('/^(?:large|big|gallery)_/i', '', $stem) ?? $stem;
    }
}
