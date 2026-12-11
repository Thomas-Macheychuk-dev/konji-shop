<?php

declare(strict_types=1);

namespace App\Support\Catalogue;

/**
 * Product-type subcategories inside the body-part orthosis groups (OrthosisBodyPart).
 *
 * The old ortezka.pl shop had these as categories with Search Console traffic ("Korektory postawy",
 * "Buty typu Walker", "Temblaki" …). catalogue:reorganise folded them into the body-part groups, so their
 * old URLs landed on pages that no longer named what people searched for. Each one is filled by name
 * rules from the products already in its group; the group itself keeps every product.
 *
 * Four slugs belonged to supplier categories that catalogue:reorganise archived. catalogue:seo-subcategories
 * reuses those rows rather than adding a second category with the same slug.
 */
final class OrthosisSubcategory
{
    /**
     * Tried in this order; a product may match several, and the first one becomes its primary category.
     *
     * @var array<string, array{name: string, group: string, include: string, exclude?: string}>
     */
    public const DEFINITIONS = [
        'korektory-postawy' => [
            'name' => 'Korektory postawy',
            'group' => 'kregoslup-i-tulow',
            'include' => '/korektor|postaw|prostotrzym|pajączek|posture/iu',
        ],
        'pasy-ciazowe' => [
            'name' => 'Pasy ciążowe i poporodowe',
            'group' => 'kregoslup-i-tulow',
            // Reh4Mat calls its pregnancy belts "Orteza tułowia AM-PC" / "AM-PC-01"; the name says nothing else.
            'include' => '/ciąż|poporod|maternity|lombamum|\bam-pc(?:-01)?\b/iu',
        ],
        'pasy-przepuklinowe' => [
            'name' => 'Pasy przepuklinowe',
            'group' => 'kregoslup-i-tulow',
            'include' => '/przepuklin|hernia/iu',
        ],
        'walkery' => [
            'name' => 'Walkery (buty typu walker)',
            'group' => 'kostka-i-stopa',
            'include' => '/walker/iu',
        ],
        'ortezy-na-opadajaca-stope' => [
            'name' => 'Ortezy na opadającą stopę',
            'group' => 'kostka-i-stopa',
            'include' => '/opadając|drop ?foot|walk ?on|foot[- ]?up|peroneal/iu',
        ],
        'temblaki' => [
            'name' => 'Temblaki',
            'group' => 'bark-i-ramie',
            // Desault vests immobilise the shoulder too, but they are not slings.
            'include' => '/temblak|\bsling\b/iu',
        ],
        'ortezy-palcow' => [
            'name' => 'Ortezy palców',
            'group' => 'nadgarstek-i-dlon',
            'include' => '/palc|palec|palca|finger|paliczk|digimax|digiband/iu',
            // Wrist orthoses that also hold the fingers, toe products filed under the hand, and finger sleeves.
            'exclude' => '/nadgarst|paluch|separator|ochraniacz|frotk/iu',
        ],
        'ortezy-kciuka' => [
            'name' => 'Ortezy kciuka',
            'group' => 'nadgarstek-i-dlon',
            'include' => '/kciuk|thumb|rhizo/iu',
        ],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    /**
     * The subcategories of $group whose rules place the product, in definition order.
     *
     * @return list<string>
     */
    public static function matches(string $group, string $productName): array
    {
        $slugs = [];

        foreach (self::DEFINITIONS as $slug => $definition) {
            if ($definition['group'] !== $group || preg_match($definition['include'], $productName) !== 1) {
                continue;
            }

            if (isset($definition['exclude']) && preg_match($definition['exclude'], $productName) === 1) {
                continue;
            }

            $slugs[] = $slug;
        }

        return $slugs;
    }
}
