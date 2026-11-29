<?php

use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

it('prices Seni variants at the matopat24 price plus 20% without stacking', function (): void {
    // Seni Super XS 10 szt. costs 19,25 zł on matopat24.
    $variant = seniVariant('24170', 'seni24-24170-26340', 1925, ProductStatus::ACTIVE);
    $other = seniVariant('999999', 'seni24-999999-1', 1000, ProductStatus::ACTIVE);

    $this->artisan('seni:apply-price-markup')
        ->expectsOutputToContain('IN_SHOP=1')
        ->expectsOutputToContain('PRICE_CHANGES=1 ALREADY_CURRENT=0 SKIPPED=0')
        ->expectsOutputToContain('gross 19.25 -> 23.10')
        ->assertSuccessful();

    $this->artisan('seni:apply-price-markup', ['--write' => true])->assertSuccessful();

    expect($variant->fresh()->price_gross_amount)->toBe(2310)
        ->and($variant->fresh()->price_net_amount)->toBe(VatRate::VAT_8->netFromGross(2310))
        ->and($other->fresh()->price_gross_amount)->toBe(1000);

    $this->artisan('seni:apply-price-markup')
        ->expectsOutputToContain('PRICE_CHANGES=0 ALREADY_CURRENT=1')
        ->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();
    $this->artisan('seni:apply-price-markup', ['--rollback' => $backup])->assertSuccessful();

    expect($variant->fresh()->price_gross_amount)->toBe(1925);
});

it('publishes only the Seni products added on 15 November', function (): void {
    $category = Category::query()->create(['name' => 'Seni', 'slug' => 'seni', 'status' => 'active']);
    $added = seniVariant('22104', 'seni24-22104-0', 4241, ProductStatus::DRAFT, $category);
    $otherDraft = seniVariant('123456', 'seni24-123456-1', 1000, ProductStatus::DRAFT, $category);

    $this->artisan('seni24:publish-missing', ['--write' => true])
        ->expectsOutputToContain('PRODUCTS_TO_PUBLISH=1')
        ->assertSuccessful();

    expect($added->product->fresh()->status)->toBe(ProductStatus::ACTIVE)
        ->and($added->fresh()->status)->toBe(ProductVariantStatus::ACTIVE)
        ->and($otherDraft->product->fresh()->status)->toBe(ProductStatus::DRAFT);
});

it('prices Seni Lady Ultra from the TZMO list at 15 pieces plus 20%', function (): void {
    // TZMO: 1,15 zł per Lady Ultra Normal pad -> 17,25 zł for 15 -> 20,70 zł; Extra 1,65 zł -> 24,75 zł -> 29,70 zł.
    $normal = seniVariant('31324', 'seni24-31324-32337', 1448, ProductStatus::DRAFT, vatRate: VatRate::VAT_5);
    $extra = seniVariant('31325', 'seni24-31325-32338', 1998, ProductStatus::DRAFT, vatRate: VatRate::VAT_5);
    $matopat = seniVariant('24170', 'seni24-24170-26340', 1925, ProductStatus::ACTIVE);

    $this->artisan('seni:apply-price-markup', ['--table' => 'import-data/seni24/lady-ultra-2026-11-19.json', '--write' => true])
        ->expectsOutputToContain('TABLE_VARIANTS=2 IN_SHOP=2')
        ->expectsOutputToContain('gross 14.48 -> 20.70')
        ->expectsOutputToContain('gross 19.98 -> 29.70')
        ->assertSuccessful();

    expect($normal->fresh()->price_gross_amount)->toBe(2070)
        ->and($normal->fresh()->price_net_amount)->toBe(VatRate::VAT_5->netFromGross(2070))
        ->and($extra->fresh()->price_gross_amount)->toBe(2970)
        ->and($matopat->fresh()->price_gross_amount)->toBe(1925);
});

it('stops on a missing price table', function (): void {
    $this->artisan('seni:apply-price-markup', ['--table' => 'import-data/seni24/nope.json'])
        ->expectsOutputToContain('TABLE_NOT_FOUND=import-data/seni24/nope.json')
        ->assertFailed();
});

it('publishes only the Seni products of the given list', function (): void {
    $category = Category::query()->create(['name' => 'Seni', 'slug' => 'seni', 'status' => 'active']);
    $ultra = seniVariant('31324', 'seni24-31324-32337', 2070, ProductStatus::DRAFT, $category, VatRate::VAT_5);
    $fromDefaultList = seniVariant('22104', 'seni24-22104-0', 4241, ProductStatus::DRAFT, $category);

    $this->artisan('seni24:publish-missing', ['--list' => 'import-data/seni24/lady-ultra-2026-11-19.txt', '--write' => true])
        ->expectsOutputToContain('PRODUCTS_TO_PUBLISH=1')
        ->assertSuccessful();

    expect($ultra->product->fresh()->status)->toBe(ProductStatus::ACTIVE)
        ->and($ultra->fresh()->status)->toBe(ProductVariantStatus::ACTIVE)
        ->and($fromDefaultList->product->fresh()->status)->toBe(ProductStatus::DRAFT);
});

function seniVariant(string $productId, string $externalVariantId, int $grossAmount, ProductStatus $status, ?Category $category = null, VatRate $vatRate = VatRate::VAT_8): ProductVariant
{
    $product = Product::query()->create([
        'external_source' => 'seni24',
        'external_id' => $productId,
        'name' => 'Seni '.$productId,
        'slug' => 'seni-'.$productId,
        'status' => $status,
    ]);

    if ($category !== null) {
        $product->categories()->attach($category->id, ['is_primary' => true]);
    }

    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => $externalVariantId,
        'sku' => 'SENI-'.$productId,
        'status' => $status === ProductStatus::ACTIVE ? ProductVariantStatus::ACTIVE : ProductVariantStatus::DRAFT,
        'price_net_amount' => $vatRate->netFromGross($grossAmount),
        'price_gross_amount' => $grossAmount,
        'currency' => Currency::PLN,
        'vat_rate' => $vatRate,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => true,
    ])->load('product');
}
