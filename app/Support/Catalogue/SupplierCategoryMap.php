<?php

declare(strict_types=1);

namespace App\Support\Catalogue;

use App\Enums\CategoryStatus;
use App\Models\Category;
use RuntimeException;

/**
 * The reviewed placement of the Sanipur, Corradomed and Seni24 supplier trees in the shop's own departments
 * (resources/catalogue/supplier-mapping, applied by catalogue:map-supplier-categories):
 *
 * - supplier-categories.csv: every supplier category, the category it redirects to once archived and whether
 *   its products move there (department-level rows only redirect; their products are placed one by one);
 * - product-overrides.csv: products that sat only in a department-level supplier category, placed by what they are;
 * - new-categories.csv: categories created for the mapping ("Dom i dziecko", "Meble medyczne").
 *
 * The supplier importers consult it too, so a re-import keeps a product where the mapping put it instead of
 * linking it back to an archived supplier category.
 */
final class SupplierCategoryMap
{
    public const ROOT_SLUGS = ['sanipur', 'corradomed', 'seni24'];

    /** @var array{categories: array<string, array{target: string, move: bool}>, products: array<string, string>, new: list<array{slug: string, name: string, parent: ?string}>}|null */
    private static ?array $data = null;

    private static ?string $directory = null;

    /**
     * Point the map at another directory (tests), or back at the shipped one with null.
     */
    public static function useDirectory(?string $directory): void
    {
        self::$directory = $directory;
        self::$data = null;
    }

    /**
     * @return array<string, array{target: string, move: bool}>
     */
    public static function categories(): array
    {
        return self::data()['categories'];
    }

    /**
     * @return array<string, string>
     */
    public static function productOverrides(): array
    {
        return self::data()['products'];
    }

    /**
     * @return list<array{slug: string, name: string, parent: ?string}>
     */
    public static function newCategories(): array
    {
        return self::data()['new'];
    }

    /**
     * Where an archived supplier category's URL goes, or null when the slug is not a mapped supplier category.
     */
    public static function redirectTarget(string $slug): ?string
    {
        return self::categories()[$slug]['target'] ?? null;
    }

    /**
     * The active shop category an importer should link a product to instead of the supplier category it
     * resolved, or null to keep the supplier category (not archived yet, or not mapped).
     */
    public static function placement(string $productSlug, Category $supplierCategory): ?Category
    {
        if ($supplierCategory->status === CategoryStatus::ACTIVE) {
            return null;
        }

        $mapping = self::categories()[(string) $supplierCategory->slug] ?? null;
        $target = self::productOverrides()[$productSlug] ?? ($mapping !== null && $mapping['move'] ? $mapping['target'] : null);

        if ($target === null) {
            return null;
        }

        return Category::query()->where('slug', $target)->where('status', CategoryStatus::ACTIVE->value)->first();
    }

    /**
     * @return array{categories: array<string, array{target: string, move: bool}>, products: array<string, string>, new: list<array{slug: string, name: string, parent: ?string}>}
     */
    private static function data(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }

        $directory = self::$directory ?? resource_path('catalogue/supplier-mapping');
        $categories = [];

        foreach (self::rows($directory.'/supplier-categories.csv') as $row) {
            $categories[$row['supplier_category']] = ['target' => $row['target_category'], 'move' => $row['move_products'] === 'yes'];
        }

        $products = [];

        foreach (self::rows($directory.'/product-overrides.csv') as $row) {
            $products[$row['product']] = $row['target_category'];
        }

        $new = array_map(
            fn (array $row): array => ['slug' => $row['slug'], 'name' => $row['name'], 'parent' => $row['parent_slug'] !== '' ? $row['parent_slug'] : null],
            self::rows($directory.'/new-categories.csv'),
        );

        return self::$data = ['categories' => $categories, 'products' => $products, 'new' => $new];
    }

    /**
     * @return list<array<string, string>>
     */
    private static function rows(string $path): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Supplier mapping file missing: '.$path);
        }

        $header = fgetcsv($handle, escape: '\\');
        $rows = [];

        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            if ($line === [null]) {
                continue;
            }

            $rows[] = array_combine($header, $line);
        }

        fclose($handle);

        return $rows;
    }
}
