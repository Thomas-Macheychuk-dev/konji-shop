<?php

use App\Enums\CategoryStatus;
use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Images\RemoteImageImporter;
use App\Services\Peruka\PerukaProductImporter;
use App\Services\Products\ProductBrandAttribute;
use App\Support\Seo\ProductIdentifiers;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('can dry-run a Peruka product-data file without database writes', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload()]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Dry-run summary. No database writes were made. No images were downloaded.')
        ->expectsOutputToContain('Products to create/update: 1')
        ->expectsOutputToContain('Default variants to create/update: 1')
        ->assertSuccessful();

    expect(Product::query()->count())->toBe(0)
        ->and(Category::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
});

it('imports Peruka product-data as independent products with one default variant each', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload(),
        perukaImportProductPayload([
            'external_product_id' => '38773',
            'source_url' => 'https://www.peruka.pl/turban-verbena-dec63-flower.html',
            'canonical_url' => 'https://www.peruka.pl/turban-verbena-dec63-flower.html',
            'slug' => 'turban-verbena-dec63-flower',
            'name' => 'Turban z oryginalnym węzłem beżowy VERBENA DEC63 + B9',
            'sku' => '38773',
            'ean' => '5900000106182',
            'price_gross_amount' => 90.00,
            'stock_quantity' => 56,
        ]),
    ]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--status' => 'active',
        '--no-images' => true,
    ])->assertSuccessful();

    $firstProduct = Product::query()
        ->where('external_source', 'peruka')
        ->where('external_id', '38772')
        ->firstOrFail();

    $secondProduct = Product::query()
        ->where('external_source', 'peruka')
        ->where('external_id', '38773')
        ->firstOrFail();

    expect($firstProduct->name)->toBe('Turban z oryginalnym węzłem różowy VERBENA ME12+B61')
        ->and($firstProduct->slug)->toBe('turban-verbena-me12-flower')
        ->and($firstProduct->status)->toBe(ProductStatus::ACTIVE)
        ->and($firstProduct->seo_title)->toBe('Turban z oryginalnym węzłem różowy VERBENA # ME12+B61')
        ->and($firstProduct->description)->toContain('<h2>Turban z oryginalnym węzłem różowy VERBENA ME12+B61</h2>')
        ->and($firstProduct->external_parent_sku)->toBe('https://www.peruka.pl/turban-verbena-me12-flower.html')
        ->and($secondProduct->external_id)->toBe('38773');

    $topCategory = Category::query()->where('slug', 'turbany')->firstOrFail();
    $childCategory = Category::query()->where('slug', 'flower')->firstOrFail();

    expect($childCategory->parent_id)->toBe($topCategory->id)
        ->and($firstProduct->categories()->whereKey($childCategory->id)->wherePivot('is_primary', true)->exists())->toBeTrue();

    $variant = ProductVariant::query()
        ->where('product_id', $firstProduct->id)
        ->firstOrFail();

    expect($variant->sku)->toBe('38772')
        ->and($variant->external_variant_id)->toBe('peruka-38772-default')
        ->and($variant->is_default)->toBeTrue()
        ->and($variant->status)->toBe(ProductVariantStatus::ACTIVE)
        ->and($variant->stock_status)->toBe(StockStatus::IN_STOCK)
        ->and($variant->vat_rate)->toBe(VatRate::VAT_23)
        ->and($variant->price_gross_amount)->toBe(8460)
        ->and($variant->price_net_amount)->toBe(VatRate::VAT_23->netFromGross(8460));

    expect(ProductVariant::query()->where('product_id', $secondProduct->id)->count())->toBe(1)
        ->and(Product::query()->where('external_source', 'peruka')->count())->toBe(2);
});

it('updates existing Peruka products by external ID instead of duplicating them', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload()]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--no-images' => true,
    ])->assertSuccessful();

    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload([
            'name' => 'Updated Peruka product name',
            'price_gross_amount' => 95.50,
            'availability' => 'out_of_stock',
            'stock_quantity' => 0,
        ]),
    ]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--no-images' => true,
    ])->assertSuccessful();

    $product = Product::query()
        ->where('external_source', 'peruka')
        ->where('external_id', '38772')
        ->firstOrFail();

    $variant = ProductVariant::query()
        ->where('product_id', $product->id)
        ->firstOrFail();

    expect(Product::query()->where('external_source', 'peruka')->count())->toBe(1)
        ->and(ProductVariant::query()->where('product_id', $product->id)->count())->toBe(1)
        // The name stays the shop's; price and stock follow peruka.pl.
        ->and($product->name)->toBe('Turban z oryginalnym węzłem różowy VERBENA ME12+B61')
        ->and($variant->price_gross_amount)->toBe(8977)
        ->and($variant->stock_status)->toBe(StockStatus::OUT_OF_STOCK)
        ->and($variant->status)->toBe(ProductVariantStatus::ACTIVE);
});

