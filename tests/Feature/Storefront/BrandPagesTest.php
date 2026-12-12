<?php

use App\Enums\AttributeDisplayType;
use App\Enums\CategoryStatus;
use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

function brandPageProduct(string $name, string $brand, array $options = []): Product
{
    static $sequence = 0;
    $sequence++;

    $root = Category::query()->firstOrCreate(['slug' => 'ortezy-i-stabilizatory'], ['name' => 'Ortezy i stabilizatory', 'status' => CategoryStatus::ACTIVE]);
    $category = Category::query()->firstOrCreate(
        ['slug' => $options['category'] ?? 'kolano'],
        ['name' => $options['category_name'] ?? 'Kolano', 'status' => CategoryStatus::ACTIVE, 'parent_id' => $root->id],
    );

    $product = Product::query()->create([
        'name' => $name,
        'slug' => str($name)->slug()->append('-'.$sequence)->toString(),
        'status' => $options['status'] ?? ProductStatus::ACTIVE,
        'published_at' => now()->subDays(100 - $sequence),
    ]);
    $product->categories()->attach($category->id, ['is_primary' => true]);

    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'BRAND-'.$sequence,
        'status' => ProductVariantStatus::ACTIVE,
        'price_net_amount' => VatRate::VAT_8->netFromGross(10000),
        'price_gross_amount' => 10000,
        'currency' => Currency::PLN,
        'vat_rate' => VatRate::VAT_8,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => true,
    ]);

    $attributeSlug = $options['attribute'] ?? 'producent';
    $attribute = Attribute::query()->firstOrCreate(['slug' => $attributeSlug], ['name' => ucfirst($attributeSlug), 'display_type' => AttributeDisplayType::SELECT]);
    $value = AttributeValue::query()->firstOrCreate(
        ['attribute_id' => $attribute->id, 'slug' => str($brand)->slug()->toString()],
        ['value' => $brand, 'sort_order' => 0],
    );
    $product->attributeValues()->attach($value->id);

    return $product;
}

it('shows a brand page with its products, categories and an indexable head', function (): void {
    brandPageProduct('Orteza kolana Tynor D-08', 'Tynor');
    brandPageProduct('Orteza kolana Tynor J-01', 'TYNOR', ['attribute' => 'marka']);
    brandPageProduct('Opaska na nadgarstek Tynor E-43', 'Tynor', ['category' => 'nadgarstek', 'category_name' => 'Nadgarstek']);
    brandPageProduct('Orteza kolana Darco', 'Darco');
    brandPageProduct('Orteza wycofana Tynor', 'Tynor', ['status' => ProductStatus::ARCHIVED]);

    $response = $this->get('/marki/tynor')
        ->assertOk()
        ->assertSee('<title>Tynor – Ortezy i stabilizatory - '.config('app.name').'</title>', false)
        ->assertSee('<h1', false)
        ->assertSee('<link rel="canonical" href="'.route('brands.show', 'tynor').'">', false)
        ->assertDontSee('name="robots"', false)
        ->assertSee('Tynor w Ortezka.pl: 3 produkty marki, m.in. kolano, nadgarstek.')
        ->assertSee(route('categories.show', 'kolano'), false)
        ->assertSee('"@type": "BreadcrumbList"', false)
        ->assertDontSee('Orteza kolana Darco')
        ->assertDontSee('Orteza wycofana Tynor');

    expect(collect($response->viewData('products')->items())->pluck('name')->sort()->values()->all())
        ->toBe(['Opaska na nadgarstek Tynor E-43', 'Orteza kolana Tynor D-08', 'Orteza kolana Tynor J-01']);
});

it('tidies shouted brand names but keeps short acronyms', function (): void {
    foreach (range(1, 3) as $number) {
        brandPageProduct('Orteza kolana '.$number, 'TYNOR');
        brandPageProduct('Pieluchomajtki '.$number, 'TZMO');
    }

    $this->get('/marki')->assertOk()->assertSee('Tynor')->assertDontSee('TYNOR')->assertSee('TZMO');
});

