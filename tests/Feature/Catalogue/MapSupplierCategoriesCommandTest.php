<?php

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Services\Corradomed\CorradomedPriceList;
use App\Services\Corradomed\CorradomedProductImporter;
use App\Support\Catalogue\SupplierCategoryMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->mapDirectory = sys_get_temp_dir().'/supplier-map-'.bin2hex(random_bytes(4));
    mkdir($this->mapDirectory);
    file_put_contents($this->mapDirectory.'/supplier-categories.csv', implode("\n", [
        'supplier_category,supplier_path,products,target_category,target_path,move_products',
        'corradomed,Corradomed,2,uchwyty-lazienkowe,x,no',
        'corradomed-uchwyty,Corradomed > Uchwyty,2,uchwyty-lazienkowe,x,yes',
        'corradomed-uchwyty-proste,Corradomed > Uchwyty > Proste,2,uchwyty-lazienkowe,x,yes',
        'sanipur,Sanipur,2,dom-i-dziecko,x,no',
        'sanipur-medyczne,Sanipur > Medyczne,1,opieka-nad-pacjentem,x,no',
        'sanipur-dla-domu-posciele,Sanipur > Pościele,1,posciel,x,yes',
        'seni24,Seni24,1,higiena-i-nietrzymanie-moczu,x,no',
    ])."\n");
    file_put_contents($this->mapDirectory.'/product-overrides.csv', "product,only_in,target_category,target_path\npodklad-stabile,Sanipur > Medyczne,podklady,x\n");
    file_put_contents($this->mapDirectory.'/new-categories.csv', "slug,name,parent_slug\ndom-i-dziecko,Dom i dziecko,\nposciel,Pościel,dom-i-dziecko\n");
    SupplierCategoryMap::useDirectory($this->mapDirectory);
});

afterEach(function (): void {
    SupplierCategoryMap::useDirectory(null);
    array_map('unlink', glob($this->mapDirectory.'/*'));
    rmdir($this->mapDirectory);
});

function mapCategory(string $slug, string $name, ?Category $parent = null): Category
{
    return Category::query()->create(['slug' => $slug, 'name' => $name, 'parent_id' => $parent?->id, 'status' => CategoryStatus::ACTIVE]);
}

/** @param array<int, array{0: Category, 1: bool}> $links */
function mapProduct(string $slug, array $links): Product
{
    $product = Product::query()->create(['name' => $slug, 'slug' => $slug, 'status' => ProductStatus::ACTIVE, 'published_at' => now()]);

    foreach ($links as [$category, $primary]) {
        $product->categories()->attach($category->id, ['is_primary' => $primary]);
    }

    return $product;
}

function mapCorradomedPriceList(): CorradomedPriceList
{
    return new CorradomedPriceList([
        'valid_from' => '2026-03-01',
        'items' => [[
            'code' => 'UP-2', 'name' => '', 'vat_rate' => 8, 'made_to_order' => false,
            'prices' => array_merge(array_fill_keys(CorradomedPriceList::COLUMNS, null), ['painted_25_white' => 34]),
        ]],
        'aliases' => [],
        'page_codes' => [],
        'page_names' => [],
    ]);
}

/** @return array<string, mixed> */
function mapCorradomedPage(): array
{
    return [
        'source' => 'corradomed', 'page' => 'uchwyty?do=proste01', 'source_url' => 'https://corradomed.pl/uchwyty?do=proste01',
        'title' => 'UP - Uchwyty łazienkowe proste', 'subtitle' => 'malowane proszkowo fi 25 mm', 'section' => 'Uchwyty', 'subsection' => 'Proste',
        'codes' => ['UP - 2'], 'specification' => [], 'notes' => [], 'description_paragraphs' => [], 'upholstery_colours' => [], 'images' => [],
    ];
}

/** @return array<string, mixed> */
function mapFixture(): array
{
    $care = mapCategory('opieka-nad-pacjentem', 'Opieka nad pacjentem');
    $handles = mapCategory('uchwyty-lazienkowe', 'Uchwyty łazienkowe', $care);
    $hygiene = mapCategory('higiena-i-nietrzymanie-moczu', 'Higiena i nietrzymanie moczu');
    $pads = mapCategory('podklady', 'Podkłady', $hygiene);

    $corradomed = mapCategory('corradomed', 'Corradomed');
    $corradomedHandles = mapCategory('corradomed-uchwyty', 'Uchwyty', $corradomed);
    $straight = mapCategory('corradomed-uchwyty-proste', 'Proste', $corradomedHandles);
    $sanipur = mapCategory('sanipur', 'Sanipur');
    $medical = mapCategory('sanipur-medyczne', 'Medyczne', $sanipur);
    $bedding = mapCategory('sanipur-dla-domu-posciele', 'Pościele', $sanipur);
    $seni = mapCategory('seni24', 'Seni24');

    return [
        'handles' => $handles, 'pads' => $pads, 'care' => $care, 'straight' => $straight, 'sanipur' => $sanipur, 'seni' => $seni,
        'handle' => mapProduct('uchwyt-prosty', [[$straight, true], [$corradomedHandles, false], [$corradomed, false]]),
        'bedding' => mapProduct('posciel-satyna', [[$bedding, true], [$sanipur, false]]),
        'pad' => mapProduct('podklad-stabile', [[$medical, true], [$sanipur, false]]),
        'seniPad' => mapProduct('seni-lady', [[$seni, true], [$pads, false]]),
        'curated' => mapProduct('uchwyt-z-glownym', [[$straight, false], [$care, true]]),
    ];
}

