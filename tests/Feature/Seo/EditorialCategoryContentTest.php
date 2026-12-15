<?php

use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders reviewed category copy in the page and metadata without writing catalogue fields', function (): void {
    $copy = require resource_path('content/category-copy.pl.php');
    // Every hand-reviewed entry plus every 25th generated entry; scripts/seo/category-copy-20261101/test_build.py
    // validates all generated copy without rendering 1,000+ pages.
    $sample = array_slice($copy, 0, 59, true);
    foreach (array_keys(array_slice($copy, 59, null, true)) as $index => $slug) {
        if ($index % 25 === 0) {
            $sample[$slug] = $copy[$slug];
        }
    }
    expect(count($copy))->toBeGreaterThan(1000)->and(count($sample))->toBeGreaterThan(59);
    foreach ($sample as $slug => $entry) {
        $category = Category::query()->create([
            'name' => $entry['name'],
            'slug' => $slug,
            'status' => CategoryStatus::ACTIVE,
        ]);
        $response = $this->get(route('categories.show', $slug))->assertOk();
        expect($response->viewData('seoDescription'))->toBe($entry['meta']);
        expect($response->viewData('categoryDescription'))->toBe($entry['description']);
        foreach (explode("\n\n", $entry['description']) as $paragraph) {
            $response->assertSee($paragraph);
        }
        expect($category->fresh()->description)->toBeNull();
        expect($category->fresh()->seo_description)->toBeNull();
    }
});

it('keeps database authored copy and metadata ahead of the editorial fallback', function (): void {
    $category = Category::query()->create([
        'name' => 'Peruki i akcesoria',
        'slug' => 'peruki',
        'status' => CategoryStatus::ACTIVE,
        'description' => "Opis sklepu.\n\nDalsze informacje sklepu.",
        'seo_description' => 'Własny opis meta sklepu.',
    ]);
    $response = $this->get(route('categories.show', $category->slug))->assertOk();
    $response->assertSee('Opis sklepu.')->assertSee('Dalsze informacje sklepu.');
    expect($response->viewData('seoDescription'))->toBe('Własny opis meta sklepu.');

    $category->update(['seo_description' => null]);
    expect($this->get(route('categories.show', $category->slug))->viewData('seoDescription'))
        ->toBe('Opis sklepu. Dalsze informacje sklepu.');
});

it('does not reuse copy after a category is renamed or repeat the full copy on page two', function (): void {
    $category = Category::query()->create([
        'name' => 'Peruki i akcesoria',
        'slug' => 'peruki',
        'status' => CategoryStatus::ACTIVE,
    ]);
    for ($index = 1; $index <= 25; $index++) {
        $product = Product::query()->create([
            'name' => 'Editorial product '.$index,
            'slug' => 'editorial-product-'.$index,
            'status' => ProductStatus::ACTIVE,
        ]);
        $product->categories()->attach($category->id, ['is_primary' => true]);
    }
    $this->get(route('categories.show', ['category' => $category->slug, 'page' => 2]))
        ->assertOk()->assertDontSee('Toppery, tupety i dopinki mają inne sposoby zakładania');

    $category->update(['name' => 'Inna kategoria']);
    expect($this->get(route('categories.show', $category->slug))->viewData('categoryDescription'))->toBeNull();
});

it('preserves distinguishing product dimensions and authored titles beyond seventy characters', function (): void {
    foreach (['200×45 mm', '200×50 mm'] as $index => $dimension) {
        $name = 'Koło gumowe – poliuretanowe do wózka inwalidzkiego – rozmiar 8″ – '.$dimension;
        $product = Product::query()->create([
            'name' => $name,
            'slug' => 'editorial-wheel-'.$index,
            'status' => ProductStatus::ACTIVE,
        ]);
        $response = $this->get(route('products.show', $product->slug))->assertOk();
        expect($response->viewData('seoTitle'))->toBe($name);
        $response->assertSee($dimension);
        $product->update(['seo_title' => 'Tytuł przygotowany przez sklep – '.$name]);
        expect($this->get(route('products.show', $product->slug))->viewData('seoTitle'))
            ->toBe('Tytuł przygotowany przez sklep – '.$name);
    }
});

