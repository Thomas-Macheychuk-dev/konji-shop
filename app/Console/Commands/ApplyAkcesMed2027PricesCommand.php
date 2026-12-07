<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesVariantPriceChanges;
use App\Enums\ProductVariantStatus;
use App\Enums\VatRate;
use App\Models\Product;
use Illuminate\Console\Command;

/**
 * Prices the Reh4Mat positioning products made by Akces-Med (BodyMap, FlexPoint, StabiloBed, the lap table) from
 * Akces-Med's list valid from 1 January 2027: list net plus VAT plus 20%, in whole złoty, never below the current
 * price (owner, 7 December 2026).
 *
 * These products came in through the Reh4Mat import; Reh4Mat's own price list does not cover them, so half had no
 * price and the rest were priced from other shops (reh4mat:apply-online-prices). The list nets are frozen in
 * resources/import-data/akces-med/prices-2027.json per variant SKU, matched size for size. Unpriced products the shop
 * sold as one variant are split first into the list's sizes (reh4mat:sync-size-variants with
 * --sizes=import-data/akces-med/size-variants-2027.json); priced one-variant products and BodyMap M (priced per
 * order) are left out. Archived variants are never touched. Run reh4mat:activate-variants afterwards to put newly
 * priced drafts on sale.
 */
final class ApplyAkcesMed2027PricesCommand extends Command
{
    use WritesVariantPriceChanges;

    public const TABLE = 'import-data/akces-med/prices-2027.json';

    public const MARKUP_PERCENT = 20;

    protected $signature = 'akcesmed:apply-2027-prices
        {--write : Apply the price changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore the prices from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back Akces-Med prices at the 2027 list net + VAT + 20%, never lower than now.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackChanges((string) $this->option('rollback')) ? self::SUCCESS : self::FAILURE;
        }

        $table = json_decode((string) file_get_contents(resource_path(self::TABLE)), true, flags: JSON_THROW_ON_ERROR);
        $entries = collect($table['products'])->keyBy('external_id');
        $products = Product::query()
            ->where('external_source', 'reh4mat')
            ->whereIn('external_id', $entries->keys()->all())
            ->with('variants')
            ->orderBy('name')
            ->get();
        $found = [];
        $changes = [];
        $missingVariants = [];
        $counts = ['new' => 0, 'up' => 0, 'kept' => 0, 'current' => 0];
        $summary = [];

        foreach ($products as $product) {
            $entry = $entries[$product->external_id];
            $found[$product->external_id] = true;
            $old = [];
            $new = [];

            foreach ($entry['variants'] as $sku => $net) {
                $variant = $product->variants->first(fn ($variant): bool => $variant->sku === $sku && $variant->status !== ProductVariantStatus::ARCHIVED);

                if ($variant === null) {
                    $missingVariants[] = $entry['model'].' '.$sku;

                    continue;
                }

                $vat = $variant->vat_rate instanceof VatRate ? $variant->vat_rate : VatRate::VAT_8;
                $listGross = self::shopGross((float) $net, $vat);
                // Never lower: where the shop already charges more than the list price + 20%, its price stays.
                $gross = max($listGross, (int) $variant->price_gross_amount);
                $old[] = $variant->price_gross_amount;
                $new[] = $gross;

                if ($variant->price_gross_amount === $gross) {
                    $counts[$gross > $listGross ? 'kept' : 'current']++;

                    continue;
                }

                $counts[$variant->price_gross_amount === null ? 'new' : 'up']++;
                $changes[] = [
                    'variant_id' => $variant->id,
                    'product_id' => $product->id,
                    'label' => 'variant='.$variant->id.' '.$product->name.' ['.$sku.']',
                    'old_net' => $variant->price_net_amount === null ? null : (int) $variant->price_net_amount,
                    'old_gross' => $variant->price_gross_amount,
                    'new_net' => $vat->netFromGross($gross),
                    'new_gross' => $gross,
                ];
            }

            if ($new !== []) {
                $summary[] = sprintf('PRODUCT #%d %s (%s, p. %d): %s -> %s, %d variants', $product->id, $product->name, $entry['model'], $entry['page'], $this->range($old), $this->range($new), count($new));
            }
        }

        $this->line('=== AKCES-MED PRICES 2027 (list net + VAT + '.self::MARKUP_PERCENT.'%, never lower) ===');
        $this->line(sprintf('LISTED_PRODUCTS=%d IN_SHOP=%d PRICE_CHANGES=%d NEW=%d UP=%d KEPT_HIGHER=%d ALREADY_CURRENT=%d', $entries->count(), count($found), count($changes), $counts['new'], $counts['up'], $counts['kept'], $counts['current']));

        foreach ($summary as $line) {
            $this->line($line);
        }

        foreach ($entries->keys()->diff(array_keys($found)) as $externalId) {
            $this->warn('NOT_IN_SHOP '.$externalId.' '.$entries[$externalId]['model']);
        }

        foreach ($missingVariants as $line) {
            $this->warn('VARIANT_NOT_FOUND '.$line);
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($changes !== []) {
            $this->writeChangesWithBackup('akces-med-prices-2027', $changes, ['table' => self::TABLE]);
        }

        return self::SUCCESS;
    }

    /** List net in złoty to the shop's gross price in grosze: net x (1 + VAT) x 1.20, rounded to whole złoty. */
    public static function shopGross(float $net, VatRate $vat): int
    {
        return (int) round($net * $vat->multiplier() * (100 + self::MARKUP_PERCENT) / 100) * 100;
    }

    /**
     * @param  list<int|null>  $amounts
     */
    private function range(array $amounts): string
    {
        $amounts = array_map(fn (?int $amount): int => (int) $amount, $amounts);
        $min = $amounts === [] ? '-' : $this->money(min($amounts));
        $max = $amounts === [] ? '-' : $this->money(max($amounts));

        return $min === $max ? $min : $min.'-'.$max;
    }
}
