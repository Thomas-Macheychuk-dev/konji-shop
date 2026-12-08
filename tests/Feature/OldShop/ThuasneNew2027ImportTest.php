<?php

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Enums\VatRate;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

it('imports the new 2027 Thuasne products as drafts in the shop categories at the list price + 20%', function (): void {
    $knee = Category::query()->create(['name' => 'Kolano', 'slug' => 'kolano', 'status' => CategoryStatus::ACTIVE]);
    $ankle = Category::query()->create(['name' => 'Kostka i stopa', 'slug' => 'kostka-i-stopa', 'status' => CategoryStatus::ACTIVE]);
    $hand = Category::query()->create(['name' => 'Nadgarstek i dłoń', 'slug' => 'nadgarstek-i-dlon', 'status' => CategoryStatus::ACTIVE]);

    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json', '--dry-run' => true])
        ->expectsOutputToContain('PRODUCTS=6 VARIANTS=33 UNPRICED=0')
        ->expectsOutputToContain('CATEGORY kolano: 3')
        ->expectsOutputToContain('CATEGORY kostka-i-stopa: 2')
        ->expectsOutputToContain('CATEGORY nadgarstek-i-dlon: 1')
        ->assertSuccessful();

    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json', '--no-images' => true])
        ->expectsOutputToContain('IMPORTED=6 FAILED=0')
        ->assertSuccessful();

    $walker = Product::query()->where('external_id', 'thuasne-U09903')->with(['variants', 'categories'])->sole();
    $uni = Product::query()->where('external_id', 'thuasne-U30901')->with(['variants', 'categories'])->sole();
    // OA UltraLight comes in sizes 1-4 for each model: A (right knee outer / left knee inner) and B (the reverse).
    $oa = Product::query()->where('external_id', 'thuasne-2512-01')->with('variants.attributeValues.attribute')->sole();
    $oa3B = $oa->variants->firstWhere('external_variant_id', 'ortezka-old-thuasne-2512-01-3B');

    expect($oa->variants)->toHaveCount(8)
        ->and($oa->variants->pluck('price_gross_amount')->unique()->all())->toBe([10400])
        ->and($oa3B->attributeValues->mapWithKeys(fn ($value) => [$value->attribute->name => $value->value])->all())->toBe(['Rozmiar' => '3', 'Model' => 'B'])
        ->and($oa->description)->toContain('Model A</strong>: ból po zewnętrznej stronie prawego kolana');

    // The thumb glove (2565 01): 55 zł net x 1.08 x 1.20 = 71.28 -> 71 zł, sizes S-L for each hand.
    $glove = Product::query()->where('external_id', 'thuasne-2565-01')->with(['categories', 'variants.attributeValues.attribute'])->sole();

    expect($glove->categories->pluck('id')->all())->toBe([$hand->id])
        ->and($glove->variants)->toHaveCount(6)
        ->and($glove->variants->pluck('price_gross_amount')->unique()->all())->toBe([7100])
        ->and($glove->variants->firstWhere('external_variant_id', 'ortezka-old-thuasne-2565-01-M-L')->attributeValues->mapWithKeys(fn ($value) => [$value->attribute->name => $value->value])->all())->toBe(['Rozmiar' => 'M', 'Strona' => 'Lewa']);

    expect($walker->status)->toBe(ProductStatus::DRAFT)
        ->and($walker->categories->pluck('id')->all())->toBe([$ankle->id])
        ->and($walker->variants)->toHaveCount(5)
        ->and($walker->variants->pluck('price_gross_amount')->unique()->all())->toBe([18800])
        ->and($walker->variants->first()->vat_rate)->toBe(VatRate::VAT_8)
        ->and($uni->categories->pluck('id')->all())->toBe([$knee->id])
        ->and($uni->variants->sole()->sku)->toBe('U30901')
        ->and($uni->variants->sole()->price_gross_amount)->toBe(112900);

    // The import prices match the 2027 rule, so the price command has nothing to change for them.
    $this->artisan('thuasne:apply-2027-prices')
        ->expectsOutputToContain('IN_SHOP=6 PRICE_CHANGES=0 UP=0 KEPT_HIGHER=0 VAT_CHANGES=0 ALREADY_CURRENT=33')
        ->assertSuccessful();
});

it('downloads the photos of hand-added products from the hosts the data file names', function (): void {
    Category::query()->create(['name' => 'Kolano', 'slug' => 'kolano', 'status' => CategoryStatus::ACTIVE]);
    Category::query()->create(['name' => 'Kostka i stopa', 'slug' => 'kostka-i-stopa', 'status' => CategoryStatus::ACTIVE]);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response('', 404)]);

    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json'])
        ->expectsOutputToContain('Image skipped for thuasne-2349-01: https://dxm.mediacenter.thuasne.com/')
        ->expectsOutputToContain('Image skipped for thuasne-U09903: https://www.thuasneusa.com/')
        ->expectsOutputToContain('HTTP request returned status code 404')
        ->doesntExpectOutputToContain('Disallowed image host')
        ->expectsOutputToContain('IMPORTED=6 FAILED=0')
        ->assertSuccessful();
});

it('adds photos to chosen products only, from the repo or the maker, keeping them on sale', function (): void {
    Category::query()->create(['name' => 'Kolano', 'slug' => 'kolano', 'status' => CategoryStatus::ACTIVE]);
    Category::query()->create(['name' => 'Kostka i stopa', 'slug' => 'kostka-i-stopa', 'status' => CategoryStatus::ACTIVE]);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response('', 404)]);

    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json', '--no-images' => true])->assertSuccessful();
    Product::query()->update(['status' => ProductStatus::ACTIVE]);

    // OA UltraLight has no photo online: its three photos come from the repo, packshot first.
    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json', '--only' => ['thuasne-2512-01']])
        ->doesntExpectOutputToContain('Image skipped')
        ->expectsOutputToContain('PRODUCTS=1 VARIANTS=8')
        ->expectsOutputToContain('IMPORTED=1 FAILED=0')
        ->assertSuccessful();

    $brace = Product::query()->where('external_id', 'thuasne-2512-01')->with('images')->sole();
    $main = $brace->images->firstWhere('is_main', true);

    expect($brace->status)->toBe(ProductStatus::ACTIVE)
        ->and($brace->images)->toHaveCount(3)
        ->and($main->source_url)->toBe('resources/import-data/oldshop/images/thuasne-2512-01/1-orteza.jpg')
        ->and($main->mime_type)->toBe('image/jpeg')
        ->and(Storage::disk('public')->exists($main->path))->toBeTrue()
        ->and(Product::query()->where('external_id', 'thuasne-U30901')->sole()->images()->count())->toBe(0);

    $this->artisan('oldshop:import', ['--from' => 'resources/import-data/oldshop/thuasne-new-2027.json', '--only' => ['thuasne-nope']])
        ->expectsOutputToContain('NOT_IN_FILE=thuasne-nope')
        ->assertFailed();
});
