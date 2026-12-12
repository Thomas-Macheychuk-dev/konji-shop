<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Services\Shop\ShopSettings;
use App\Support\Seo\ProductIdentifiers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Brands for the public brand pages (/marki), taken from the "Producent"/"Marka" attribute values that the
 * listing's brand filter uses. A brand is the value slug shared across both attributes. The shop itself is
 * never a brand. Brands with fewer than MIN_INDEXED_PRODUCTS active products still get a page, kept out
 * of the index, the sitemap and the brand list, so a near-empty page does not compete in search.
 *
 * Supplier imports spell one brand several ways ("TZMO", "TZMO S.A. Numer jednostki notyfikowanej N/D"); spellings that
 * clean up to the same name are one brand, named and addressed by its most used slug. The other slugs redirect to it.
 *
 * @phpstan-type Brand array{slug: string, name: string, count: int, slugs: list<string>}
 */
final class Brands
{
    public const MIN_INDEXED_PRODUCTS = 3;

    public function __construct(
        private readonly StorefrontCache $cache,
        private readonly ShopSettings $shopSettings,
    ) {}

    /** @return array<string, Brand> Every brand with an active product, by name, keyed by slug. */
    public function all(): array
    {
        return $this->cache->rememberVersioned(
            StorefrontCache::NAMESPACE_CATALOGUE,
            'brands.v2',
            fn (): array => $this->load(),
            $this->cache->categoryPageTtlSeconds(),
        );
    }

    /** @return array<string, Brand> */
    public function indexed(): array
    {
        return array_filter($this->all(), static fn (array $brand): bool => self::isIndexed($brand));
    }

