<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AttributeDisplayType;
use App\Enums\ProductVariantStatus;
use App\Enums\VatRate;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Reh4Mat\Reh4MatSizeOptions;
use App\Services\Reh4Mat\Reh4MatSizeVariantSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Puts the BodyMap covers, pads and the Velcro option (funkcja samoszczepna) on sale, one variant per cushion
 * model and size.
 *
 * Akces-Med prices each add-on by the BodyMap cushion it is made for, so the Reh4Mat import left them as one
 * unpriced variant. resources/import-data/akces-med/bodymap-addons-2027.json holds the 2027 list nets per model and
 * size; each becomes an active variant with a "Do poduszki" (model) and "Rozmiar" (size) choice, priced at list net
 * + VAT + 20% like akcesmed:apply-2027-prices. The old variants are archived, never deleted, so carts and orders
 * that point at them keep working. Every write is backed up so --rollback can undo it.
 */
final class SyncBodyMapAddonVariantsCommand extends Command
{
    public const TABLE = 'import-data/akces-med/bodymap-addons-2027.json';

    public const MODEL_ATTRIBUTE = 'akcesmed-bodymap-model';

    protected $signature = 'akcesmed:sync-bodymap-addons
        {--write : Create and price the variants after writing a private backup. Otherwise preview only.}
        {--rollback= : Remove the variants created by a --write backup and restore the previous ones.}';