it('keeps the status, address, texts and categories the shop set when re-importing', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload(['seo_description' => ''])]);

    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--status' => 'active', '--no-images' => true])
        ->assertSuccessful();

    $product = Product::query()->where('external_source', 'peruka')->where('external_id', '38772')->firstOrFail();
    $ownCategory = Category::query()->create(['slug' => 'turbany-premium', 'name' => 'Turbany premium', 'status' => CategoryStatus::ACTIVE]);
    $product->update(['description' => '<p>Opis poprawiony w sklepie.</p>', 'seo_title' => 'Tytuł ze sklepu']);
    $product->categories()->sync([$ownCategory->id => ['is_primary' => true]]);

    // The default --status is draft; peruka.pl renamed the product, rewrote its texts and adds a stylesheet meta.
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload([
        'name' => 'Nowa nazwa z peruka.pl',
        'slug' => 'nowy-adres-z-peruka',
        'description_html' => '<p>Nowy opis z peruka.pl.</p>',
        'seo_title' => 'Nowy tytuł',
        'seo_description' => '.produkty { font-family: system-ui; color: #333; } Turban z węzłem.',
        'canonical_url' => 'https://www.peruka.pl/turban-verbena-me12-flower-nowy.html',
    ])]);

    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--no-images' => true])
        ->assertSuccessful();

    $product->refresh();

    expect($product->status)->toBe(ProductStatus::ACTIVE)
        ->and($product->name)->toBe('Turban z oryginalnym węzłem różowy VERBENA ME12+B61')
        ->and($product->slug)->toBe('turban-verbena-me12-flower')
        ->and($product->description)->toBe('<p>Opis poprawiony w sklepie.</p>')
        ->and($product->seo_title)->toBe('Tytuł ze sklepu')
        // An empty field is filled, without peruka.pl's stylesheet.
        ->and($product->seo_description)->toBe('Turban z węzłem.')
        // The link to peruka.pl follows, so the filters keep matching.
        ->and($product->external_parent_sku)->toBe('https://www.peruka.pl/turban-verbena-me12-flower-nowy.html')
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$ownCategory->id]);
});

it('leaves a product deleted in the shop deleted when re-importing', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload()]);
    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--no-images' => true])->assertSuccessful();

    $product = Product::query()->where('external_id', '38772')->firstOrFail();
    $product->delete();

    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--no-images' => true])
        ->expectsOutputToContain('Skipped: deleted in the shop')
        ->assertSuccessful();

    expect(Product::withTrashed()->find($product->id)->trashed())->toBeTrue()
        ->and(Product::withTrashed()->where('external_id', '38772')->count())->toBe(1);
});

it('reuses stored photos and keeps them when peruka.pl cannot be reached', function (): void {
    $downloads = [];
    $failing = false;
    $remote = Mockery::mock(RemoteImageImporter::class);
    $remote->shouldReceive('import')->andReturnUsing(function (string $url, string $directory) use (&$downloads, &$failing): array {
        if ($failing) {
            throw new RuntimeException('Failed to download image ['.$url.']');
        }

        $downloads[] = basename($url);

        return ['disk' => 'public', 'path' => $directory.'/'.basename($url), 'source_url' => $url, 'mime_type' => 'image/jpeg', 'file_size' => 128, 'sha256' => hash('sha256', $url)];
    });
    app()->instance(RemoteImageImporter::class, $remote);

    $media = 'https://www.peruka.pl/media/products/abc/images/';
    $importer = app(PerukaProductImporter::class);
    $payload = fn (array $files): array => perukaImportProductPayload(['images' => array_map(fn (string $file): array => ['url' => $media.$file, 'alt' => null], $files)]);

    $product = $importer->import($payload(['verbena-1.jpg', 'verbena-2.jpg']))['product'];

    // A second import downloads only the new photo and drops the one peruka.pl no longer lists.
    $importer->import($payload(['verbena-1.jpg', 'verbena-3.jpg']));

    expect($downloads)->toBe(['verbena-1.jpg', 'verbena-2.jpg', 'verbena-3.jpg'])
        ->and($product->images()->orderBy('sort_order')->pluck('path')->map(fn (string $path): string => basename($path))->all())->toBe(['verbena-1.jpg', 'verbena-3.jpg']);

    // peruka.pl down: a new photo fails, nothing stored is lost.
    $failing = true;
    $result = $importer->import($payload(['verbena-4.jpg']));

    expect($result['warnings'])->toHaveCount(1)
        ->and($product->images()->count())->toBe(2);
});

