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

    foreach (['kolano', 'kostka-i-stopa', 'nadgarstek-i-dlon', 'lokiec', 'bark-i-ramie', 'kregoslup-i-tulow', 'szyja', 'biodro-udo-i-podudzie'] as $slug) {
        Category::query()->create(['name' => $slug, 'slug' => $slug, 'status' => CategoryStatus::ACTIVE]);
    }
});

const NEOX_FILE = 'resources/import-data/oldshop/neox-2026.json';

it('imports the Neox 2026 list as drafts in the body-part categories at purchase net + VAT + 25%', function (): void {
    $this->artisan('oldshop:import', ['--from' => NEOX_FILE, '--dry-run' => true])
        ->expectsOutputToContain('PRODUCTS=76 VARIANTS=437 UNPRICED=0')
        ->expectsOutputToContain('CATEGORY kolano: 23')
        ->expectsOutputToContain('CATEGORY kregoslup-i-tulow: 17')
        ->expectsOutputToContain('CATEGORY szyja: 2')
        ->assertSuccessful();

    $this->artisan('oldshop:import', ['--from' => NEOX_FILE, '--no-images' => true])
        ->expectsOutputToContain('IMPORTED=76 FAILED=0')
        ->assertSuccessful();

    // K-03: 130 zł net x 1.08 x 1.25 = 175.50 -> 176 zł, six sizes in blue and black.
    $knee = Product::query()->where('external_id', 'neox-K-03')->with(['variants.attributeValues.attribute', 'categories'])->sole();

    expect($knee->status)->toBe(ProductStatus::DRAFT)
        ->and($knee->name)->toBe('Stabilizator stawu kolanowego z szynami dwuosiowymi (typ zamknięty) Neox K-03')
        ->and($knee->categories->pluck('slug')->all())->toBe(['kolano'])
        ->and($knee->variants)->toHaveCount(12)
        ->and($knee->variants->pluck('price_gross_amount')->unique()->all())->toBe([17600])
        ->and($knee->variants->first()->vat_rate)->toBe(VatRate::VAT_8)
        ->and($knee->variants->firstWhere('sku', 'NEOX-K-03-XXXL-CZARNY')->attributeValues->mapWithKeys(fn ($value) => [$value->attribute->name => $value->value])->all())
        ->toBe(['Rozmiar' => 'XXXL', 'Kolor' => 'Czarny']);

    // One-size products keep a single variant; the wrist brace N-04 comes in sizes for each hand.
    expect(Product::query()->where('external_id', 'neox-N-09')->sole()->variants->sole()->price_gross_amount)->toBe(6100)
        ->and(Product::query()->where('external_id', 'neox-N-04')->sole()->variants()->count())->toBe(8)
        ->and(Product::query()->where('external_id', 'neox-SZ-02')->sole()->variants()->count())->toBe(12)
        ->and(Product::query()->where('external_id', 'neox-B-04')->exists())->toBeFalse();
});

it('keeps every Neox price at the list purchase net x 1.08 x 1.25 in whole złoty', function (): void {
    $data = json_decode((string) file_get_contents(base_path(NEOX_FILE)), true, flags: JSON_THROW_ON_ERROR);

    expect($data['products'])->toHaveCount(76)
        ->and(collect($data['products'])->pluck('external_id')->duplicates())->toBeEmpty();

    foreach ($data['products'] as $product) {
        $expected = (int) round($product['list_net'] * 1.08 * 1.25);

        expect(collect($product['combinations'])->pluck('price_gross')->unique()->all())->toBe([$expected])
            ->and($product['vat_rate'])->toBe(8);
    }
});

it('downloads Neox photos from neoxmed.com', function (): void {
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response('', 404)]);

    $this->artisan('oldshop:import', ['--from' => NEOX_FILE])
        ->expectsOutputToContain('Image skipped for neox-S-01: https://neoxmed.com/wp2015/wp-content/uploads/')
        ->doesntExpectOutputToContain('Disallowed image host')
        ->expectsOutputToContain('IMPORTED=76 FAILED=0')
        ->assertSuccessful();
});

it('takes the K-01 photo from neoxmed.com', function (): void {
    $k01 = collect(json_decode((string) file_get_contents(base_path(NEOX_FILE)), true)['products'])->firstWhere('external_id', 'neox-K-01');

    expect($k01['images'])->toBe(['https://neoxmed.com/wp2015/wp-content/uploads/2015/12/K-01.jpg'])
        ->and($k01['image_hosts'])->toBe(['neoxmed.com']);
});