it('titles categories after the phrases people search for', function (string $slug, string $name, string $title, string $phrase): void {
    // Search Console queries for the old pages, 30 Sep - 12 Dec 2026.
    Category::query()->create(['name' => $name, 'slug' => $slug, 'status' => CategoryStatus::ACTIVE]);

    $response = $this->get(route('categories.show', $slug))->assertOk();

    expect($response->viewData('seoTitle'))->toBe($title)
        ->and(mb_strtolower($response->viewData('seoDescription')))->toContain($phrase);
    $response->assertSee('<h1', false)->assertSee($name);
})->with([
    'posture correctors' => ['korektory-postawy', 'Korektory postawy', 'Korektory postawy – pajączek na plecy dla dorosłych i dzieci', 'pajączki na plecy'],
    'chemo headwear' => ['turbany-i-chusty', 'Turbany i chusty po chemioterapii', 'Turbany i chusty po chemioterapii – chustki onkologiczne na głowę', 'chustki na głowę'],
    'orthopaedic shoes' => ['ortezy-i-stabilizatory-ortezy-konczyny-dolnej-buty-ortopedyczne', 'Buty ortopedyczne i pooperacyjne', 'Buty ortopedyczne i pooperacyjne z twardą podeszwą', 'twardą, sztywną podeszwą'],
    'wigs' => ['peruki', 'Peruki i akcesoria', 'Peruki, także po chemioterapii – sklep z perukami w Poznaniu', 'po chemioterapii'],
]);

it('keeps a shop authored seo title ahead of the editorial title', function (): void {
    Category::query()->create([
        'name' => 'Korektory postawy',
        'slug' => 'korektory-postawy',
        'status' => CategoryStatus::ACTIVE,
        'seo_title' => 'Tytuł sklepu',
    ]);

    expect($this->get(route('categories.show', 'korektory-postawy'))->viewData('seoTitle'))->toBe('Tytuł sklepu');
});

it('points stair climber shoppers to the rental page', function (): void {
    Category::query()->create(['name' => 'Schodołazy i rampy', 'slug' => 'schodolazy-i-rampy', 'status' => CategoryStatus::ACTIVE]);
    Category::query()->create(['name' => 'Temblaki', 'slug' => 'temblaki', 'status' => CategoryStatus::ACTIVE]);

    $this->get(route('categories.show', 'schodolazy-i-rampy'))
        ->assertOk()
        ->assertSee('href="/wypozyczalnia-sprzetu-medycznego"', false)
        ->assertSee('Schodołaz na krótko? Wypożycz go w Poznaniu');
    $this->get(route('categories.show', 'temblaki'))
        ->assertOk()
        ->assertDontSee('href="/wypozyczalnia-sprzetu-medycznego"', false);
});

it('keeps generated category copy identical to its json source', function (): void {
    // Runs in CI. Edit entries.json and run build.py; text changed only in the PHP file is lost on the next build.
    $php = file_get_contents(resource_path('content/category-copy.pl.php'));
    [, $generated] = explode('// Generated from scripts/seo/category-copy-20261101/entries.json', $php);
    preg_match_all("/^    '([^']+)' => \\[$/m", $generated, $matches);

    $copy = require resource_path('content/category-copy.pl.php');
    $live = array_map(fn (string $slug): array => ['slug' => $slug, ...$copy[$slug]], $matches[1]);
    $entries = json_decode(file_get_contents(base_path('scripts/seo/category-copy-20261101/entries.json')), true, flags: JSON_THROW_ON_ERROR);

    expect(array_column($live, 'slug'))->toBe(array_column($entries, 'slug'))
        ->and(array_values(array_filter($live, fn (array $entry, int $i): bool => $entry !== $entries[$i], ARRAY_FILTER_USE_BOTH)))->toBe([]);
});
