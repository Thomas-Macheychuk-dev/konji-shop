<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CategoryStatus;
use App\Models\Category;
use App\Services\Storefront\StorefrontCache;
use App\Support\Catalogue\DuplicateCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Folds duplicate categories into the one they repeat (see DuplicateCategory): numbered copies into their
 * original, supplier "Nowości" categories into their parent. A folded category's products move to the
 * target (its primary flag with them), its remaining subcategories move under the target, and it is
 * archived; its URL then redirects to the target.
 *
 * Previews by default. --write records every touched category and product link first, so --rollback
 * restores both tables exactly.
 */
final class FoldDuplicateCategoriesCommand extends Command
{
    protected $signature = 'catalogue:fold-duplicate-categories
        {--write : Apply the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore the categories and product links recorded in a backup written by --write.}';

    protected $description = 'Preview, apply or roll back folding numbered copies and "Nowości" categories into the category they repeat.';

    public function handle(StorefrontCache $cache): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'), $cache);
        }

        $categories = Category::query()->where('status', CategoryStatus::ACTIVE->value)->get()->keyBy('id');
        $direct = [];

        foreach ($categories as $category) {
            if (($original = DuplicateCategory::originalOf($category)) !== null) {
                $direct[$category->id] = ['to' => $original->id, 'reason' => 'copy'];
            } elseif (DuplicateCategory::isNews($category) && isset($categories[$category->parent_id])) {
                $direct[$category->id] = ['to' => (int) $category->parent_id, 'reason' => 'news'];
            }
        }

        // A target that is folded itself hands its products on, so each category goes straight to the end of the chain.
        $plan = [];

        foreach ($direct as $id => $fold) {
            $target = $fold['to'];
            $seen = [$id => true];

            while (isset($direct[$target]) && ! isset($seen[$target])) {
                $seen[$target] = true;
                $target = $direct[$target]['to'];
            }

            if (! isset($direct[$target])) {
                $plan[$id] = ['to' => $target, 'reason' => $fold['reason']];
            }
        }

        $links = DB::table('category_product')->whereIn('category_id', array_keys($plan))->get();
        $children = $categories->filter(fn (Category $category): bool => isset($plan[$category->parent_id]) && ! isset($plan[$category->id]));

        $this->line('=== FOLD DUPLICATE CATEGORIES ===');

        foreach ($plan as $id => $fold) {
            $category = $categories[$id];
            $target = $categories[$fold['to']];
            $this->line(sprintf(
                'FOLD %s -> %s reason=%s name="%s" products=%d subcategories=%d',
                $category->slug,
                $target->slug,
                $fold['reason'],
                $category->name,
                $links->where('category_id', $id)->count(),
                $children->filter(fn (Category $child): bool => (int) $child->parent_id === $id)->count(),
            ));
        }

        $productIds = $links->pluck('product_id')->unique()->values()->all();
        $this->line(sprintf('FOLDED=%d COPIES=%d NEWS=%d PRODUCTS=%d SUBCATEGORIES_MOVED=%d', count($plan), count(array_filter($plan, fn ($f) => $f['reason'] === 'copy')), count(array_filter($plan, fn ($f) => $f['reason'] === 'news')), count($productIds), $children->count()));

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($plan === []) {
            $this->line('CATALOGUE_FOLD_DUPLICATE_CATEGORIES_WRITE=PASS');

            return self::SUCCESS;
        }

        $touchedCategoryIds = [...array_keys($plan), ...$children->keys()->all()];
        $backup = [
            'categories_before' => DB::table('categories')->whereIn('id', $touchedCategoryIds)->get()->map(fn ($row) => (array) $row)->all(),
            'product_ids' => $productIds,
            'links_before' => DB::table('category_product')->whereIn('product_id', $productIds)->get(['product_id', 'category_id', 'is_primary'])->map(fn ($row) => (array) $row)->all(),
        ];
        $backupPath = 'catalogue-repairs/fold-duplicate-categories-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        Storage::disk('local')->put($backupPath, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $moved = DB::transaction(function () use ($plan, $links, $children): int {
            $moved = 0;

            foreach ($links as $link) {
                $target = $plan[$link->category_id]['to'];
                $existing = DB::table('category_product')->where('product_id', $link->product_id)->where('category_id', $target)->first();

                if ($existing === null) {
                    DB::table('category_product')->insert(['product_id' => $link->product_id, 'category_id' => $target, 'is_primary' => (bool) $link->is_primary, 'created_at' => now(), 'updated_at' => now()]);
                    $moved++;
                } elseif ($link->is_primary) {
                    DB::table('category_product')->where('product_id', $link->product_id)->where('category_id', $target)->update(['is_primary' => true]);
                }
            }

            DB::table('category_product')->whereIn('category_id', array_keys($plan))->delete();

            foreach ($children as $child) {
                $child->update(['parent_id' => $plan[$child->parent_id]['to']]);
            }

            Category::query()->whereKey(array_keys($plan))->update(['status' => CategoryStatus::ARCHIVED->value]);

            return $moved;
        });

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->line('BACKUP='.$backupPath);
        $this->line(sprintf('ARCHIVED=%d LINKS_ADDED=%d SUBCATEGORIES_MOVED=%d', count($plan), $moved, $children->count()));
        $this->line('CATALOGUE_FOLD_DUPLICATE_CATEGORIES_WRITE=PASS');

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
        });

        $cache->bump(StorefrontCache::NAMESPACE_CATALOGUE);
        $cache->bump(StorefrontCache::NAMESPACE_NAVIGATION);

        $this->line(sprintf('RESTORED_LINKS=%d RESTORED_CATEGORIES=%d', count($backup['links_before']), count($backup['categories_before'])));
        $this->line('CATALOGUE_FOLD_DUPLICATE_CATEGORIES_ROLLBACK=PASS');

        return self::SUCCESS;
    }
}
