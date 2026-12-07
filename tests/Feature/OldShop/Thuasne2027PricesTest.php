<?php

use App\Console\Commands\ApplyThuasne2027PricesCommand;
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

it('prices listed Thuasne products at the 2027 wholesale net plus VAT plus 20% in whole złoty, never lower', function (): void {
    // Lombax Original (p4313): 288 zł net at 8% -> 288 x 1.08 x 1.2 = 373.25 -> 373 zł.
    $lombax = thuasne2027Product('p4313', 'Lombax Original wys 21 cm Pas Thuasne');
    $lombaxVariant = thuasne2027Variant($lombax, 'default', 33600);
    // Pokrowiec na rękę (p8255): the list sells it at 23% VAT; it was imported at 8%. 28 x 1.23 x 1.2 = 41.33 -> 41 zł.
    $cover = thuasne2027Product('p8255', 'Pokrowiec na rękę');
    $coverVariant = thuasne2027Variant($cover, 'default', 3500);
    // Argicalm (p8214): sizes priced separately; size 1 (48074) 27 zł -> 35 zł, below the 36 zł it sells at, so
    // it keeps 36 zł; size 4 (48077) 56 zł -> 73 zł.
    $argicalm = thuasne2027Product('p8214', 'Argicalm termiczny okład z gliny');
    $small = thuasne2027Variant($argicalm, '48074', 3600);
    $large = thuasne2027Variant($argicalm, '48077', 7100);
    // Silima SUPER SOFT (p11196): 372 x 1.08 x 1.2 = 482 zł, below the 600 zł it sells at; the price stays but the
    // VAT moves to the list's 8%.
    $prosthesis = thuasne2027Product('p11196', 'Silima® soft & light SUPER SOFT');
    $prosthesisVariant = thuasne2027Variant($prosthesis, 'default', 60000, VatRate::VAT_23);
    // Venoflex is not in the list and keeps its price.
    $venoflex = thuasne2027Product('p9948', 'Venoflex Podkolanówki Damskie – FAST Coton');
    $unlisted = thuasne2027Variant($venoflex, 'default', 16900);

    expect(ApplyThuasne2027PricesCommand::shopGross(288, VatRate::VAT_8))->toBe(37300)
        ->and(ApplyThuasne2027PricesCommand::shopGross(28, VatRate::VAT_23))->toBe(4100);

    $this->artisan('thuasne:apply-2027-prices')
        ->expectsOutputToContain('IN_SHOP=4 PRICE_CHANGES=4 UP=3 KEPT_HIGHER=2 VAT_CHANGES=2 ALREADY_CURRENT=1')
        ->expectsOutputToContain('Argicalm termiczny okład z gliny (Argicalm rozmiar 1-4 720005): 36.00-71.00 -> 36.00-73.00')
        ->expectsOutputToContain('Lombax Original wys 21 cm Pas Thuasne (Lombax Original 0824 03): 336.00 -> 373.00, VAT 8% -> 8%, 1 variants')
        ->expectsOutputToContain('Pokrowiec na rękę (Pokrowiec na rękę W1860 001 002): 35.00 -> 41.00, VAT 8% -> 23%, 1 variants')
        ->expectsOutputToContain('NOT_IN_SHOP p2708')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($lombaxVariant->fresh()->price_gross_amount)->toBe(33600);

    $this->artisan('thuasne:apply-2027-prices', ['--write' => true])->expectsOutputToContain('WRITTEN_PRICES=4')->assertSuccessful();

    expect($lombaxVariant->fresh()->price_gross_amount)->toBe(37300)
        ->and($lombaxVariant->fresh()->price_net_amount)->toBe(VatRate::VAT_8->netFromGross(37300))
        ->and($coverVariant->fresh()->price_gross_amount)->toBe(4100)
        ->and($coverVariant->fresh()->vat_rate)->toBe(VatRate::VAT_23)
        ->and($coverVariant->fresh()->price_net_amount)->toBe(VatRate::VAT_23->netFromGross(4100))
        ->and($small->fresh()->price_gross_amount)->toBe(3600)
        ->and($large->fresh()->price_gross_amount)->toBe(7300)
        ->and($prosthesisVariant->fresh()->price_gross_amount)->toBe(60000)
        ->and($prosthesisVariant->fresh()->vat_rate)->toBe(VatRate::VAT_8)
        ->and($prosthesisVariant->fresh()->price_net_amount)->toBe(VatRate::VAT_8->netFromGross(60000))
        ->and($unlisted->fresh()->price_gross_amount)->toBe(16900);

    $this->artisan('thuasne:apply-2027-prices')->expectsOutputToContain('PRICE_CHANGES=0 UP=0 KEPT_HIGHER=2 VAT_CHANGES=0 ALREADY_CURRENT=5')->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();
    $this->artisan('thuasne:apply-2027-prices', ['--rollback' => $backup])->expectsOutputToContain('RESTORED_PRICES=4 OF 4')->assertSuccessful();

    expect($lombaxVariant->fresh()->price_gross_amount)->toBe(33600)
        ->and($coverVariant->fresh()->price_gross_amount)->toBe(3500)
        ->and($coverVariant->fresh()->vat_rate)->toBe(VatRate::VAT_8)
        ->and($large->fresh()->price_gross_amount)->toBe(7100)
        ->and($prosthesisVariant->fresh()->vat_rate)->toBe(VatRate::VAT_23);
});

function thuasne2027Product(string $externalId, string $name): Product
{
    return Product::query()->create(['external_source' => 'ortezka-old', 'external_id' => $externalId, 'name' => $name, 'slug' => 'thuasne-'.$externalId, 'status' => ProductStatus::ACTIVE]);
}

function thuasne2027Variant(Product $product, string $combination, int $grossAmount, VatRate $vat = VatRate::VAT_8): ProductVariant
{
    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => 'ortezka-old-'.$product->external_id.'-'.$combination,
        'sku' => 'TH-'.$product->external_id.'-'.$combination,
        'status' => ProductVariantStatus::ACTIVE,
        'price_net_amount' => $vat->netFromGross($grossAmount),
        'price_gross_amount' => $grossAmount,
        'currency' => Currency::PLN,
        'vat_rate' => $vat,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => in_array($combination, ['default', '48074'], true),
    ]);
}
