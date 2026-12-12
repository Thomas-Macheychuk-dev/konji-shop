<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CategoryStatus;
use App\Models\Category;
use App\Services\Storefront\StorefrontCache;
use App\Support\Catalogue\SupplierCategoryMap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Moves the Sanipur, Corradomed and Seni24 supplier trees into the shop's own departments as reviewed in
 * resources/catalogue/supplier-mapping (see SupplierCategoryMap): creates the new categories, links every
 * product of a supplier category to its target (product overrides first), keeps a primary category in the
 * shop's own tree, removes the supplier links and archives the supplier trees, whose URLs then redirect.
 *
 * Previews by default and refuses to write while a supplier category is unmapped, a target is missing or a
 * product would be left without a category. --write records every touched category and product link first;
 * --rollback restores them and deletes the categories the write created.
 */
final class MapSupplierCategoriesCommand extends Command
{
    protected $signature = 'catalogue:map-supplier-categories
        {--write : Apply the mapping after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore the categories and product links recorded in a backup written by --write.}';

    protected $description = 'Preview, apply or roll back moving the Sanipur, Corradomed and Seni24 supplier categories into the shop departments.';

    public function handle(StorefrontCache $cache): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'), $cache);
        }

        $all = Category::query()->get(['id', 'parent_id', 'name', 'slug', 'status'])->keyBy('id');
        $active = $all->filter(fn (Category $category): bool => $category->status === CategoryStatus::ACTIVE);
        $bySlug = $active->keyBy('slug');

        // The active supplier trees.
        $supplier = [];
        $frontier = $active->filter(fn (Category $category): bool => $category->parent_id === null && in_array($category->slug, SupplierCategoryMap::ROOT_SLUGS, true))->keys()->all();

        while ($frontier !== []) {
            foreach ($frontier as $id) {
                $supplier[$id] = $active[$id];
            }

            $frontier = $active->filter(fn (Category $category): bool => isset($supplier[$category->parent_id]) && ! isset($supplier[$category->id]))->keys()->all();
        }

        $mapping = SupplierCategoryMap::categories();
        $newSlugs = array_column(SupplierCategoryMap::newCategories(), 'slug');
        $errors = [];

        foreach (SupplierCategoryMap::newCategories() as $new) {
            $existing = $all->firstWhere('slug', $new['slug']);
            $parent = $new['parent'] === null ? null : ($bySlug[$new['parent']] ?? null);

            if ($new['parent'] !== null && $parent === null && ! in_array($new['parent'], $newSlugs, true)) {
                $errors[] = 'NEW_PARENT_MISSING '.$new['slug'].' parent='.$new['parent'];
            }

            // A category from an earlier run is reused only if it is the same one; any other owner of the slug blocks.
            $sameParent = $new['parent'] === null ? $existing?->parent_id === null : $parent !== null && $existing?->parent_id === $parent->id;

            if ($existing !== null && ! ($existing->status === CategoryStatus::ACTIVE && $existing->name === $new['name'] && $sameParent)) {
                $errors[] = 'NEW_SLUG_TAKEN '.$new['slug'];
            }
        }

        foreach ($supplier as $category) {
            $map = $mapping[$category->slug] ?? null;

            if ($map === null) {
                $errors[] = 'UNMAPPED '.$category->slug;
            } elseif (! isset($bySlug[$map['target']]) && ! in_array($map['target'], $newSlugs, true)) {
                $errors[] = 'TARGET_MISSING '.$category->slug.' -> '.$map['target'];
            } elseif (isset($bySlug[$map['target']], $supplier[$bySlug[$map['target']]->id])) {
                $errors[] = 'TARGET_IS_SUPPLIER '.$category->slug.' -> '.$map['target'];
            }
        }

        foreach (SupplierCategoryMap::productOverrides() as $product => $target) {
            if (! isset($bySlug[$target]) && ! in_array($target, $newSlugs, true)) {
                $errors[] = 'OVERRIDE_TARGET_MISSING '.$product.' -> '.$target;
            }
        }

        // Every product link into the supplier trees, and each product's other active links.
        $links = DB::table('category_product')->whereIn('category_id', array_keys($supplier))->get();
        $productIds = $links->pluck('product_id')->unique()->values()->all();
        $productSlugs = DB::table('products')->whereIn('id', $productIds)->pluck('slug', 'id');
        $allLinks = DB::table('category_product')->whereIn('product_id', $productIds)->get()->groupBy('product_id');
        $plan = [];
        $overridden = 0;

        foreach ($productIds as $productId) {
            $productLinks = $allLinks[$productId];
            $supplierLinks = $productLinks->filter(fn ($link): bool => isset($supplier[$link->category_id]));
            $ownLinks = $productLinks->filter(fn ($link): bool => ! isset($supplier[$link->category_id]) && isset($active[$link->category_id]));
            $linked = $supplierLinks->pluck('category_id')->all();
            // The deepest supplier categories: a link to a parent whose child is also linked adds nothing.
            $deepest = array_values(array_filter($linked, fn (int $id): bool => ! collect($linked)->contains(fn (int $other): bool => $all[$other]->parent_id === $id)));
            $override = SupplierCategoryMap::productOverrides()[(string) $productSlugs[$productId]] ?? null;
            $targets = [];

            if ($override !== null) {
                $targets[] = $override;
                $overridden++;
            } else {
                foreach ($deepest as $id) {
                    $map = $mapping[$all[$id]->slug] ?? null;

                    if ($map !== null && $map['move'] && ! in_array($map['target'], $targets, true)) {
                        $targets[] = $map['target'];
                    }
                }
            }

            if ($targets === [] && $ownLinks->isEmpty()) {
                $errors[] = 'UNPLACED '.$productSlugs[$productId];

                continue;
            }

            $primaryLink = $productLinks->firstWhere('is_primary', true);
            $keepsPrimary = $primaryLink !== null && ! isset($supplier[$primaryLink->category_id]) && isset($active[$primaryLink->category_id]);
            $primaryTarget = null;

            if (! $keepsPrimary) {
                $fromPrimary = $primaryLink !== null && isset($supplier[$primaryLink->category_id]) ? ($mapping[$all[$primaryLink->category_id]->slug] ?? null) : null;
                $primaryTarget = $override
                    ?? ($fromPrimary !== null && $fromPrimary['move'] && in_array($fromPrimary['target'], $targets, true) ? $fromPrimary['target'] : null)
                    ?? $targets[0]
                    ?? null;
            }

            $plan[$productId] = [
                'targets' => $targets,
                'primary_target' => $primaryTarget,
                'primary_own' => $keepsPrimary || $primaryTarget !== null ? null : (int) $ownLinks->first()->category_id,
            ];
        }

        $this->line('=== MAP SUPPLIER CATEGORIES ===');

        foreach (SupplierCategoryMap::newCategories() as $new) {
            $this->line(sprintf('NEW %s name="%s" parent=%s%s', $new['slug'], $new['name'], $new['parent'] ?? '-', $all->firstWhere('slug', $new['slug']) !== null ? ' (exists)' : ''));
        }

        $perTarget = [];

        foreach ($plan as $placement) {
            foreach ($placement['targets'] as $target) {
                $perTarget[$target] = ($perTarget[$target] ?? 0) + 1;
            }
        }

        ksort($perTarget);

        foreach ($perTarget as $target => $count) {
            $this->line(sprintf('PLACE %s products=%d', $target, $count));
        }

        foreach ($errors as $error) {
            $this->line('ERROR '.$error);
        }

        $toCreate = array_values(array_filter(SupplierCategoryMap::newCategories(), fn (array $new): bool => $all->firstWhere('slug', $new['slug']) === null));
        $this->line(sprintf('SUPPLIER_CATEGORIES=%d NEW_CATEGORIES=%d PRODUCTS=%d OVERRIDES=%d ERRORS=%d', count($supplier), count($toCreate), count($plan), $overridden, count($errors)));

        if ($errors !== []) {
            $this->line('CATALOGUE_MAP_SUPPLIER_CATEGORIES=BLOCKED');

            return self::FAILURE;
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($supplier === []) {
            $this->line('CATALOGUE_MAP_SUPPLIER_CATEGORIES_WRITE=PASS');

            return self::SUCCESS;
        }

        $backupPath = 'catalogue-repairs/map-supplier-categories-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        $backup = [
            'categories_before' => DB::table('categories')->whereIn('id', array_keys($supplier))->get()->map(fn ($row) => (array) $row)->all(),
            'created_category_ids' => [],
            'product_ids' => $productIds,
            'links_before' => DB::table('category_product')->whereIn('product_id', $productIds)->get(['product_id', 'category_id', 'is_primary'])->map(fn ($row) => (array) $row)->all(),
        ];
        Storage::disk('local')->put($backupPath, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        [$created, $added] = DB::transaction(function () use ($toCreate, $bySlug, $plan, $supplier): array {
            $ids = $bySlug->map(fn (Category $category): int => $category->id)->all();
            $created = [];

            foreach ($toCreate as $new) {
                $category = Category::query()->create([
                    'parent_id' => $new['parent'] === null ? null : $ids[$new['parent']],
                    'name' => $new['name'],
                    'slug' => $new['slug'],
                    'status' => CategoryStatus::ACTIVE,
                ]);
                $ids[$new['slug']] = $category->id;
                $created[] = $category->id;
            }

            $added = 0;

            foreach ($plan as $productId => $placement) {
                DB::table('category_product')->where('product_id', $productId)->whereIn('category_id', array_keys($supplier))->delete();

                $primaryId = match (true) {
                    $placement['primary_target'] !== null => $ids[$placement['primary_target']],
                    $placement['primary_own'] !== null => $placement['primary_own'],
                    default => null,
                };

                if ($primaryId !== null) {
                    DB::table('category_product')->where('product_id', $productId)->update(['is_primary' => false]);
                }

                foreach ($placement['targets'] as $target) {
                    $categoryId = $ids[$target];
                    $isPrimary = $categoryId === $primaryId;

                    if (DB::table('category_product')->where('product_id', $productId)->where('category_id', $categoryId)->exists()) {
                        if ($isPrimary) {
                            DB::table('category_product')->where('product_id', $productId)->where('category_id', $categoryId)->update(['is_primary' => true]);
                        }

                        continue;
                    }

                    DB::table('category_product')->insert(['product_id' => $productId, 'category_id' => $categoryId, 'is_primary' => $isPrimary, 'created_at' => now(), 'updated_at' => now()]);
                    $added++;
                }

                if ($primaryId !== null && ! in_array($primaryId, array_map(fn (string $target): int => $ids[$target], $placement['targets']), true)) {
                    DB::table('category_product')->where('product_id', $productId)->where('category_id', $primaryId)->update(['is_primary' => true]);
                }
            }

            Category::query()->whereKey(array_keys($supplier))->update(['status' => CategoryStatus::ARCHIVED->value]);

            return [$created, $added];
        });

        $backup['created_category_ids'] = $created;
        Storage::disk('local')->put($backupPath, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->line('BACKUP='.$backupPath);
        $this->line(sprintf('CREATED=%d LINKS_ADDED=%d ARCHIVED=%d', count($created), $added, count($supplier)));
        $this->line('CATALOGUE_MAP_SUPPLIER_CATEGORIES_WRITE=PASS');

        return self::SUCCESS;
    }

    private function rollback(string $backupPath, StorefrontCache $cache): int
    {
        if (! Storage::disk('local')->exists($backupPath)) {
            $this->error('BACKUP_MISSING '.$backupPath);

            return self::FAILURE;
        }

        $backup = json_decode(Storage::disk('local')->get($backupPath), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($backup): void {
            DB::table('category_product')->whereIn('product_id', $backup['product_ids'])->delete();
            DB::table('category_product')->insert(array_map(fn (array $row): array => $row + ['created_at' => now(), 'updated_at' => now()], $backup['links_before']));

            foreach ($backup['categories_before'] as $row) {
                $id = $row['id'];
                unset($row['id']);
                DB::table('categories')->where('id', $id)->update($row);
            }

            // Categories the write created, children first; anything linked to them since goes with them.
            $created = array_reverse($backup['created_category_ids']);
            DB::table('category_product')->whereIn('category_id', $created)->delete();

            foreach ($created as $id) {
                DB::table('categories')->where('parent_id', $id)->whereNotIn('id', $created)->update(['parent_id' => null]);
                DB::table('categories')->where('id', $id)->delete();
            }
        });

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->line(sprintf('RESTORED_LINKS=%d RESTORED_CATEGORIES=%d DELETED_CATEGORIES=%d', count($backup['links_before']), count($backup['categories_before']), count($backup['created_category_ids'])));
        $this->line('CATALOGUE_MAP_SUPPLIER_CATEGORIES_ROLLBACK=PASS');

        return self::SUCCESS;
    }
}
