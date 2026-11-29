<?php

declare(strict_types=1);

use App\Console\Commands\RepairIconicDescriptionsCommand;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

// What the old scraper stored for products whose description has no heading:
// the footer's "O sklepie" menu, followed by the importer's generated sections.
const ICONIC_MENU_DESCRIPTION = '<h3>O sklepie</h3> <ul> <li>O firmie</li> <li>Zamówienia</li> <li>Warunki dostawy</li> <li>Formy płatności</li> <li>Gwarancja i reklamacje</li> <li>Zwroty</li> <li>Kontakt</li> </ul>'
    ."\n".'<section class="iconic-parameters"><h2>Parametry produktu</h2><table><tbody><tr><th>Numer katalogowy</th><td>CH-01</td></tr></tbody></table></section>';

function iconicRepairProduct(array $attributes = []): Product
{
    return Product::query()->create(array_merge([
        'name' => 'Nożyczki wieloczynnościowe',
        'slug' => 'nozyczki-wieloczynnosciowe',
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'iconic',
        'external_id' => 'nozyczki-wieloczynnosciowe',
        'description' => ICONIC_MENU_DESCRIPTION,
        'short_description' => '<p>O sklepie O firmie Zamówienia Warunki dostawy</p>',
        'seo_description' => 'Nożyczki wieloczynnościowe CHIFA ze stali nierdzewnej.',
    ], $attributes));
}

function fakeIconicNozyczkiPage(): void
{
    Http::fake([
        'sklep.iconic.pl/produkty/nozyczki-wieloczynnosciowe.html' => Http::response(
            (string) file_get_contents(base_path('tests/Fixtures/Iconic/nozyczki-wieloczynnosciowe.html'))
        ),
        '*' => Http::response('', 404),
    ]);
}

it('recognises the shop menu and not product text', function (): void {
    expect(RepairIconicDescriptionsCommand::looksLikeShopMenu(ICONIC_MENU_DESCRIPTION))->toBeTrue()
        ->and(RepairIconicDescriptionsCommand::looksLikeShopMenu('<p>Nożyczki wieloczynnościowe produkowane przez firmę CHIFA. Zwroty przyjmujemy w ciągu 14 dni.</p>'))->toBeFalse()
        ->and(RepairIconicDescriptionsCommand::looksLikeShopMenu(null))->toBeFalse();
});

it('previews the real text from the product page without writing', function (): void {
    fakeIconicNozyczkiPage();
    $product = iconicRepairProduct();
    $fine = iconicRepairProduct([
        'slug' => 'sonda', 'external_id' => 'sonda-podologiczna',
        'description' => '<p>Sonda podologiczna dwustronna.</p>', 'short_description' => '<p>Sonda podologiczna.</p>',
    ]);

    $this->artisan('iconic:repair-descriptions', ['--request-delay-ms' => 0])
        ->expectsOutputToContain('SCANNED=2')
        ->expectsOutputToContain('CHANGES=1')
        ->expectsOutputToContain('SOURCE: https://sklep.iconic.pl/produkty/nozyczki-wieloczynnosciowe.html')
        ->expectsOutputToContain('description NEW: <p>Nożyczki wieloczynnościowe produkowane przez firmę CHIFA')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(ICONIC_MENU_DESCRIPTION);
    Http::assertSentCount(1);
});

it('writes the page text, keeps the generated sections, seo_description and status, and rolls back', function (): void {
    fakeIconicNozyczkiPage();
    $product = iconicRepairProduct();

    $this->artisan('iconic:repair-descriptions', ['--write' => true, '--request-delay-ms' => 0])
        ->expectsOutputToContain('WRITTEN=1')
        ->assertSuccessful();

    $fresh = $product->fresh();
    expect($fresh->description)
        ->toStartWith('<p>Nożyczki wieloczynnościowe produkowane przez firmę CHIFA')
        ->toContain('Ergonomiczna rękojeść')
        ->toContain('<section class="iconic-parameters">')
        ->not->toContain('Warunki dostawy')
        ->and($fresh->short_description)->toStartWith('<p>Nożyczki wieloczynnościowe')
        ->and($fresh->seo_description)->toBe('Nożyczki wieloczynnościowe CHIFA ze stali nierdzewnej.')
        ->and($fresh->status)->toBe(ProductStatus::ACTIVE);

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();
    $this->artisan('iconic:repair-descriptions', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=1 OF 1')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(ICONIC_MENU_DESCRIPTION);
});

it('reports a product whose page cannot be read and changes nothing', function (): void {
    fakeIconicNozyczkiPage();
    $product = iconicRepairProduct(['slug' => 'usuniety', 'external_id' => 'usuniety-produkt']);

    $this->artisan('iconic:repair-descriptions', ['--write' => true, '--request-delay-ms' => 0])
        ->expectsOutputToContain('FAILED=1')
        ->expectsOutputToContain('FAILED product='.$product->id)
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(ICONIC_MENU_DESCRIPTION)
        ->and(Storage::disk('local')->files('catalogue-repairs'))->toBe([]);
});
