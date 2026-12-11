<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CategoryStatus;
use App\Models\Category;
use App\Services\Storefront\StorefrontCache;
use App\Support\Catalogue\OrthosisSubcategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adds the product-type orthosis subcategories (OrthosisSubcategory) and renames categories whose old
 * ortezka.pl counterparts ranked on a phrase the new name lacked.
 *
 * - A subcategory is created under its body-part group, or an existing row with its slug (an archived
 *   supplier category) is reactivated and moved there.
 * - Its products are exactly the products of the group that its name rules place; stale links a reused row
 *   still had are removed. Products keep their group link.
 * - A product whose primary category was the group (or one of these subcategories) gets the first matching
 *   subcategory as primary, so its breadcrumb names the product type.
 *
 * Previews by default. --write records the touched categories and every link of the touched products first,
 * so --rollback restores them exactly.
 */
final class SeoSubcategoriesCommand extends Command
{
    protected $signature = 'catalogue:seo-subcategories
        {--write : Apply the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore the categories and product links recorded in a backup written by --write.}';

    protected $description = 'Preview, apply or roll back the orthosis product-type subcategories and the SEO category renames.';

    /** slug => new name */
    public const RENAMES = [
        // All seven products are turbans and scarves for chemotherapy patients, as the old category said.
        'turbany-i-chusty' => 'Turbany i chusty po chemioterapii',
    ];

    private const CATEGORY_COLUMNS = ['id', 'parent_id', 'name', 'slug', 'description', 'status', 'seo_title', 'seo_description', 'deleted_at'];

