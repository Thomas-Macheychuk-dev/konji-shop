<?php

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Support\Catalogue\OrthosisSubcategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

function seoSubCategory(string $slug, string $name, ?Category $parent = null, CategoryStatus $status = CategoryStatus::ACTIVE): Category
{
    return Category::query()->create(['slug' => $slug, 'name' => $name, 'parent_id' => $parent?->id, 'status' => $status]);
}

/** @param array<int, bool> $links category id => is primary */
function seoSubProduct(string $name, array $links): Product
{
    $product = Product::query()->create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subDay()]);

    foreach ($links as $categoryId => $isPrimary) {
        $product->categories()->attach($categoryId, ['is_primary' => $isPrimary]);
    }

    return $product;
}

/** @return list<array{string, bool}> slug, is primary */
function seoSubLinks(Product $product): array
{
    return $product->categories()->orderBy('slug')->get()->map(fn (Category $category): array => [$category->slug, (bool) $category->pivot->is_primary])->all();
}

/** @return list<array<string, mixed>> */
function seoSubTables(): array
{
    return [
        DB::table('category_product')->orderBy('product_id')->orderBy('category_id')->get(['product_id', 'category_id', 'is_primary'])->map(fn ($row) => (array) $row)->all(),
        DB::table('categories')->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'status', 'deleted_at'])->map(fn ($row) => (array) $row)->all(),
    ];
}

/** @return array<string, mixed> */
function seoSubFixture(): array
{
    $orthoses = seoSubCategory('ortezy-i-stabilizatory', 'Ortezy i stabilizatory');
    $spine = seoSubCategory('kregoslup-i-tulow', 'Kręgosłup i tułów', $orthoses);
    $ankle = seoSubCategory('kostka-i-stopa', 'Kostka i stopa', $orthoses);
    $shoulder = seoSubCategory('bark-i-ramie', 'Bark i ramię', $orthoses);
    $hand = seoSubCategory('nadgarstek-i-dlon', 'Nadgarstek i dłoń', $orthoses);
    $sport = seoSubCategory('sport', 'Sport');
    $supplier = seoSubCategory('darco', 'DARCO', $orthoses, CategoryStatus::ARCHIVED);
    // An archived supplier category with the slug the walker subcategory uses, and a stale link to an ankle brace.
    $oldWalkers = seoSubCategory('walkery', 'Walkery', $supplier, CategoryStatus::ARCHIVED);
    seoSubCategory('korektory-wad-postawy', 'KOREKTORY WAD POSTAWY', $orthoses, CategoryStatus::ARCHIVED);
    seoSubCategory('turbany-i-chusty', 'Turbany i chusty');

    return [
        'corrector' => seoSubProduct('Korektor postawy pajączek', [$orthoses->id => false, $spine->id => true]),
        'belt' => seoSubProduct('Pas brzuszny pooperacyjny poporodowy przepuklina', [$orthoses->id => false, $spine->id => true]),
        'walker' => seoSubProduct('Air Walker długi', [$orthoses->id => false, $ankle->id => true, $oldWalkers->id => false]),
        'brace' => seoSubProduct('Orteza stawu skokowego ATF', [$orthoses->id => false, $ankle->id => false, $oldWalkers->id => true]),
        'sling' => seoSubProduct('Temblak siatkowy', [$sport->id => true, $orthoses->id => false, $shoulder->id => false]),
        'vest' => seoSubProduct('Kamizelka typu Desault', [$orthoses->id => false, $shoulder->id => true]),
        'finger' => seoSubProduct('Szyna na palec F02', [$orthoses->id => false, $hand->id => true]),
        'wrist' => seoSubProduct('Orteza nadgarstka z palcami', [$orthoses->id => false, $hand->id => true]),
        'thumb' => seoSubProduct('Rhizomed orteza kciuka', [$orthoses->id => false, $hand->id => true]),
    ];
}

it('previews the subcategories, their products and the renames without changing anything', function (): void {
    seoSubFixture();
    $before = seoSubTables();

    $this->artisan('catalogue:seo-subcategories')
        ->expectsOutputToContain('SUBCATEGORY korektory-postawy action=create group=kregoslup-i-tulow products=1 add=1 remove=0')
        // One output line can only satisfy one expectation.
        ->expectsOutputToContain('was "Walkery", archived) group=kostka-i-stopa products=1 add=0 remove=1')
        ->expectsOutputToContain('  - product=')
        ->expectsOutputToContain('RENAME turbany-i-chusty: "Turbany i chusty" -> "Turbany i chusty po chemioterapii"')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect(seoSubTables())->toEqual($before);
});