it('keeps thin, filtered and unknown brand pages out of the index', function (): void {
    brandPageProduct('Orteza kolana Darco', 'Darco');
    foreach (range(1, 3) as $number) {
        brandPageProduct('Orteza kolana Tynor '.$number, 'Tynor');
    }

    $this->get('/marki/darco')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
    $this->get('/marki/tynor?sort=nazwa')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
    $this->get('/marki/nieznana')->assertNotFound();
    $this->get('/marki/tynor?page=0')->assertNotFound();
    $this->get('/marki/tynor?page=2')->assertNotFound();
});

it('lists indexable brands on the brand index and in the sitemap, never the shop itself', function (): void {
    Config::set('app.name', 'Ortezka.pl');
    Config::set('legal.seller.shop_name', 'ORTEZKA.PL');

    foreach (range(1, 3) as $number) {
        brandPageProduct('Orteza kolana Tynor '.$number, 'Tynor');
        brandPageProduct('Orteza własna '.$number, 'Ortezka.pl');
    }
    brandPageProduct('Orteza kolana Darco', 'Darco');

    $this->get('/marki')
        ->assertOk()
        ->assertSee('Marki i producenci')
        ->assertSee(route('brands.show', 'tynor'), false)
        ->assertDontSee(route('brands.show', 'darco'), false)
        ->assertDontSee(route('brands.show', 'ortezkapl'), false);

    $this->get('/marki/ortezkapl')->assertNotFound();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<loc>'.route('brands.index').'</loc>', false)
        ->assertSee('<loc>'.route('brands.show', 'tynor').'</loc>', false)
        ->assertDontSee(route('brands.show', 'darco'), false);
});

it('links the brand index from the footer', function (): void {
    $this->get('/')->assertOk()->assertSee(route('brands.index'), false);
});

it('merges spellings of one brand into one page and redirects the others to it', function (): void {
    foreach (range(1, 3) as $number) {
        brandPageProduct('Pieluchomajtki Seni '.$number, 'TZMO');
    }
    brandPageProduct('Podkłady Seni', 'TZMO S.A. Numer jednostki notyfikowanej N/D');
    brandPageProduct('Majtki Seni', 'TZMO S.A. (marka Seni)', ['attribute' => 'marka']);
    foreach (range(1, 3) as $number) {
        brandPageProduct('Pończochy '.$number, 'Pani Teresa Medica SA');
    }

    $this->get('/marki')
        ->assertOk()
        ->assertSee(route('brands.show', 'tzmo'), false)
        ->assertDontSee('notyfikowanej')
        ->assertDontSee('(marka Seni)')
        ->assertSee('Pani Teresa Medica<', false);

    $this->get('/marki/tzmo-sa-numer-jednostki-notyfikowanej-nd')->assertRedirect(route('brands.show', 'tzmo'))->assertStatus(301);

    expect($this->get('/marki/tzmo')->assertOk()->viewData('products')->total())->toBe(5);
});

it('never cuts a long brand title mid-word', function (): void {
    foreach (range(1, 3) as $number) {
        brandPageProduct('Peruka '.$number, 'Rokoko Hair Company', ['category' => 'peruki-damskie', 'category_name' => 'Peruki damskie']);
        brandPageProduct('Opaska '.$number, 'Rokoko Hair Company', ['category' => 'opaski-na-wlosy-karnawalowe-i-imprezowe', 'category_name' => 'Opaski']);
    }
    Category::query()->where('slug', 'ortezy-i-stabilizatory')->update(['name' => 'Peruki imprezowe i karnawałowe na każdą okazję']);

    $this->get('/marki/rokoko-hair-company')
        ->assertOk()
        ->assertSee('<title>Rokoko Hair Company – Peruki imprezowe i karnawałowe na każdą okazję - ', false);
});
