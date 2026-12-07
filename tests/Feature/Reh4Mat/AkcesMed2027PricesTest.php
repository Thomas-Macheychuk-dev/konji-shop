<?php

use App\Console\Commands\ApplyAkcesMed2027PricesCommand;
use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

it('prices Akces-Med products at the 2027 list net plus VAT plus 20% in whole złoty, never lower', function (): void {
    // Stolik na kolana (5588): unpriced drafts; sizes 1-2 are 420 zł net -> 544 zł, sizes 3-5 are 460 zł net -> 596 zł.
    $table = akcesMedProduct('5588', 'Stolik na kolana');
    $archived = akcesMedVariant($table, 'REH4MAT-5588', null, ProductVariantStatus::ARCHIVED);
    $tableSmall = akcesMedVariant($table, 'REH4MAT-5588-1', null);
    $tableLarge = akcesMedVariant($table, 'REH4MAT-5588-5', null);
    // BodyMap N (1672): size 1 is 1023 net -> 1326 zł, below the 1422 zł it sells at, so it stays; size 2 is
    // 1600 net -> 2074 zł.
    $cushion = akcesMedProduct('1672', 'BodyMap® N – Poduszka korygująca ustawienie stóp');
    $cushionSmall = akcesMedVariant($cushion, 'REH4MAT-1672-1', 142200, ProductVariantStatus::ACTIVE);
    $cushionLarge = akcesMedVariant($cushion, 'REH4MAT-1672-2', 142200, ProductVariantStatus::ACTIVE);
    // P-SS-01 is sold as one variant while the list prices three sizes, so it is not in the table.
    $separator = akcesMedProduct('p-ss-01', 'P-SS-01 Separator kończyn dolnych');
    $unlisted = akcesMedVariant($separator, 'P-SS-01', 29974, ProductVariantStatus::ACTIVE);

    expect(ApplyAkcesMed2027PricesCommand::shopGross(420, VatRate::VAT_8))->toBe(54400)
        ->and(ApplyAkcesMed2027PricesCommand::shopGross(1600, VatRate::VAT_8))->toBe(207400);

    $this->artisan('akcesmed:apply-2027-prices')
        ->expectsOutputToContain('IN_SHOP=2 PRICE_CHANGES=3 NEW=2 UP=1 KEPT_HIGHER=1 ALREADY_CURRENT=0')
        ->expectsOutputToContain('BodyMap® N – Poduszka korygująca ustawienie stóp (BodyMap N, p. 96): 1422.00 -> 1422.00-2074.00, 2 variants')
        ->expectsOutputToContain('VARIANT_NOT_FOUND Stolik na kolana REH4MAT-5588-2')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($tableSmall->fresh()->price_gross_amount)->toBeNull();

    $this->artisan('akcesmed:apply-2027-prices', ['--write' => true])->expectsOutputToContain('WRITTEN_PRICES=3')->assertSuccessful();

    expect($tableSmall->fresh()->price_gross_amount)->toBe(54400)
        ->and($tableSmall->fresh()->price_net_amount)->toBe(VatRate::VAT_8->netFromGross(54400))
        ->and($tableLarge->fresh()->price_gross_amount)->toBe(59600)
        ->and($archived->fresh()->price_gross_amount)->toBeNull()
        ->and($cushionSmall->fresh()->price_gross_amount)->toBe(142200)
        ->and($cushionLarge->fresh()->price_gross_amount)->toBe(207400)
        ->and($unlisted->fresh()->price_gross_amount)->toBe(29974);

    // The newly priced drafts go on sale through the usual Reh4Mat activation.
    $this->artisan('reh4mat:activate-variants', ['--write' => true])->expectsOutputToContain('ACTIVATED=2')->assertSuccessful();

    expect($tableSmall->fresh()->status)->toBe(ProductVariantStatus::ACTIVE)
        ->and($archived->fresh()->status)->toBe(ProductVariantStatus::ARCHIVED);

    $this->artisan('akcesmed:apply-2027-prices')->expectsOutputToContain('PRICE_CHANGES=0 NEW=0 UP=0 KEPT_HIGHER=1 ALREADY_CURRENT=3')->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->first(fn (string $path): bool => str_contains($path, 'akces-med'));
    $this->artisan('akcesmed:apply-2027-prices', ['--rollback' => $backup])->expectsOutputToContain('RESTORED_PRICES=3 OF 3')->assertSuccessful();

    expect($tableSmall->fresh()->price_gross_amount)->toBeNull()
        ->and($cushionLarge->fresh()->price_gross_amount)->toBe(142200);
});

it('keeps every table entry matched to a real list price and page', function (): void {
    $table = json_decode((string) file_get_contents(resource_path(ApplyAkcesMed2027PricesCommand::TABLE)), true, flags: JSON_THROW_ON_ERROR);

    expect($table['effective_from'])->toBe('2027-01-01')
        ->and($table['products'])->toHaveCount(65)
        ->and(collect($table['products'])->pluck('external_id')->duplicates())->toBeEmpty();

    foreach ($table['products'] as $entry) {
        expect($entry['page'])->toBeGreaterThanOrEqual(77)->toBeLessThanOrEqual(157)
            ->and($entry['variants'])->not->toBeEmpty();

        foreach ($entry['variants'] as $net) {
            expect($net)->toBeInt()->toBeGreaterThan(0);
        }
    }
});

function akcesMedProduct(string $externalId, string $name): Product
{
    return Product::query()->create(['external_source' => 'reh4mat', 'external_id' => $externalId, 'name' => $name, 'slug' => 'akces-'.$externalId, 'status' => ProductStatus::ACTIVE]);
}

function akcesMedVariant(Product $product, string $sku, ?int $grossAmount, ProductVariantStatus $status = ProductVariantStatus::DRAFT): ProductVariant
{
    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => strtolower($sku),
        'sku' => $sku,
        'status' => $status,
        'price_net_amount' => $grossAmount === null ? null : VatRate::VAT_8->netFromGross($grossAmount),
        'price_gross_amount' => $grossAmount,
        'currency' => Currency::PLN,
        'vat_rate' => VatRate::VAT_8,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => in_array($sku, ['REH4MAT-5588-1', 'REH4MAT-1672-1', 'P-SS-01'], true),
    ]);
}
