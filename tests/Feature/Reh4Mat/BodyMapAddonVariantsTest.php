<?php

use App\Console\Commands\SyncBodyMapAddonVariantsCommand;
use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Reh4Mat\Reh4MatSizeOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

function bodyMapAddon(string $externalId, string $name): Product
{
    $product = Product::query()->create(['external_source' => 'reh4mat', 'external_id' => $externalId, 'name' => $name, 'slug' => 'addon-'.$externalId, 'status' => ProductStatus::ACTIVE]);
    bodyMapAddonVariant($product, 'reh4mat-'.$externalId.'-default', 'REH4MAT-'.$externalId);

    return $product;
}

function bodyMapAddonVariant(Product $product, string $externalVariantId, string $sku, ProductVariantStatus $status = ProductVariantStatus::DRAFT): ProductVariant
{
    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => $externalVariantId,
        'sku' => $sku,
        'status' => $status,
        'currency' => Currency::PLN,
        'vat_rate' => VatRate::VAT_8,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => true,
    ]);
}

/**
 * @return array<string, string>
 */
function bodyMapAddonChoice(ProductVariant $variant): array
{
    return $variant->attributeValues()->with('attribute')->get()->mapWithKeys(fn ($value) => [$value->attribute->name => $value->value])->all();
}

it('sells each BodyMap add-on per cushion model and size at the 2027 list net + VAT + 20%', function (): void {
    $cover = bodyMapAddon('330', 'PV – Pokrowiec VISmemo™');
    $velcro = bodyMapAddon('4083', 'Funkcja samoszczepna');
    // The anti-slip pad was split earlier into sizes 1-7, which do not say which cushion they fit.
    $pad = bodyMapAddon('7174', 'Podkładka antymigracyjna');
    $pad->variants()->update(['status' => ProductVariantStatus::ARCHIVED, 'is_default' => false]);
    $oldPadSize = bodyMapAddonVariant($pad, 'reh4mat-7174-opt-1-any', 'REH4MAT-7174-1');

    $this->artisan('akcesmed:sync-bodymap-addons')
        ->expectsOutputToContain('ADDONS=8 IN_SHOP=3 VARIANTS=148')
        ->expectsOutputToContain('PV – Pokrowiec VISmemo™: 63 variants, 327–1861 zł, models A,A+,AB,AC,B,B+,C,D,DX,DY,DZ,E,H,K,N,O')
        ->expectsOutputToContain('NOT_IN_SHOP PVN (external id 6110)')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($cover->variants()->count())->toBe(1);

    $this->artisan('akcesmed:sync-bodymap-addons', ['--write' => true])
        ->expectsOutputToContain('VARIANTS_CREATED=148')
        ->expectsOutputToContain('BODYMAP_ADDONS_WRITE=PASS')
        ->assertSuccessful();

    // PV for BodyMap A+ size 1: 353 zł net x 1.08 x 1.20 = 457.49 -> 457 zł.
    $aPlus = ProductVariant::query()->where('sku', 'REH4MAT-330-APLUS-1')->sole();

    expect($aPlus->status)->toBe(ProductVariantStatus::ACTIVE)
        ->and($aPlus->price_gross_amount)->toBe(45700)
        ->and($aPlus->price_net_amount)->toBe(VatRate::VAT_8->netFromGross(45700))
        ->and(bodyMapAddonChoice($aPlus))->toBe(['Do poduszki' => 'BodyMap A+', 'Rozmiar' => '1'])
        ->and(ProductVariant::query()->where('sku', 'REH4MAT-330-K-4PLUS')->sole()->price_gross_amount)->toBe(186100)
        ->and($cover->variants()->where('status', ProductVariantStatus::ACTIVE->value)->count())->toBe(63)
        ->and($cover->variants()->where('external_variant_id', 'reh4mat-330-default')->sole()->status)->toBe(ProductVariantStatus::ARCHIVED);

    // Velcro costs 7% of the cushion: BodyMap A size 1 is 425 zł net -> 29.75 x 1.08 x 1.20 = 38.56 -> 39 zł.
    expect(ProductVariant::query()->where('sku', 'REH4MAT-4083-A-1')->sole()->price_gross_amount)->toBe(3900)
        ->and($velcro->variants()->where('status', ProductVariantStatus::ACTIVE->value)->count())->toBe(46)
        ->and($oldPadSize->fresh()->status)->toBe(ProductVariantStatus::ARCHIVED)
        ->and($pad->variants()->where('status', ProductVariantStatus::ACTIVE->value)->count())->toBe(39)
        ->and(Reh4MatSizeOptions::missingChoice($cover->fresh('variants')))->toBeFalse();

    $this->artisan('akcesmed:sync-bodymap-addons', ['--write' => true])->expectsOutputToContain('NOTHING_TO_WRITE')->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->first(fn (string $path): bool => str_contains($path, 'bodymap-addons'));
    $this->artisan('akcesmed:sync-bodymap-addons', ['--rollback' => $backup])
        ->expectsOutputToContain('VARIANTS_REMOVED=148')
        ->expectsOutputToContain('VARIANTS_RESTORED=3')
        ->assertSuccessful();

    expect($cover->variants()->count())->toBe(1)
        ->and($cover->variants()->sole()->status)->toBe(ProductVariantStatus::DRAFT)
        ->and($oldPadSize->fresh()->status)->toBe(ProductVariantStatus::DRAFT);
});

it('keeps every add-on price on a model and size the list sells', function (): void {
    $table = json_decode((string) file_get_contents(resource_path(SyncBodyMapAddonVariantsCommand::TABLE)), true, flags: JSON_THROW_ON_ERROR);

    expect(collect($table['addons'])->pluck('external_id')->all())->toBe(['330', '6110', '3595', '3597', '6155', '839', '7174', '4083']);

    foreach ($table['addons'] as $addon) {
        foreach ($addon['net'] as $model => $sizes) {
            expect($table['models'])->toHaveKey((string) $model)
                ->and(array_map('strval', array_keys($sizes)))->toBe($table['models'][$model]['sizes']);

            foreach ($sizes as $net) {
                expect($net)->toBeGreaterThan(20)->toBeLessThan(1500);
            }
        }
    }
});