    public function handle(StorefrontCache $cache): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'), $cache);
        }

        $groupSlugs = array_values(array_unique(array_column(OrthosisSubcategory::DEFINITIONS, 'group')));
        /** @var array<string, Category> $groups */
        $groups = Category::query()->whereIn('slug', $groupSlugs)->where('status', CategoryStatus::ACTIVE->value)->get()->keyBy('slug')->all();

        if ($missing = array_diff($groupSlugs, array_keys($groups))) {
            $this->error('GROUP_MISSING '.implode(',', $missing));

            return self::FAILURE;
        }

        /** @var array<string, Category|null> $existing */
        $existing = [];
        foreach (OrthosisSubcategory::slugs() as $slug) {
            $existing[$slug] = Category::withTrashed()->where('slug', $slug)->first();
        }

        $groupIdToSlug = array_map(fn (Category $group): int => (int) $group->id, $groups);
        $groupIdToSlug = array_flip($groupIdToSlug);
        $subcategoryIds = array_values(array_filter(array_map(fn (?Category $category): ?int => $category?->id, $existing)));

        // Every product linked to a group, with the subcategories its name places it in.
        $names = DB::table('category_product')
            ->join('products', 'products.id', '=', 'category_product.product_id')
            ->whereIn('category_product.category_id', array_keys($groupIdToSlug))
            ->orderBy('products.id')
            ->get(['products.id', 'products.name', 'category_product.category_id']);

        /** @var array<int, list<string>> $matches product id => subcategory slugs */
        $matches = [];
        /** @var array<int, string> $productNames */
        $productNames = [];
        foreach ($names as $row) {
            $productNames[(int) $row->id] = (string) $row->name;
            foreach (OrthosisSubcategory::matches($groupIdToSlug[(int) $row->category_id], (string) $row->name) as $slug) {
                $matches[(int) $row->id][] = $slug;
            }
        }
        $matches = array_map(fn (array $slugs): array => array_values(array_unique($slugs)), $matches);

        /** @var array<string, list<int>> $current subcategory slug => linked product ids */
        $current = [];
        foreach ($existing as $slug => $category) {
            $current[$slug] = $category === null ? [] : DB::table('category_product')->where('category_id', $category->id)->orderBy('product_id')->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
        }

        $plan = [];
        foreach (OrthosisSubcategory::DEFINITIONS as $slug => $definition) {
            $wanted = array_keys(array_filter($matches, fn (array $slugs): bool => in_array($slug, $slugs, true)));
            $category = $existing[$slug];
            $plan[$slug] = [
                'action' => match (true) {
                    $category === null => 'create',
                    $category->trashed() || ! $category->status->isActive() || (int) $category->parent_id !== (int) $groups[$definition['group']]->id || $category->name !== $definition['name'] => 'reactivate',
                    default => 'keep',
                },
                'add' => array_values(array_diff($wanted, $current[$slug])),
                'remove' => array_values(array_diff($current[$slug], $wanted)),
                'products' => count($wanted),
            ];
        }

        foreach (array_merge(...array_column($plan, 'remove')) as $productId) {
            $productNames[$productId] ??= (string) DB::table('products')->where('id', $productId)->value('name');
        }

        $renames = [];
        foreach (self::RENAMES as $slug => $name) {
            $category = Category::query()->where('slug', $slug)->where('status', CategoryStatus::ACTIVE->value)->first();
            if ($category !== null && $category->name !== $name) {
                $renames[$slug] = ['category' => $category, 'from' => $category->name, 'to' => $name];
            }
        }

        $affected = array_values(array_unique(array_merge(array_keys($matches), ...array_column($plan, 'remove'))));
        sort($affected);

        $this->line('=== SEO SUBCATEGORIES ===');
        foreach ($plan as $slug => $row) {
            $definition = OrthosisSubcategory::DEFINITIONS[$slug];
            $category = $existing[$slug];
            $this->line(sprintf(
                'SUBCATEGORY %s action=%s%s group=%s products=%d add=%d remove=%d',
                $slug,
                $row['action'],
                $category === null ? '' : sprintf(' (category %d, was "%s", %s%s)', $category->id, $category->name, $category->status->value, $category->trashed() ? ', deleted' : ''),
                $definition['group'],
                $row['products'],
                count($row['add']),
                count($row['remove']),
            ));
            foreach ($row['add'] as $productId) {
                $this->line(sprintf('  + product=%d %s', $productId, Str::limit($productNames[$productId] ?? '', 80)));
            }
            foreach ($row['remove'] as $productId) {
                $this->line(sprintf('  - product=%d %s', $productId, Str::limit($productNames[$productId] ?? '', 80)));
            }
        }
        foreach ($renames as $slug => $rename) {
            $this->line(sprintf('RENAME %s: "%s" -> "%s"', $slug, $rename['from'], $rename['to']));
        }
        $this->line('AFFECTED_PRODUCTS='.count($affected));

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        $touched = array_values(array_filter([...array_values($existing), ...array_column($renames, 'category')]));
        $backupPath = 'catalogue-repairs/seo-subcategories-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        $backup = [
            'command' => $this->getName(),
            'created_at' => now()->toIso8601String(),
            'categories_before' => array_map(fn (Category $category): array => $this->categoryRow($category), $touched),
            'created_category_ids' => [],
            'product_ids' => $affected,
            'links_before' => DB::table('category_product')->whereIn('product_id', $affected)->orderBy('product_id')->orderBy('category_id')
                ->get(['product_id', 'category_id', 'is_primary'])->map(fn (object $row): array => (array) $row)->all(),
        ];
        // Written before the change, and again with the new category ids once they exist.
        Storage::disk('local')->put($backupPath, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $created = DB::transaction(function () use ($existing, $groups, $plan, $matches, $renames): array {
            $created = [];
            /** @var array<string, int> $ids */
            $ids = [];

            foreach (OrthosisSubcategory::DEFINITIONS as $slug => $definition) {
                $category = $existing[$slug];
                $attributes = ['name' => $definition['name'], 'parent_id' => $groups[$definition['group']]->id, 'status' => CategoryStatus::ACTIVE];

                if ($category === null) {
                    $category = Category::query()->create(['slug' => $slug] + $attributes);
                    $created[] = (int) $category->id;
                } else {
                    if ($category->trashed()) {
                        $category->restore();
                    }
                    $category->update($attributes);
                }

                $ids[$slug] = (int) $category->id;
            }

            foreach ($plan as $slug => $row) {
                DB::table('category_product')->where('category_id', $ids[$slug])->whereIn('product_id', $row['remove'])->delete();

                foreach ($row['add'] as $productId) {
                    DB::table('category_product')->insert(['product_id' => $productId, 'category_id' => $ids[$slug], 'is_primary' => false, 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            $this->assignPrimaries($plan, $matches, $ids, array_map(fn (Category $group): int => (int) $group->id, $groups));

            foreach ($renames as $rename) {
                $rename['category']->update(['name' => $rename['to']]);
            }

            return $created;
        });

        $backup['created_category_ids'] = $created;
        Storage::disk('local')->put($backupPath, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->info('BACKUP='.$backupPath);
        $this->info('CREATED='.count($created).' LINKS_ADDED='.array_sum(array_map(fn (array $row): int => count($row['add']), $plan)).' LINKS_REMOVED='.array_sum(array_map(fn (array $row): int => count($row['remove']), $plan)).' RENAMED='.count($renames));
        $this->info('CATALOGUE_SEO_SUBCATEGORIES_WRITE=PASS');

        return self::SUCCESS;
    }

    /**
     * A product whose primary is a group or one of the subcategories gets its first matching subcategory as
     * primary; a product the rules no longer place goes back to its group. Any other primary is kept.
     *
     * @param  array<string, array{add: list<int>, remove: list<int>}>  $plan
     * @param  array<int, list<string>>  $matches
     * @param  array<string, int>  $ids  subcategory slug => id
     * @param  array<string, int>  $groupIds  group slug => id
     */
    private function assignPrimaries(array $plan, array $matches, array $ids, array $groupIds): void
    {
        $managed = [...array_values($ids), ...array_values($groupIds)];
        $products = array_unique(array_merge(array_keys($matches), ...array_column($plan, 'remove')));

        foreach ($products as $productId) {
            $links = DB::table('category_product')->where('product_id', $productId)->orderBy('category_id')->get(['category_id', 'is_primary']);
            $primary = $links->first(fn (object $link): bool => (bool) $link->is_primary);

            if ($primary !== null && ! in_array((int) $primary->category_id, $managed, true)) {
                continue;
            }

            $linked = $links->pluck('category_id')->map(fn ($id): int => (int) $id)->all();
            $definition = isset($matches[$productId][0]) ? OrthosisSubcategory::DEFINITIONS[$matches[$productId][0]] : null;
            $target = match (true) {
                $definition !== null => $ids[$matches[$productId][0]],
                default => collect($groupIds)->first(fn (int $id): bool => in_array($id, $linked, true)) ?? ($linked[0] ?? null),
            };

            if ($target === null || ($primary !== null && (int) $primary->category_id === $target)) {
                continue;
            }

            DB::table('category_product')->where('product_id', $productId)->update(['is_primary' => false]);
            DB::table('category_product')->where('product_id', $productId)->where('category_id', $target)->update(['is_primary' => true]);
        }
    }

    /** @return array<string, mixed> */
    private function categoryRow(Category $category): array
    {
        $row = [];
        foreach (self::CATEGORY_COLUMNS as $column) {
            $value = $category->getRawOriginal($column);
            $row[$column] = $value;
        }

        return $row;
    }

    private function rollback(string $backupPath, StorefrontCache $cache): int
    {
        if (! Storage::disk('local')->exists($backupPath)) {
            $this->error('BACKUP_NOT_FOUND='.$backupPath);

            return self::FAILURE;
        }

        $backup = json_decode(Storage::disk('local')->get($backupPath), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($backup): void {
            DB::table('category_product')->whereIn('product_id', $backup['product_ids'])->delete();
            DB::table('category_product')->whereIn('category_id', $backup['created_category_ids'])->delete();
            DB::table('category_product')->insert(array_map(fn (array $row): array => $row + ['created_at' => now(), 'updated_at' => now()], $backup['links_before']));

            Category::withTrashed()->whereKey($backup['created_category_ids'])->get()->each(fn (Category $category) => $category->forceDelete());

            foreach ($backup['categories_before'] as $row) {
                $id = $row['id'];
                unset($row['id']);
                DB::table('categories')->where('id', $id)->update($row);
            }
        });

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->info('RESTORED_LINKS='.count($backup['links_before']).' RESTORED_CATEGORIES='.count($backup['categories_before']).' REMOVED_CATEGORIES='.count($backup['created_category_ids']));
        $this->info('CATALOGUE_SEO_SUBCATEGORIES_ROLLBACK=PASS');

        return self::SUCCESS;
    }
}
