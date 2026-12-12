<?php

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function foldCategory(string $slug, string $name, ?Category $parent = null): Category
{
    return Category::query()->create(['slug' => $slug, 'name' => $name, 'parent_id' => $parent?->id, 'status' => CategoryStatus::ACTIVE]);
}

function foldProduct(string $name, array $categories): Product
{
    $product = Product::query()->create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'status' => ProductStatus::ACTIVE, 'published_at' => now()]);

    foreach ($categories as $index => $category) {
        $product->categories()->attach($category->id, ['is_primary' => $index === 0]);
    }

    return $product;
}

/** @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} */
function foldTables(): array
{
    return [
        DB::table('categories')->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'status'])->map(fn ($row) => (array) $row)->all(),
        DB::table('category_product')->orderBy('product_id')->orderBy('category_id')->get(['product_id', 'category_id', 'is_primary'])->map(fn ($row) => (array) $row)->all(),
    ];
}

/**
 * Seni24 root with numbered copies of a category that was moved into a shop department, a same-parent
 * copy in the main tree, a "Nowości" category, and categories that only look alike.
 *
 * @return array<string, mixed>
 */
function foldFixture(): array
{
    $hygiene = foldCategory('higiena-i-nietrzymanie-moczu', 'Higiena i nietrzymanie moczu');
    $seni = foldCategory('seni24', 'Seni24');
    $incontinence = foldCategory('seni24-nietrzymanie-moczu', 'Nietrzymanie moczu', $hygiene);
    $pants = foldCategory('seni24-nietrzymanie-moczu-pieluchomajtki', 'Pieluchomajtki', $incontinence);
    $copy = foldCategory('seni24-nietrzymanie-moczu-2', 'Nietrzymanie moczu', $seni);
    $copyPants = foldCategory('seni24-nietrzymanie-moczu-pieluchomajtki-2', 'Pieluchomajtki', $copy);
    $copyUnique = foldCategory('seni24-nietrzymanie-moczu-wkladki', 'Wkładki', $copy);

    $mobility = foldCategory('mobilnosc-i-transport', 'Mobilność i transport');
    $walkers = foldCategory('balkoniki', 'Balkoniki', $mobility);
    $walkersCopy = foldCategory('balkoniki-2', 'balkoniki', $mobility);
    $lifts = foldCategory('podnosniki', 'Podnośniki', $mobility);
    $otherAccessories = foldCategory('akcesoria', 'Akcesoria', $mobility);
    $liftAccessories = foldCategory('akcesoria-3', 'Akcesoria', $lifts);
    $rollators = foldCategory('podporki-rollatory-2', 'Podpórki (rollatory)', $mobility);
    $news = foldCategory('wozki-nowosci', 'Nowości', $walkers);

    return [
        'hygiene' => $hygiene, 'seni' => $seni, 'incontinence' => $incontinence, 'pants' => $pants,
        'copy' => $copy, 'copyPants' => $copyPants, 'copyUnique' => $copyUnique,
        'walkers' => $walkers, 'walkersCopy' => $walkersCopy, 'liftAccessories' => $liftAccessories, 'rollators' => $rollators, 'news' => $news,
        'pantsProduct' => foldProduct('Pieluchomajtki Seni Super', [$copyPants, $copy]),
        'sharedProduct' => foldProduct('Pieluchomajtki Seni Active', [$pants, $copyPants]),
        'walkerProduct' => foldProduct('Balkonik czterokołowy', [$walkersCopy]),
        'newsProduct' => foldProduct('Balkonik nowy', [$news, $walkers]),
        'liftProduct' => foldProduct('Pas do podnośnika', [$liftAccessories]),
    ];
}

it('previews the folds without changing anything', function (): void {
    foldFixture();
    $before = foldTables();

    $this->artisan('catalogue:fold-duplicate-categories')
        ->expectsOutputToContain('FOLD seni24-nietrzymanie-moczu-2 -> seni24-nietrzymanie-moczu reason=copy name="Nietrzymanie moczu" products=1 subcategories=1')
        ->expectsOutputToContain('FOLD seni24-nietrzymanie-moczu-pieluchomajtki-2 -> seni24-nietrzymanie-moczu-pieluchomajtki reason=copy')
        ->expectsOutputToContain('FOLD balkoniki-2 -> balkoniki reason=copy')
        ->expectsOutputToContain('FOLD wozki-nowosci -> balkoniki reason=news')
        ->expectsOutputToContain('FOLDED=4 COPIES=3 NEWS=1 PRODUCTS=4 SUBCATEGORIES_MOVED=1')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect(foldTables())->toBe($before);
});

it('folds copies and news categories, redirects them, and rolls back exactly', function (): void {
    Storage::fake('local');
    $f = foldFixture();
    $before = foldTables();

    $this->artisan('catalogue:fold-duplicate-categories --write')
        ->expectsOutputToContain('ARCHIVED=4 LINKS_ADDED=3 SUBCATEGORIES_MOVED=1')
        ->expectsOutputToContain('CATALOGUE_FOLD_DUPLICATE_CATEGORIES_WRITE=PASS')
        ->assertSuccessful();

    $primary = fn (Product $product): ?int => DB::table('category_product')->where('product_id', $product->id)->where('is_primary', true)->value('category_id');
    $linked = fn (Product $product): array => DB::table('category_product')->where('product_id', $product->id)->orderBy('category_id')->pluck('category_id')->all();

    expect($primary($f['pantsProduct']))->toBe($f['pants']->id)
        ->and($linked($f['pantsProduct']))->toBe([$f['incontinence']->id, $f['pants']->id])
        ->and($linked($f['sharedProduct']))->toBe([$f['pants']->id])
        ->and($primary($f['sharedProduct']))->toBe($f['pants']->id)
        ->and($primary($f['walkerProduct']))->toBe($f['walkers']->id)
        ->and($linked($f['newsProduct']))->toBe([$f['walkers']->id])
        ->and($primary($f['newsProduct']))->toBe($f['walkers']->id)
        ->and($primary($f['liftProduct']))->toBe($f['liftAccessories']->id)
        ->and($f['copyUnique']->fresh()->parent_id)->toBe($f['incontinence']->id)
        ->and($f['copy']->fresh()->status)->toBe(CategoryStatus::ARCHIVED)
        ->and($f['rollators']->fresh()->status)->toBe(CategoryStatus::ACTIVE)
        ->and($f['liftAccessories']->fresh()->status)->toBe(CategoryStatus::ACTIVE);

    $this->get('/categories/seni24-nietrzymanie-moczu-2')->assertRedirect(route('categories.show', 'seni24-nietrzymanie-moczu'))->assertStatus(301);
    $this->get('/categories/balkoniki-2')->assertRedirect(route('categories.show', 'balkoniki'))->assertStatus(301);
    $this->get('/categories/wozki-nowosci')->assertRedirect(route('categories.show', 'balkoniki'))->assertStatus(301);

    $this->artisan('catalogue:fold-duplicate-categories')->expectsOutputToContain('FOLDED=0')->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->first();
    $this->artisan('catalogue:fold-duplicate-categories --rollback='.$backup)
        ->expectsOutputToContain('CATALOGUE_FOLD_DUPLICATE_CATEGORIES_ROLLBACK=PASS')
        ->assertSuccessful();

    expect(foldTables())->toBe($before);
});