it('strips anchor tags from Peruka descriptions during import', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload([
            'description_html' => '<p>Read <a href="https://www.peruka.pl/example.html">product guide</a> and <a href="/more"><strong>details</strong></a>.</p>',
            'short_description_html' => '<p>Short <a href="https://www.peruka.pl/example.html">link text</a>.</p>',
        ]),
    ]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--no-images' => true,
    ])->assertSuccessful();

    $product = Product::query()
        ->where('external_source', 'peruka')
        ->where('external_id', '38772')
        ->firstOrFail();

    expect($product->description)->toBe('<p>Read product guide and <strong>details</strong>.</p>')
        ->and($product->short_description)->toBe('<p>Short link text.</p>')
        ->and($product->description)->not->toContain('<a ')
        ->and($product->short_description)->not->toContain('<a ');
});

it('adjusts already imported Peruka product prices from source JSON without compounding the reduction', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload()]);

    $product = Product::query()->create([
        'name' => 'Existing Peruka product',
        'slug' => 'existing-peruka-product',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'peruka',
        'external_id' => '38772',
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'external_variant_id' => 'peruka-38772-default',
        'sku' => '38772',
        'status' => ProductVariantStatus::ACTIVE,
        'price_net_amount' => VatRate::VAT_23->netFromGross(9000),
        'price_gross_amount' => 9000,
        'currency' => Currency::PLN,
        'vat_rate' => VatRate::VAT_23,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => true,
    ]);

    $this->artisan('peruka:adjust-prices', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--dry-run' => true,
        '--show-products' => true,
    ])
        ->expectsOutputToContain('Reduction: 6%')
        ->expectsOutputToContain('Products that would be updated: 1')
        ->assertSuccessful();

    expect($variant->fresh()->price_gross_amount)->toBe(9000);

    $this->artisan('peruka:adjust-prices', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--show-products' => true,
    ])
        ->expectsOutputToContain('Updated Peruka product prices: 1')
        ->assertSuccessful();

    $variant = $variant->fresh();

    expect($variant->price_gross_amount)->toBe(8460)
        ->and($variant->price_net_amount)->toBe(VatRate::VAT_23->netFromGross(8460));

    $this->artisan('peruka:adjust-prices', [
        '--from' => 'scrapers/peruka/test-product-data.json',
    ])
        ->expectsOutputToContain('Updated Peruka product prices: 0')
        ->expectsOutputToContain('Already correct / unchanged: 1')
        ->assertSuccessful();

    expect($variant->fresh()->price_gross_amount)->toBe(8460);
});

/**
 * @param  list<array<string, mixed>>  $products
 */
it('stores the Peruka manufacturer as the Producent attribute used for the Product brand', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [perukaImportProductPayload(['brand' => 'Ellen Wille'])]);

    $this->artisan('peruka:import', [
        '--from' => 'scrapers/peruka/test-product-data.json',
        '--status' => 'active',
        '--no-images' => true,
    ])->assertSuccessful();

    $product = Product::query()->where('external_id', '38772')->firstOrFail();

    expect(ProductIdentifiers::brand($product))->toBe('Ellen Wille');
});

it('backfills Peruka brands from scraped data without overwriting an existing manufacturer', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload(['brand' => null]),
        perukaImportProductPayload(['external_product_id' => '38773', 'slug' => 'second', 'sku' => '38773', 'brand' => null]),
    ]);
    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--no-images' => true])->assertSuccessful();
    $first = Product::query()->where('external_id', '38772')->firstOrFail();
    $second = Product::query()->where('external_id', '38773')->firstOrFail();
    app(ProductBrandAttribute::class)->attach($second, 'Rokoko Hair Company');

    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload(['brand' => 'Ellen Wille']),
        perukaImportProductPayload(['external_product_id' => '38773', 'brand' => 'Ellen Wille']),
        perukaImportProductPayload(['external_product_id' => '99999', 'brand' => 'Walker Tape']),
    ]);

    $this->artisan('peruka:backfill-brands', ['--data' => 'scrapers/peruka/test-product-data.json'])
        ->expectsOutputToContain('NOT_IMPORTED=1')
        ->expectsOutputToContain('ALREADY_BRANDED=1')
        ->expectsOutputToContain('TO_ATTACH=1')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect(ProductIdentifiers::brand($first->fresh()))->toBeNull();

    $this->artisan('peruka:backfill-brands', ['--data' => 'scrapers/peruka/test-product-data.json', '--write' => true])
        ->expectsOutputToContain('ATTACHED=1')
        ->expectsOutputToContain('PERUKA_BRANDS_WRITE=PASS')
        ->assertSuccessful();

    expect(ProductIdentifiers::brand($first->fresh()))->toBe('Ellen Wille')
        ->and(ProductIdentifiers::brand($second->fresh()))->toBe('Rokoko Hair Company');
});

