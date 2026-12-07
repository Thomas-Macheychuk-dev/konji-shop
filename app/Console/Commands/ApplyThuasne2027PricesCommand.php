<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesVariantPriceChanges;
use App\Enums\VatRate;
use App\Models\Product;
use App\Services\OldShop\OldShopProductImporter;
use Illuminate\Console\Command;

/**
 * Prices Thuasne products from Thuasne Polska's 2027 wholesale list (valid from 1 January 2027): wholesale net
 * ("Cena Partner") plus VAT plus 20%, in whole złoty, but never below the current price (owner, 7 December 2026).
 *
 * The Thuasne products came from the old ortezka.pl shop at its prices (Krzysztof, 16 November 2026). The wholesale
 * prices are frozen in resources/import-data/thuasne/prices-2027.json, keyed by the old-shop external id. Where the
 * list states the VAT of a section (home care, breast care), "vat" sets it; other products keep their VAT. Where the
 * list prices sizes differently (Argicalm), "variants" gives the net per old-shop combination id. Products not in
 * the list (Venoflex, Vermeiren beds and wheelchairs, discontinued models) keep their prices.
 */
final class ApplyThuasne2027PricesCommand extends Command
{
    use WritesVariantPriceChanges;

    public const TABLE = 'import-data/thuasne/prices-2027.json';

    public const MARKUP_PERCENT = 20;

    protected $signature = 'thuasne:apply-2027-prices
        {--write : Apply the price changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore the prices from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back Thuasne prices at the 2027 wholesale net + VAT + 20%, never lower than now.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackChanges((string) $this->option('rollback')) ? self::SUCCESS : self::FAILURE;
        }

        $table = json_decode((string) file_get_contents(resource_path(self::TABLE)), true, flags: JSON_THROW_ON_ERROR);
        $entries = $table['products'];
        $products = Product::query()
            ->where('external_source', OldShopProductImporter::SOURCE)
            ->whereIn('external_id', array_keys($entries))
            ->with('variants')
            ->orderBy('name')
            ->get();
        $found = [];
        $changes = [];
        $unchanged = 0;
        $vatChanges = 0;
        $up = 0;
        $kept = 0;
        $summary = [];

        foreach ($products as $product) {
            $entry = $entries[$product->external_id];
            $found[$product->external_id] = true;
            $old = [];
            $new = [];
            $oldVat = [];
            $newVat = [];

            foreach ($product->variants as $variant) {
                $currentVat = $variant->vat_rate instanceof VatRate ? $variant->vat_rate->value : null;
                $vat = isset($entry['vat']) ? VatRate::from((int) $entry['vat']) : ($variant->vat_rate instanceof VatRate ? $variant->vat_rate : VatRate::VAT_8);
                $listGross = self::shopGross(self::listNet($entry, (string) $variant->external_variant_id), $vat);
                // Never lower: where the old shop charged more than the list price + 20%, its price stays.
                $gross = max($listGross, (int) $variant->price_gross_amount);

                if ($gross > $listGross) {
                    $kept++;
                }

                $old[] = $variant->price_gross_amount;
                $new[] = $gross;
                $oldVat[$currentVat ?? 'none'] = true;
                $newVat[$vat->value] = true;

                if ($variant->price_gross_amount === $gross && $currentVat === $vat->value) {
                    $unchanged++;

                    continue;
                }

                if ($currentVat !== $vat->value) {
                    $vatChanges++;
                }

                if ($gross > (int) $variant->price_gross_amount) {
                    $up++;
                }

                $changes[] = [
                    'variant_id' => $variant->id,
                    'product_id' => $product->id,
                    'label' => 'variant='.$variant->id.' '.$product->name.' ['.$variant->sku.']',
                    'old_net' => $variant->price_net_amount === null ? null : (int) $variant->price_net_amount,
                    'old_gross' => $variant->price_gross_amount,
                    'old_vat' => $currentVat,
                    'new_net' => $vat->netFromGross($gross),
                    'new_gross' => $gross,
                    'new_vat' => $vat->value,
                ];
            }

            if ($new !== []) {
                $summary[] = sprintf(
                    'PRODUCT #%d %s (%s): %s -> %s, VAT %s -> %s, %d variants',
                    $product->id,
                    $product->name,
                    $entry['list'],
                    $this->range($old),
                    $this->range($new),
                    $this->rates($oldVat),
                    $this->rates($newVat),
                    count($new),
                );
            }
        }

        $this->line('=== THUASNE PRICES 2027 (wholesale net + VAT + '.self::MARKUP_PERCENT.'%, never lower) ===');
        $this->line(sprintf('LISTED_PRODUCTS=%d IN_SHOP=%d PRICE_CHANGES=%d UP=%d KEPT_HIGHER=%d VAT_CHANGES=%d ALREADY_CURRENT=%d', count($entries), count($found), count($changes), $up, $kept, $vatChanges, $unchanged));

        foreach ($summary as $line) {
            $this->line($line);
        }

        foreach (array_diff(array_keys($entries), array_keys($found)) as $externalId) {
            $this->warn('NOT_IN_SHOP '.$externalId.' '.$entries[$externalId]['list']);
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($changes !== []) {
            $this->writeChangesWithBackup('thuasne-prices-2027', $changes, ['table' => self::TABLE]);
        }

        return self::SUCCESS;
    }

    /**
     * The list net for a variant: the per-combination net when the list prices sizes differently, else the product's.
     *
     * @param  array{net: int|float, variants?: array<string, int|float>}  $entry
     */
    public static function listNet(array $entry, string $externalVariantId): float
    {
        foreach ($entry['variants'] ?? [] as $combinationId => $net) {
            if (str_ends_with($externalVariantId, '-'.$combinationId)) {
                return (float) $net;
            }
        }

        return (float) $entry['net'];
    }

    /** Wholesale net in złoty to the shop's gross price in grosze: net x (1 + VAT) x 1.20, rounded to whole złoty. */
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
        $min = $this->money(min($amounts));
        $max = $this->money(max($amounts));

        return $min === $max ? $min : $min.'-'.$max;
    }

    /**
     * @param  array<int|string, true>  $rates
     */
    private function rates(array $rates): string
    {
        return implode('/', array_map(fn (int|string $rate): string => $rate.'%', array_keys($rates)));
    }
}
