<?php

declare(strict_types=1);

use App\Services\RehaFund\RehaFundProductScraper;

function rehaFundFixture(string $name): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/RehaFund/'.$name));
}

it('keeps the product text and drops the RehaFund address block from a spare-part description', function (): void {
    // Saved from https://sklep.rehafund.pl/kolo-tylne-lane-do-wozka-inwalidzkiego/3-299-2260 (2026-11-29).
    $product = app(RehaFundProductScraper::class)->extract(
        rehaFundFixture('kolo-tylne-lane-czesc-zamienna.html'),
        'https://sklep.rehafund.pl/kolo-tylne-lane-do-wozka-inwalidzkiego/3-299-2260',
    );

    expect($product['description'])->toBe('Pasuje do: RF-6, RF-21')
        ->and($product['description_html'])
        ->toContain('Pasuje do: RF-6, RF-21')
        ->not->toContain('Opis towaru')
        ->not->toContain('Staniewicka')
        ->not->toContain('Podmiot prowadzący reklamę')
        ->and($product['short_description'])->toBe('Pasuje do: RF-6, RF-21')
        // The meta description is left as the shop serves it.
        ->and($product['seo_description'])->toContain('Staniewicka')
        // Parameters still come from the "Cechy towaru" list.
        ->and(collect($product['attributes'])->firstWhere('label', 'Symbol')['value'] ?? null)->toBe('CZZ/R/KT/01/PU');
});

it('does not use the shop name as a summary when a product has no description', function (): void {
    // Saved from https://sklep.rehafund.pl/aparat-do-bezdechu-sennego-dreamstation-auto-bez-n/3-279-1976 (2026-11-29).
    $product = app(RehaFundProductScraper::class)->extract(
        rehaFundFixture('aparat-bez-opisu.html'),
        'https://sklep.rehafund.pl/aparat-do-bezdechu-sennego-dreamstation-auto-bez-n/3-279-1976',
    );

    expect($product['description_html'])->toBeNull()
        ->and($product['description'])->toBe('')
        ->and($product['short_description'])->toBeNull()
        ->and($product['warnings'])->toContain('Product description was not found.');
});

it('keeps a Producent line that names another manufacturer', function (): void {
    $html = <<<'HTML'
        <!doctype html>
        <html lang="pl">
            <head><title>Materac | Sklep Reha Fund</title></head>
            <body>
                <div class="product-presentation-ui">
                    <h1>Materac przeciwodleżynowy</h1>
                    <div class="product-description-ui">
                        <h2>Opis towaru</h2>
                        <p>Materac zmiennociśnieniowy z pompą.</p>
                        <p><strong>Producent:</strong> Antar Sp. z o.o., ul. Przemysłowa 1, Pruszków</p>
                        <p><strong>Podmiot prowadzący reklamę</strong> Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa</p>
                    </div>
                </div>
            </body>
        </html>
        HTML;

    $product = app(RehaFundProductScraper::class)->extract($html, 'https://sklep.rehafund.pl/materac/3-292-1');

    expect($product['description'])->toBe('Materac zmiennociśnieniowy z pompą. Producent: Antar Sp. z o.o., ul. Przemysłowa 1, Pruszków');
});