it('adds the subcategories, sets primaries, renames and rolls back exactly', function (): void {
    $f = seoSubFixture();
    $before = seoSubTables();

    $this->artisan('catalogue:seo-subcategories', ['--write' => true])
        ->expectsOutputToContain('CREATED=7')
        ->expectsOutputToContain('CATALOGUE_SEO_SUBCATEGORIES_WRITE=PASS')
        ->assertSuccessful();

    expect(seoSubLinks($f['corrector']))->toBe([['korektory-postawy', true], ['kregoslup-i-tulow', false], ['ortezy-i-stabilizatory', false]])
        // Matches two subcategories; the first in definition order becomes primary.
        ->and(seoSubLinks($f['belt']))->toBe([['kregoslup-i-tulow', false], ['ortezy-i-stabilizatory', false], ['pasy-ciazowe', true], ['pasy-przepuklinowe', false]])
        ->and(seoSubLinks($f['walker']))->toBe([['kostka-i-stopa', false], ['ortezy-i-stabilizatory', false], ['walkery', true]])
        // The stale link to the reused category goes, and the group takes over as primary.
        ->and(seoSubLinks($f['brace']))->toBe([['kostka-i-stopa', true], ['ortezy-i-stabilizatory', false]])
        // A primary outside the orthosis groups is kept.
        ->and(seoSubLinks($f['sling']))->toBe([['bark-i-ramie', false], ['ortezy-i-stabilizatory', false], ['sport', true], ['temblaki', false]])
        ->and(seoSubLinks($f['vest']))->toBe([['bark-i-ramie', true], ['ortezy-i-stabilizatory', false]])
        ->and(seoSubLinks($f['finger']))->toBe([['nadgarstek-i-dlon', false], ['ortezy-i-stabilizatory', false], ['ortezy-palcow', true]])
        ->and(seoSubLinks($f['wrist']))->toBe([['nadgarstek-i-dlon', true], ['ortezy-i-stabilizatory', false]])
        ->and(seoSubLinks($f['thumb']))->toBe([['nadgarstek-i-dlon', false], ['ortezy-i-stabilizatory', false], ['ortezy-kciuka', true]]);

    $walkers = Category::query()->where('slug', 'walkery')->sole();
    expect($walkers->status)->toBe(CategoryStatus::ACTIVE)
        ->and($walkers->name)->toBe('Walkery (buty typu walker)')
        ->and($walkers->parent->slug)->toBe('kostka-i-stopa')
        ->and(Category::query()->where('slug', 'turbany-i-chusty')->value('name'))->toBe('Turbany i chusty po chemioterapii');

    $this->get('/categories/korektory-postawy')->assertOk()
        ->assertSee('Korektory postawy', false)
        ->assertSee('Korektor postawy pajączek')
        ->assertSee('Korektor postawy przypomina o wyprostowanych plecach', false);
    $this->get('/categories/kregoslup-i-tulow')->assertOk()->assertSee('Korektor postawy pajączek');
    $this->get('/categories/korektory-wad-postawy')->assertRedirect('/categories/korektory-postawy');

    $this->artisan('catalogue:seo-subcategories')
        ->expectsOutputToContain('SUBCATEGORY walkery action=keep')
        ->doesntExpectOutputToContain('add=1')
        ->expectsOutputToContain('AFFECTED_PRODUCTS=')
        ->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();

    $this->artisan('catalogue:seo-subcategories', ['--rollback' => $backup])
        ->expectsOutputToContain('REMOVED_CATEGORIES=7')
        ->expectsOutputToContain('CATALOGUE_SEO_SUBCATEGORIES_ROLLBACK=PASS')
        ->assertSuccessful();

    expect(seoSubTables())->toEqual($before);
});

it('stops when a body-part group is missing', function (): void {
    seoSubCategory('kregoslup-i-tulow', 'Kręgosłup i tułów');

    $this->artisan('catalogue:seo-subcategories')
        ->expectsOutputToContain('GROUP_MISSING')
        ->assertFailed();
});

it('sends an aliased archived category to its body-part group while the subcategory does not exist', function (): void {
    seoSubFixture();

    $this->get('/categories/korektory-wad-postawy')->assertRedirect('/categories/kregoslup-i-tulow');
});

it('places the products the production preview showed at the edges', function (string $group, string $name, array $expected): void {
    expect(OrthosisSubcategory::matches($group, $name))->toBe($expected);
})->with([
    'Reh4Mat pregnancy belt' => ['kregoslup-i-tulow', 'Orteza tułowia AM-PC', ['pasy-ciazowe']],
    'Reh4Mat pregnancy belt 01' => ['kregoslup-i-tulow', 'Orteza tułowia AM-PC-01', ['pasy-ciazowe']],
    'Reh4Mat hernia belt' => ['kregoslup-i-tulow', 'Pas przepuklinowy AM-PPB-01', ['pasy-przepuklinowe']],
    'post-partum hernia belt' => ['kregoslup-i-tulow', 'Pas Brzuszny Pooperacyjny Poporodowy Przepuklina', ['pasy-ciazowe', 'pasy-przepuklinowe']],
    'finger sleeves' => ['nadgarstek-i-dlon', '10x Opaska Frotka Osłonka Rękaw Ochraniacze Na Palce Elastyczne', []],
    'finger splint' => ['nadgarstek-i-dlon', 'Orteza palca ręki APARAT STACKA', ['ortezy-palcow']],
    'wrist and thumb' => ['nadgarstek-i-dlon', 'Stabilizator nadgarstka i kciuka Neox N-02', ['ortezy-kciuka']],
    'Desault vest' => ['bark-i-ramie', 'Kamizelka ortopedyczna obojczykowo-barkowa – typu Dessault', []],
    'drop foot' => ['kostka-i-stopa', 'Ottobock WALK ON REACTION 28U24 Orteza na goleń stopę', ['ortezy-na-opadajaca-stope']],
]);
