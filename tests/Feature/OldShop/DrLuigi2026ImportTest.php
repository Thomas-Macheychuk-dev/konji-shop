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

const DRLUIGI_FILE = 'resources/import-data/oldshop/drluigi-2026.json';

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $root = Category::query()->create(['name' => 'Obuwie i pielęgnacja stóp', 'slug' => 'obuwie', 'status' => CategoryStatus::ACTIVE]);
    Category::query()->create(['name' => 'Obuwie medyczne', 'slug' => 'obuwie-medyczne', 'parent_id' => $root->id, 'status' => CategoryStatus::ACTIVE]);
});

it('imports the DrLuigi footwear as drafts in Obuwie medyczne, one variant per colour and size', function (): void {
    $this->artisan('oldshop:import', ['--from' => DRLUIGI_FILE, '--dry-run' => true])
        ->expectsOutputToContain('PRODUCTS=6 VARIANTS=676 UNPRICED=0')
        ->expectsOutputToContain('CATEGORY obuwie-medyczne: 6')
        ->assertSuccessful();

    Http::preventStrayRequests();

    $this->artisan('oldshop:import', ['--from' => DRLUIGI_FILE])
        ->doesntExpectOutputToContain('Image skipped')
        ->expectsOutputToContain('IMPORTED=6 FAILED=0')
        ->assertSuccessful();

    // The leather clog: 11 colours in sizes 36-46 at 156 zł.
    $clog = Product::query()->where('external_id', 'drluigi-PU-01-10-KS')->with(['variants.attributeValues.attribute', 'categories', 'images'])->sole();
    $white41 = $clog->variants->firstWhere('sku', 'PU-01-10-KS-01-41');

    expect($clog->status)->toBe(ProductStatus::DRAFT)
        ->and($clog->name)->toBe('Chodaki medyczne skórzane DrLuigi PU-01-10-KS')
        ->and($clog->categories->pluck('slug')->all())->toBe(['obuwie-medyczne'])
        ->and($clog->variants)->toHaveCount(121)
        ->and($clog->variants->pluck('price_gross_amount')->unique()->all())->toBe([15600])
        ->and($white41->vat_rate)->toBe(VatRate::VAT_23)
        ->and($white41->attributeValues->mapWithKeys(fn ($value) => [$value->attribute->name => $value->value])->all())
        ->toBe(['Kolor' => 'Biały', 'Rozmiar' => '41'])
        ->and($clog->images)->toHaveCount(2)
        ->and($clog->images->firstWhere('is_main', true)->source_url)->toBe('resources/import-data/oldshop/images/drluigi-PU-01-10-KS/1-zdjecie.jpg')
        ->and(Storage::disk('public')->exists($clog->images->firstWhere('is_main', true)->path))->toBeTrue();

    // The velcro slide comes only in the four colours Krzysztof named, sizes 36-42.
    expect(Product::query()->where('external_id', 'drluigi-PU-02-20-KS')->sole()->variants()->count())->toBe(105);
});

it('prices DrLuigi at the middle of net x 1.23 x 1.25 and the drluigi.eu price', function (): void {
    $data = json_decode((string) file_get_contents(base_path(DRLUIGI_FILE)), true, flags: JSON_THROW_ON_ERROR);
    $euro = ['PU-01-01-TF' => 32.95, 'PU-01-02-TP' => null, 'PU-01-10-KS' => 39.00, 'PU-02-01-KS' => 49.00, 'PU-02-02-KS' => 44.00, 'PU-02-20-KS' => 44.00];

    expect(collect($data['products'])->pluck('reference')->all())->toBe(array_keys($euro));

    foreach ($data['products'] as $product) {
        $ours = $product['list_net'] * 1.23 * 1.25;
        $online = $euro[$product['reference']];
        $expected = (int) round($online === null ? $ours : ($ours + $online * 4.22) / 2);

        expect(collect($product['combinations'])->pluck('price_gross')->unique()->all())->toBe([$expected])
            ->and($product['vat_rate'])->toBe(23)
            ->and(collect($product['combinations'])->pluck('id_product_attribute')->duplicates())->toBeEmpty();
    }
});
