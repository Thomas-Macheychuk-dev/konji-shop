<?php

declare(strict_types=1);

namespace App\Support\Catalogue;

use App\Enums\CategoryStatus;
use App\Models\Category;

/**
 * Categories that repeat another one (catalogue:fold-duplicate-categories):
 *
 * - a numbered copy ("balkoniki-2") of an active category with the same name. Its original has the slug
 *   without the number and either the same parent or, for Seni24, any parent: the Seni24 importer made a
 *   copy under the old parent every run once the original had been moved into a shop department;
 * - a supplier "Nowości" (new products) category, which repeats part of its parent.
 */
final class DuplicateCategory
{
    public const NEWS_NAME = 'nowości';

    /**
     * The active category a numbered copy repeats, or null.
     */
    public static function originalOf(Category $category): ?Category
    {
        if (preg_match('/^(.+)-\d+$/', (string) $category->slug, $match) !== 1) {
            return null;
        }

        $original = Category::query()
            ->where('slug', $match[1])
            ->where('status', CategoryStatus::ACTIVE->value)
            ->first();

        if ($original === null || self::name($original->name) !== self::name($category->name)) {
            return null;
        }

        if ($original->parent_id !== $category->parent_id && ! str_starts_with((string) $category->slug, 'seni24-')) {
            return null;
        }

        return $original;
    }

    public static function isNews(Category $category): bool
    {
        return self::name($category->name) === self::NEWS_NAME && $category->parent_id !== null;
    }

    private static function name(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }
}