    protected $description = 'Preview, apply or roll back the BodyMap add-on variants (covers, pads, Velcro) per cushion model and size.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'));
        }

        $table = json_decode((string) file_get_contents(resource_path(self::TABLE)), true, flags: JSON_THROW_ON_ERROR);
        $modelOrder = array_keys($table['models']);
        $plans = [];
        $missing = [];

        foreach ($table['addons'] as $addon) {
            $product = Product::query()
                ->where('external_source', 'reh4mat')
                ->where('external_id', $addon['external_id'])
                ->with('variants')
                ->first();
            $template = $product?->variants->firstWhere('external_variant_id', 'reh4mat-'.$addon['external_id'].'-default');

            if ($product === null || $template === null) {
                $missing[] = $addon['code'].' (external id '.$addon['external_id'].')';

                continue;
            }

            $vat = $template->vat_rate instanceof VatRate ? $template->vat_rate : VatRate::VAT_8;
            $options = [];

            foreach ($addon['net'] as $model => $sizes) {
                foreach ($sizes as $size => $net) {
                    $size = (string) $size;
                    $options[] = [
                        'external_variant_id' => 'reh4mat-'.$addon['external_id'].'-opt-bodymap-'.self::slug($model).'-'.self::slug($size),
                        'sku' => $template->sku.'-'.self::skuPart($model).'-'.self::skuPart($size),
                        'model' => (string) $model,
                        'size' => $size,
                        'gross' => ApplyAkcesMed2027PricesCommand::shopGross((float) $net, $vat),
                    ];
                }
            }

            $plans[] = ['addon' => $addon, 'product' => $product, 'template' => $template, 'vat' => $vat, 'options' => $options];
        }

        $this->line('=== BODYMAP ADD-ON VARIANTS (Akces-Med 2027 list net + VAT + '.ApplyAkcesMed2027PricesCommand::MARKUP_PERCENT.'%) ===');
        $this->line(sprintf('ADDONS=%d IN_SHOP=%d VARIANTS=%d', count($table['addons']), count($plans), array_sum(array_map(fn (array $plan): int => count($plan['options']), $plans))));

        foreach ($plans as $plan) {
            $prices = array_column($plan['options'], 'gross');
            $this->line(sprintf(
                'PRODUCT #%d %s: %d variants, %s–%s zł, models %s%s',
                $plan['product']->id,
                $plan['product']->name,
                count($plan['options']),
                number_format(min($prices) / 100, 0, '', ''),
                number_format(max($prices) / 100, 0, '', ''),
                implode(',', array_keys($plan['addon']['net'])),
                $this->alreadyDone($plan) ? ' (already done)' : '',
            ));
        }

        foreach ($missing as $line) {
            $this->warn('NOT_IN_SHOP '.$line);
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        $todo = array_values(array_filter($plans, fn (array $plan): bool => ! $this->alreadyDone($plan)));

        if ($todo === []) {
            $this->info('NOTHING_TO_WRITE');

            return self::SUCCESS;
        }

        $backup = DB::transaction(fn (): array => array_map(fn (array $plan): array => $this->apply($plan, $modelOrder), $todo));

        $backupPath = 'catalogue-repairs/bodymap-addons-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        Storage::disk('local')->put($backupPath, json_encode([
            'command' => $this->getName(),
            'created_at' => now()->toIso8601String(),
            'table' => self::TABLE,
            'products' => $backup,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        $this->info('BACKUP='.$backupPath);
        $this->info('PRODUCTS_WRITTEN='.count($backup));
        $this->info('VARIANTS_CREATED='.array_sum(array_map(fn (array $row): int => count($row['created_variant_ids']), $backup)));
        $this->info('BODYMAP_ADDONS_WRITE=PASS');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function alreadyDone(array $plan): bool
    {
        $live = $plan['product']->variants->filter(fn (ProductVariant $variant): bool => $variant->status !== ProductVariantStatus::ARCHIVED);

        if ($live->count() !== count($plan['options'])) {
            return false;
        }

        foreach ($plan['options'] as $option) {
            $variant = $live->firstWhere('external_variant_id', $option['external_variant_id']);

            if ($variant === null || $variant->status !== ProductVariantStatus::ACTIVE || $variant->price_gross_amount !== $option['gross']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  list<string>  $modelOrder
     * @return array<string, mixed>
     */
    private function apply(array $plan, array $modelOrder): array
    {
        /** @var Product $product */
        $product = $plan['product'];
        /** @var ProductVariant $template */
        $template = $plan['template'];
        /** @var VatRate $vat */
        $vat = $plan['vat'];
        $before = $product->variants()->get()->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => [
            'id' => $variant->id,
            'status' => $variant->status->value,
            'is_default' => (bool) $variant->is_default,
            'price_net_amount' => $variant->price_net_amount === null ? null : (int) $variant->price_net_amount,
            'price_gross_amount' => $variant->price_gross_amount,
        ]]);
        $created = [];
        $kept = [];

        foreach ($plan['options'] as $index => $option) {
            $variant = ProductVariant::withTrashed()
                ->where('product_id', $product->id)
                ->where('external_variant_id', $option['external_variant_id'])
                ->first();

            if ($variant === null) {
                $variant = new ProductVariant(['product_id' => $product->id, 'external_variant_id' => $option['external_variant_id']]);
            } elseif ($variant->trashed()) {
                $variant->restore();
            }

            $isNew = ! $variant->exists;
            $variant->fill([
                'sku' => $isNew ? $this->uniqueSku($option['sku']) : $variant->sku,
                'currency' => $template->currency,
                'vat_rate' => $vat,
                'stock_status' => $template->stock_status,
                'is_default' => $index === 0,
            ]);
            $variant->status = ProductVariantStatus::ACTIVE;
            $variant->price_gross_amount = $option['gross'];
            $variant->price_net_amount = $vat->netFromGross($option['gross']);
            // Saved through the model so storefront cache invalidation observers run.
            $variant->save();
            $variant->attributeValues()->sync([
                $this->modelValue($option['model'], array_search($option['model'], $modelOrder, true))->id,
                $this->sizeValue($option['size'])->id,
            ]);

            if ($isNew) {
                $created[] = $variant->id;
            } else {
                $kept[] = $variant->id;
            }
        }

        $archived = [];

        foreach ($product->variants()->whereKeyNot([...$created, ...$kept])->where('status', '!=', ProductVariantStatus::ARCHIVED->value)->get() as $variant) {
            $variant->status = ProductVariantStatus::ARCHIVED;
            $variant->is_default = false;
            $variant->save();
            $archived[] = $variant->id;
        }

        return [
            'product_id' => $product->id,
            'created_variant_ids' => $created,
            'variants_before' => $before->only([...$kept, ...$archived])->values()->all(),
        ];
    }

    private function rollback(string $backupPath): int
    {
        if (! Storage::disk('local')->exists($backupPath)) {
            $this->error('BACKUP_NOT_FOUND='.$backupPath);

            return self::FAILURE;
        }

        $products = json_decode((string) Storage::disk('local')->get($backupPath), true, flags: JSON_THROW_ON_ERROR)['products'];

        [$removed, $restored] = DB::transaction(function () use ($products): array {
            $removed = 0;
            $restored = 0;

            foreach ($products as $row) {
                foreach (ProductVariant::query()->whereKey($row['created_variant_ids'])->get() as $variant) {
                    $variant->attributeValues()->detach();
                    $variant->delete();
                    $removed++;
                }

                foreach ($row['variants_before'] as $before) {
                    $variant = ProductVariant::query()->find($before['id']);

                    if ($variant === null) {
                        $this->warn('SKIPPED_MISSING variant='.$before['id']);

                        continue;
                    }

                    $variant->status = ProductVariantStatus::from($before['status']);
                    $variant->is_default = $before['is_default'];
                    $variant->price_net_amount = $before['price_net_amount'];
                    $variant->price_gross_amount = $before['price_gross_amount'];
                    $variant->save();
                    $restored++;
                }
            }

            return [$removed, $restored];
        });

        $this->info('VARIANTS_REMOVED='.$removed);
        $this->info('VARIANTS_RESTORED='.$restored);
        $this->info('BODYMAP_ADDONS_ROLLBACK=PASS');

        return self::SUCCESS;
    }

    private function modelValue(string $model, int|false $position): AttributeValue
    {
        $attribute = Attribute::query()->firstOrCreate(
            ['external_attribute_id' => self::MODEL_ATTRIBUTE],
            ['name' => 'Do poduszki', 'slug' => self::MODEL_ATTRIBUTE, 'display_type' => AttributeDisplayType::SELECT],
        );

        return AttributeValue::query()->updateOrCreate(
            ['attribute_id' => $attribute->id, 'external_option_id' => self::MODEL_ATTRIBUTE.'-'.self::slug($model)],
            ['value' => 'BodyMap '.$model, 'slug' => self::slug($model), 'sort_order' => ($position === false ? 99 : $position + 1)],
        );
    }

    /** The shop's Reh4Mat "Rozmiar" choice, the one the BodyMap cushions themselves use. */
    private function sizeValue(string $size): AttributeValue
    {
        $attribute = Attribute::query()->firstOrCreate(
            ['external_attribute_id' => Reh4MatSizeVariantSync::SIZE_ATTRIBUTE],
            ['name' => 'Rozmiar', 'slug' => Reh4MatSizeVariantSync::SIZE_ATTRIBUTE, 'display_type' => AttributeDisplayType::SELECT],
        );

        return AttributeValue::query()->firstOrCreate(
            ['attribute_id' => $attribute->id, 'external_option_id' => Reh4MatSizeVariantSync::SIZE_ATTRIBUTE.'-'.self::slug($size)],
            ['value' => $size, 'slug' => self::slug($size), 'sort_order' => Reh4MatSizeOptions::sortOrder($size)],
        );
    }

    private function uniqueSku(string $sku): string
    {
        $candidate = $sku;
        $suffix = 2;

        while (ProductVariant::withTrashed()->where('sku', $candidate)->exists()) {
            $candidate = $sku.'-'.$suffix++;
        }

        return $candidate;
    }

    /** "A+" -> "a-plus", "1+" -> "1-plus", the way Reh4MatSizeVariantSync slugs sizes. */
    private static function slug(string $value): string
    {
        return Str::slug(str_replace(['/', '+'], [' ', ' plus'], $value));
    }

    private static function skuPart(string $value): string
    {
        return strtoupper(str_replace('+', 'PLUS', $value));
    }
}