    /** @return Brand|null The brand this slug belongs to; its own slug may differ when $slug is another spelling. */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $brand) {
            if (in_array($slug, $brand['slugs'], true)) {
                return $brand;
            }
        }

        return null;
    }

    /** @param Brand $brand */
    public static function isIndexed(array $brand): bool
    {
        return $brand['count'] >= self::MIN_INDEXED_PRODUCTS;
    }

    /**
     * Active categories holding the brand's products as their main category, most products first.
     *
     * @param  Brand  $brand
     * @return list<array{slug: string, name: string, root: string, count: int}>
     */
    public function categories(array $brand): array
    {
        return $this->cache->rememberVersioned(
            StorefrontCache::NAMESPACE_CATALOGUE,
            'brands.categories.v2.'.$brand['slug'],
            fn (): array => $this->loadCategories($brand['slugs']),
            $this->cache->categoryPageTtlSeconds(),
        );
    }

    /** @return array<string, Brand> */
    private function load(): array
    {
        $notBrands = array_filter(array_map(
            static fn (string $name): string => self::key($name),
            [$this->shopSettings->shopName(), $this->shopSettings->companyName(), (string) config('app.name')],
        ));

        $rows = $this->brandProducts()
            ->select('attribute_values.slug', 'attribute_values.value', 'product_attribute_value.product_id')
            ->get();

        /** @var array<string, array<int, true>> $products */
        $products = [];
        /** @var array<string, array<string, int>> $spellings */
        $spellings = [];

        foreach ($rows as $row) {
            $slug = (string) $row->slug;

            if (preg_match('/^[a-z0-9-]{1,100}$/', $slug) !== 1) {
                continue;
            }

            $products[$slug][(int) $row->product_id] = true;
            $spellings[$slug][(string) $row->value] = ($spellings[$slug][(string) $row->value] ?? 0) + 1;
        }

        // Slugs grouped by the cleaned-up name of their most used spelling ("Tynor", not "TYNOR").
        $groups = [];

        foreach ($spellings as $slug => $values) {
            arsort($values);
            $name = self::displayName((string) array_key_first($values));

            if ($name === null || in_array(self::key($name), $notBrands, true)) {
                continue;
            }

            $groups[self::key($name)][] = ['slug' => (string) $slug, 'name' => $name, 'count' => count($products[$slug])];
        }

        $brands = [];

        foreach ($groups as $members) {
            usort($members, static fn (array $a, array $b): int => [$b['count'], $a['slug']] <=> [$a['count'], $b['slug']]);
            $slugs = array_column($members, 'slug');
            $ids = [];

            foreach ($slugs as $slug) {
                $ids += $products[$slug];
            }

            $brands[$members[0]['slug']] = ['slug' => $members[0]['slug'], 'name' => $members[0]['name'], 'count' => count($ids), 'slugs' => $slugs];
        }

        uasort($brands, static fn (array $a, array $b): int => strcoll(mb_strtolower($a['name']), mb_strtolower($b['name'])) ?: strcmp($a['slug'], $b['slug']));

        return $brands;
    }

    /**
     * @param  list<string>  $slugs
     * @return list<array{slug: string, name: string, root: string, count: int}>
     */
    private function loadCategories(array $slugs): array
    {
        $productIds = $this->brandProducts()
            ->whereIn('attribute_values.slug', $slugs)
            ->select('product_attribute_value.product_id');

        $counts = DB::table('category_product')
            ->whereIn('category_product.product_id', $productIds)
            ->where('category_product.is_primary', true)
            ->groupBy('category_product.category_id')
            ->select('category_product.category_id', DB::raw('COUNT(DISTINCT category_product.product_id) AS products_count'))
            ->pluck('products_count', 'category_id');

        $categories = DB::table('categories')
            ->where('status', CategoryStatus::ACTIVE->value)
            ->whereNull('deleted_at')
            ->get(['id', 'parent_id', 'name', 'slug'])
            ->keyBy('id');

        $rootName = function (int $id) use ($categories): string {
            $seen = [];
            $current = $categories[$id];

            while ($current->parent_id !== null && isset($categories[$current->parent_id]) && ! isset($seen[$current->parent_id])) {
                $seen[$current->parent_id] = true;
                $current = $categories[$current->parent_id];
            }

            return (string) $current->name;
        };

        $rows = [];

        foreach ($counts as $categoryId => $count) {
            if (! isset($categories[(int) $categoryId])) {
                continue;
            }

            $category = $categories[(int) $categoryId];
            $rows[] = ['slug' => (string) $category->slug, 'name' => (string) $category->name, 'root' => $rootName((int) $categoryId), 'count' => (int) $count];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $rows;
    }

    /** Brand attribute values of active products. */
    private function brandProducts(): Builder
    {
        return DB::table('product_attribute_value')
            ->join('attribute_values', 'attribute_values.id', '=', 'product_attribute_value.attribute_value_id')
            ->join('attributes', 'attributes.id', '=', 'attribute_values.attribute_id')
            ->join('products', 'products.id', '=', 'product_attribute_value.product_id')
            ->whereIn('attributes.slug', ProductListing::BRAND_ATTRIBUTE_SLUGS)
            ->whereNotNull('attribute_values.slug')
            ->where('products.status', ProductStatus::ACTIVE->value)
            ->whereNotNull('products.slug')
            ->whereNull('products.deleted_at');
    }

    /**
     * Supplier imports often shout the brand ("TYNOR"); a heading reads better as "Tynor". Short all-caps
     * names are usually acronyms (TZMO, KDB, 3M) and stay as they are.
     */
    private static function displayName(string $value): ?string
    {
        // Notified-body notes and sub-brand remarks that some imports append to the manufacturer.
        $value = (string) preg_replace(['/\s*numer jednostki notyfikowanej.*$/iu', '/\s*\((?:marka|brand)\b[^)]*\)/iu', '/\s+S\.?A\.?$/u'], '', $value);
        $name = ProductIdentifiers::brandName($value);

        if ($name === null || mb_strtoupper($name) !== $name || preg_match_all('/\p{L}/u', $name) <= 4) {
            return $name;
        }

        return mb_convert_case(mb_strtolower($name), MB_CASE_TITLE);
    }

    private static function key(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) ProductIdentifiers::brandName($name)));
    }
}
