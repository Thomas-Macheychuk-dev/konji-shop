<?php

declare(strict_types=1);

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Sleep::fake();
});

function oldShopFilesProduct(string $description, ?string $short = null): Product
{
    static $n = 0;
    $n++;

    return Product::query()->create([
        'name' => 'Orteza '.$n,
        'slug' => 'orteza-'.$n,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'ortezka-old',
        'external_id' => 'p'.(8900 + $n),
        'description' => $description,
        'short_description' => $short,
    ]);
}

function onePixelPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
}

// Shapes from the Spinomed II (p8908) and Burmeier Westfalia III (p1270) descriptions.
const OLD_SHOP_TABLE = 'https://www.ortezka.pl/dane/editor/images/Spinomed%C2%AE%20II%20tabelka%20rozmiarowa.jpeg';
const OLD_SHOP_LOGO = 'http://www.ortezka.pl/dane/editor/images/burmeier_logo.png';
const OLD_SHOP_CMS = 'https://ortezka.pl/img/cms/soft%20synchroniczna.jpg';
const OLD_SHOP_PDF = 'http://ortezka.pl/dane/instrukcje/AM-SB-07_sposob_zakladania.pdf';

it('lists the old shop files without downloading or changing anything', function (): void {
    Http::fake();
    $product = oldShopFilesProduct('<p>Tabela:</p><img src="'.OLD_SHOP_TABLE.'" alt="">');

    $this->artisan('catalogue:localize-oldshop-description-files')
        ->expectsOutputToContain('PRODUCTS=1')
        ->expectsOutputToContain('FILES=1')
        ->expectsOutputToContain('FILE '.OLD_SHOP_TABLE)
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    Http::assertNothingSent();
    expect($product->fresh()->description)->toContain(OLD_SHOP_TABLE)
        ->and(Storage::disk('local')->allFiles('catalogue-repairs'))->toBe([]);
});

it('copies images and PDFs to the public disk and relinks src and href', function (): void {
    Http::fake([
        'https://www.ortezka.pl/dane/editor/images/*' => Http::response(onePixelPng(), 200, ['Content-Type' => 'image/png']),
        'https://ortezka.pl/img/cms/*' => Http::response(onePixelPng(), 200, ['Content-Type' => 'image/png']),
        'https://ortezka.pl/dane/instrukcje/*' => Http::response('%PDF-1.4 test', 200, ['Content-Type' => 'application/pdf']),
    ]);
    $product = oldShopFilesProduct(
        '<a href="'.OLD_SHOP_CMS.'"><img src="'.OLD_SHOP_CMS.'"></a><img src=\''.OLD_SHOP_LOGO.'\'>'
        .'<a href="'.OLD_SHOP_PDF.'">Instrukcja</a><a href="https://ortezka.pl/kontakt">kontakt</a>',
        '<img src="'.OLD_SHOP_TABLE.'">',
    );

    $this->artisan('catalogue:localize-oldshop-description-files', ['--write' => true, '--delay-ms' => 0])
        ->expectsOutputToContain('FILES=4')
        ->expectsOutputToContain('COPIED=4')
        ->expectsOutputToContain('FAILED=0')
        ->expectsOutputToContain('BACKUP=catalogue-repairs/oldshop-description-files-')
        ->expectsOutputToContain('WRITTEN=1')
        ->assertSuccessful();

    $png = 'products/ortezka-old/description/'.hash('sha256', onePixelPng()).'.png';
    $pdf = 'products/ortezka-old/description/'.hash('sha256', '%PDF-1.4 test').'.pdf';
    $product->refresh();

    expect(Storage::disk('public')->exists($png))->toBeTrue()
        ->and(Storage::disk('public')->exists($pdf))->toBeTrue()
        ->and($product->description)->not->toMatch('~ortezka\.pl/(img|dane)/~')
        ->toContain('<a href="'.Storage::disk('public')->url($png).'"><img src="'.Storage::disk('public')->url($png).'"></a>')
        ->toContain("<img src='".Storage::disk('public')->url($png)."'>")
        ->toContain('<a href="'.Storage::disk('public')->url($pdf).'">Instrukcja</a>')
        ->toContain('href="https://ortezka.pl/kontakt"')
        ->and($product->short_description)->toBe('<img src="'.Storage::disk('public')->url($png).'">');

    // The same file linked twice is fetched once; http addresses are fetched over https.
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'http://'));
});

it('keeps the old address of a file it cannot fetch and can roll back', function (): void {
    Http::fake([
        'https://www.ortezka.pl/dane/editor/images/burmeier_logo.png' => Http::response('', 404),
        '*' => Http::response(onePixelPng(), 200, ['Content-Type' => 'image/png']),
    ]);
    $original = '<img src="'.OLD_SHOP_LOGO.'"><img src="'.OLD_SHOP_TABLE.'">';
    $product = oldShopFilesProduct($original);

    $this->artisan('catalogue:localize-oldshop-description-files', ['--write' => true, '--delay-ms' => 0])
        ->expectsOutputToContain('COPIED=1')
        ->expectsOutputToContain('FAILED=1')
        ->expectsOutputToContain('NOT_COPIED '.OLD_SHOP_LOGO)
        ->assertSuccessful();

    expect($product->fresh()->description)->toContain(OLD_SHOP_LOGO)->not->toContain(OLD_SHOP_TABLE);

    $backup = Storage::disk('local')->allFiles('catalogue-repairs')[0];

    $this->artisan('catalogue:localize-oldshop-description-files', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=1 OF 1')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe($original);
});

it('copies spreadsheet forms and refuses a file that is not what its extension says', function (): void {
    $xls = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1 Kidwalk form";
    Http::fake([
        'https://www.ortezka.pl/dane/full/dodatki/Kidwalk.xls' => Http::response($xls, 200, ['Content-Type' => 'application/vnd.ms-excel']),
        'https://www.ortezka.pl/dane/full/dodatki/zamowienie.docx' => Http::response('<html>Not found</html>', 200, ['Content-Type' => 'text/html']),
    ]);
    // Shape of the Kidwalk walker description: a link to the order form.
    $product = oldShopFilesProduct(
        '<a href="https://www.ortezka.pl/dane/full/dodatki/Kidwalk.xls">Formularz</a>'
        .'<a href="https://www.ortezka.pl/dane/full/dodatki/zamowienie.docx">Zamówienie</a>',
    );

    $this->artisan('catalogue:localize-oldshop-description-files', ['--write' => true, '--delay-ms' => 0])
        ->expectsOutputToContain('COPIED=1')
        ->expectsOutputToContain('FAILED=1')
        ->expectsOutputToContain('NOT_COPIED https://www.ortezka.pl/dane/full/dodatki/zamowienie.docx')
        ->assertSuccessful();

    $path = 'products/ortezka-old/description/'.hash('sha256', $xls).'.xls';

    expect(Storage::disk('public')->get($path))->toBe($xls)
        ->and($product->fresh()->description)
        ->toContain('<a href="'.Storage::disk('public')->url($path).'">Formularz</a>')
        ->toContain('href="https://www.ortezka.pl/dane/full/dodatki/zamowienie.docx"');
});