it('stores a valid Peruka EAN as the default variant GTIN and backfills imported products', function (): void {
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload(['ean' => '5901234123457']),
        perukaImportProductPayload(['external_product_id' => '38773', 'slug' => 'second', 'sku' => '38773', 'ean' => '5901234123458']),
    ]);
    $this->artisan('peruka:import', ['--from' => 'scrapers/peruka/test-product-data.json', '--no-images' => true])->assertSuccessful();

    $variant = fn (string $externalId) => ProductVariant::query()->where('external_variant_id', 'peruka-'.$externalId.'-default')->firstOrFail();

    expect($variant('38772')->gtin)->toBe('5901234123457')
        ->and($variant('38773')->gtin)->toBeNull();

    $variant('38772')->forceFill(['gtin' => null])->save();
    writePerukaImportFixture('scrapers/peruka/test-product-data.json', [
        perukaImportProductPayload(['ean' => '5901234123457']),
        perukaImportProductPayload(['external_product_id' => '38773', 'ean' => '4006381333931']),
        perukaImportProductPayload(['external_product_id' => '38774', 'ean' => '4006381333931']),
        perukaImportProductPayload(['external_product_id' => '38775', 'ean' => '5901234123458']),
    ]);

    $this->artisan('peruka:backfill-gtins', ['--data' => 'scrapers/peruka/test-product-data.json'])
        ->expectsOutputToContain('INVALID_CHECK_DIGIT=1')
        ->expectsOutputToContain('SHARED_BY_SEVERAL_PRODUCTS=2')
        ->expectsOutputToContain('TO_STORE=1')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($variant('38772')->gtin)->toBeNull();

    $this->artisan('peruka:backfill-gtins', ['--data' => 'scrapers/peruka/test-product-data.json', '--write' => true])
        ->expectsOutputToContain('STORED=1')
        ->assertSuccessful();

    expect($variant('38772')->gtin)->toBe('5901234123457')
        ->and($variant('38773')->gtin)->toBeNull();
});

function writePerukaImportFixture(string $relativePath, array $products): void
{
    $path = storage_path('app/'.$relativePath);

    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, true);
    }

    file_put_contents($path, json_encode([
        'source' => 'peruka',
        'products' => $products,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function perukaImportProductPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'source' => 'peruka',
        'external_product_id' => '38772',
        'source_url' => 'https://www.peruka.pl/turban-verbena-me12-flower.html',
        'canonical_url' => 'https://www.peruka.pl/turban-verbena-me12-flower.html',
        'slug' => 'turban-verbena-me12-flower',
        'name' => 'Turban z oryginalnym węzłem różowy VERBENA ME12+B61',
        'brand' => 'Rokoko Hair Company',
        'category' => 'FLOWER',
        'categories' => ['Turbany', 'FLOWER'],
        'seo_title' => 'Turban z oryginalnym węzłem różowy VERBENA # ME12+B61 | Peruka.pl',
        'seo_description' => 'Turban z oryginalnym węzłem różowy VERBENA ME12+B61 Elegancki turban z ciekawym wiązaniem.',
        'short_description' => 'Turban z oryginalnym węzłem różowy VERBENA ME12+B61 Elegancki turban z ciekawym wiązaniem.',
        'short_description_html' => null,
        'description_html' => '<h2>Turban z oryginalnym węzłem różowy VERBENA ME12+B61</h2><p>Elegancki turban.</p>',
        'price_gross_amount' => 90.00,
        'currency' => 'PLN',
        'stock_quantity' => 33,
        'availability' => 'in_stock',
        'availability_label' => 'Produkt jest dostępny',
        'ean' => '5900000106175',
        'sku' => '38772',
        'images' => [
            [
                'url' => 'https://www.peruka.pl/media/products/2c1da3f35b5376c52fa2d2ed2ebecbe3/images/verbena-ME12-B61-side-900x900.webp',
                'alt' => null,
            ],
        ],
        'variant_product_urls' => ['https://www.peruka.pl/turban-verbena-dec63-flower.html'],
        'is_medical_device' => false,
        'warnings' => [],
    ], $overrides);
}