/** @return array<string, array<int, array<string, mixed>>> */
function mapTables(): array
{
    return [
        'categories' => DB::table('categories')->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'status'])->map(fn ($row) => (array) $row)->all(),
        'links' => DB::table('category_product')->orderBy('product_id')->orderBy('category_id')->get(['product_id', 'category_id', 'is_primary'])->map(fn ($row) => (array) $row)->all(),
    ];
}

/** @return array<string, bool> category slug => primary */
function mapLinks(Product $product): array
{
    return DB::table('category_product')->join('categories', 'categories.id', '=', 'category_product.category_id')
        ->where('product_id', $product->id)->orderBy('categories.slug')
        ->pluck('category_product.is_primary', 'categories.slug')->map(fn ($primary): bool => (bool) $primary)->all();
}

it('previews the mapping without changing anything', function (): void {
    mapFixture();
    $before = mapTables();

    $this->artisan('catalogue:map-supplier-categories')
        ->expectsOutputToContain('NEW dom-i-dziecko name="Dom i dziecko" parent=-')
        ->expectsOutputToContain('NEW posciel name="Pościel" parent=dom-i-dziecko')
        ->expectsOutputToContain('PLACE uchwyty-lazienkowe products=2')
        ->expectsOutputToContain('PLACE podklady products=1')
        ->expectsOutputToContain('SUPPLIER_CATEGORIES=7 NEW_CATEGORIES=2 PRODUCTS=5 OVERRIDES=1 ERRORS=0')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect(mapTables())->toBe($before);
});

it('refuses to write while a supplier category is unmapped', function (): void {
    $f = mapFixture();
    mapCategory('sanipur-nowa', 'Nowa', $f['sanipur']);
    $before = mapTables();

    $this->artisan('catalogue:map-supplier-categories --write')
        ->expectsOutputToContain('ERROR UNMAPPED sanipur-nowa')
        ->expectsOutputToContain('CATALOGUE_MAP_SUPPLIER_CATEGORIES=BLOCKED')
        ->assertFailed();

    expect(mapTables())->toBe($before);
});

it('places the products, archives and redirects the supplier trees, and rolls back exactly', function (): void {
    Storage::fake('local');
    $f = mapFixture();
    $before = mapTables();

    $this->artisan('catalogue:map-supplier-categories --write')
        ->expectsOutputToContain('CREATED=2 LINKS_ADDED=4 ARCHIVED=7')
        ->expectsOutputToContain('CATALOGUE_MAP_SUPPLIER_CATEGORIES_WRITE=PASS')
        ->assertSuccessful();

    $home = Category::query()->where('slug', 'dom-i-dziecko')->firstOrFail();

    expect(mapLinks($f['handle']))->toBe(['uchwyty-lazienkowe' => true])
        ->and(mapLinks($f['bedding']))->toBe(['posciel' => true])
        ->and(mapLinks($f['pad']))->toBe(['podklady' => true])
        ->and(mapLinks($f['seniPad']))->toBe(['podklady' => true])
        ->and(mapLinks($f['curated']))->toBe(['opieka-nad-pacjentem' => true, 'uchwyty-lazienkowe' => false])
        ->and($home->parent_id)->toBeNull()
        ->and(Category::query()->where('slug', 'posciel')->value('parent_id'))->toBe($home->id)
        ->and($f['sanipur']->fresh()->status)->toBe(CategoryStatus::ARCHIVED)
        ->and($f['straight']->fresh()->status)->toBe(CategoryStatus::ARCHIVED);

    $this->get('/categories/corradomed-uchwyty-proste')->assertStatus(301)->assertRedirect(route('categories.show', 'uchwyty-lazienkowe'));
    $this->get('/categories/sanipur')->assertStatus(301)->assertRedirect(route('categories.show', 'dom-i-dziecko'));
    $this->get('/categories/seni24')->assertStatus(301)->assertRedirect(route('categories.show', 'higiena-i-nietrzymanie-moczu'));
    $this->get('/categories/posciel')->assertOk()->assertSee('posciel-satyna');

    $this->artisan('catalogue:map-supplier-categories')
        ->expectsOutputToContain('NEW posciel name="Pościel" parent=dom-i-dziecko (exists)')
        ->expectsOutputToContain('SUPPLIER_CATEGORIES=0 NEW_CATEGORIES=0 PRODUCTS=0')
        ->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->first();
    $this->artisan('catalogue:map-supplier-categories --rollback='.$backup)
        ->expectsOutputToContain('DELETED_CATEGORIES=2')
        ->expectsOutputToContain('CATALOGUE_MAP_SUPPLIER_CATEGORIES_ROLLBACK=PASS')
        ->assertSuccessful();

    expect(mapTables())->toBe($before);
});

it('keeps a re-imported Corradomed product where the mapping put it', function (): void {
    Storage::fake('local');
    $f = mapFixture();
    $this->artisan('catalogue:map-supplier-categories --write')->assertSuccessful();

    $product = app(CorradomedProductImporter::class)->import(mapCorradomedPage(), mapCorradomedPriceList(), importImages: false)['product'];

    expect(mapLinks($product))->toBe(['uchwyty-lazienkowe' => true])
        ->and($f['straight']->fresh()->status)->toBe(CategoryStatus::ARCHIVED)
        ->and(Category::query()->where('slug', 'corradomed')->value('status'))->toBe(CategoryStatus::ARCHIVED);
});
