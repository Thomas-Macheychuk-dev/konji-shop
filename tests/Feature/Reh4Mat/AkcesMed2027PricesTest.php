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
        ->and($table['products'])->toHaveCount(94)
        ->and(collect($table['products'])->pluck('external_id')->duplicates())->toBeEmpty();

    foreach ($table['products'] as $entry) {
        expect($entry['page'])->toBeGreaterThanOrEqual(77)->toBeLessThanOrEqual(162)
            ->and($entry['variants'])->not->toBeEmpty();

        foreach ($entry['variants'] as $net) {
            expect($net)->toBeInt()->toBeGreaterThan(0);
        }
    }
});

it('splits unpriced one-variant products into the list sizes, then prices and activates them', function (): void {
    // BodyMap K (540): eight sizes, "1+" being the thicker size 1. FP-45 (pas-mocujacy-hb-fp-45): MINI and MAXI.
    $mattress = akcesMedProduct('540', 'BodyMap® K – Materac stabilizujący');
    $mattressDefault = akcesMedVariant($mattress, 'REH4MAT-540', null, externalVariantId: 'reh4mat-540-default');
    $belt = akcesMedProduct('pas-mocujacy-hb-fp-45', 'FP-45 Pas mocujący HB');
    akcesMedVariant($belt, 'FP-45', null, externalVariantId: 'reh4mat-pas-mocujacy-hb-fp-45-default');
    // TJK strap (1066): length/width sizes as the list writes them, two prices. BM_002 pump (1643): one variant.
    $strap = akcesMedProduct('1066', 'TJK – Taśma jednostronna z klamrą');
    akcesMedVariant($strap, 'REH4MAT-1066', null, externalVariantId: 'reh4mat-1066-default');
    $pump = akcesMedProduct('1643', 'BM_002 Pompka duża ręczna');
    $pumpVariant = akcesMedVariant($pump, 'REH4MAT-1643', null, externalVariantId: 'reh4mat-1643-default');

    $this->artisan('reh4mat:sync-size-variants', ['--sizes' => 'import-data/akces-med/size-variants-2027.json'])
        ->expectsOutputToContain('TO_SPLIT=3 (VARIANTS_TO_CREATE=14)')
        ->expectsOutputToContain('SPLIT product='.$mattress->id.' [active] BodyMap® K – Materac stabilizujący sizes=1,1+,2,2+,3,3+,4,4+')
        ->expectsOutputToContain('SPLIT product='.$strap->id.' [active] TJK – Taśma jednostronna z klamrą sizes=63/2,5,63/3,63/4,63/5')
        ->expectsOutputToContain('NOT_IN_SHOP 334316')
        ->assertSuccessful();

    $this->artisan('reh4mat:sync-size-variants', ['--sizes' => 'import-data/akces-med/size-variants-2027.json', '--write' => true])
        ->expectsOutputToContain('VARIANTS_CREATED=14')
        ->assertSuccessful();

    $variants = $mattress->variants()->with('attributeValues')->where('status', '!=', ProductVariantStatus::ARCHIVED->value)->get();

    expect($variants->pluck('sku')->sort()->values()->all())->toBe(['REH4MAT-540-1', 'REH4MAT-540-1PLUS', 'REH4MAT-540-2', 'REH4MAT-540-2PLUS', 'REH4MAT-540-3', 'REH4MAT-540-3PLUS', 'REH4MAT-540-4', 'REH4MAT-540-4PLUS'])
        ->and($variants->firstWhere('sku', 'REH4MAT-540-1PLUS')->attributeValues->pluck('value')->all())->toBe(['1+'])
        ->and($variants->firstWhere('sku', 'REH4MAT-540-1PLUS')->external_variant_id)->toBe('reh4mat-540-opt-1-plus-any')
        ->and($mattressDefault->fresh()->status)->toBe(ProductVariantStatus::ARCHIVED);

    // 1+ is 1684 zł net -> 1684 x 1.08 x 1.2 = 2182.46 -> 2182 zł; FP-45 MAXI is 750 net -> 972 zł; TJK 63/2,5 is
    // 28 net -> 36 zł and 63/5 is 35 net -> 45 zł; the pump is 182 net -> 236 zł.
    $this->artisan('akcesmed:apply-2027-prices', ['--write' => true])->expectsOutputToContain('WRITTEN_PRICES=15')->assertSuccessful();
    $this->artisan('reh4mat:activate-variants', ['--write' => true])->expectsOutputToContain('ACTIVATED=15')->assertSuccessful();

    expect(ProductVariant::query()->where('sku', 'REH4MAT-540-1PLUS')->sole())
        ->price_gross_amount->toBe(218200)
        ->status->toBe(ProductVariantStatus::ACTIVE)
        ->and(ProductVariant::query()->where('sku', 'FP-45-MAXI')->sole()->price_gross_amount)->toBe(97200)
        ->and(ProductVariant::query()->where('sku', 'REH4MAT-1066-63-2,5')->sole()->price_gross_amount)->toBe(3600)
        ->and(ProductVariant::query()->where('sku', 'REH4MAT-1066-63-5')->sole()->price_gross_amount)->toBe(4500)
        ->and($pumpVariant->fresh()->price_gross_amount)->toBe(23600)
        ->and($pumpVariant->fresh()->status)->toBe(ProductVariantStatus::ACTIVE);

    // Without --sizes the description parser still decides, and these products are not touched again.
    $this->artisan('reh4mat:sync-size-variants')->expectsOutputToContain('TO_SPLIT=0')->assertSuccessful();
});

function akcesMedProduct(string $externalId, string $name): Product
{
    return Product::query()->create(['external_source' => 'reh4mat', 'external_id' => $externalId, 'name' => $name, 'slug' => 'akces-'.$externalId, 'status' => ProductStatus::ACTIVE]);
}

function akcesMedVariant(Product $product, string $sku, ?int $grossAmount, ProductVariantStatus $status = ProductVariantStatus::DRAFT, ?string $externalVariantId = null): ProductVariant
{
    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => $externalVariantId ?? strtolower($sku),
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
