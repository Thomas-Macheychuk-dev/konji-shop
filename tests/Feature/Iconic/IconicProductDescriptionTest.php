<?php

declare(strict_types=1);

use App\Services\Iconic\IconicProductScraper;

function iconicFixture(string $name): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Iconic/'.$name));
}

it('reads the Opis produktu tab when the description has no heading, not the shop footer', function (): void {
    // Saved from https://sklep.iconic.pl/produkty/nozyczki-wieloczynnosciowe.html (2026-11-29).
    $product = app(IconicProductScraper::class)->extract(
        iconicFixture('nozyczki-wieloczynnosciowe.html'),
        'https://sklep.iconic.pl/produkty/nozyczki-wieloczynnosciowe.html',
    );

    expect($product['description_plain'])
        ->toStartWith('Nożyczki wieloczynnościowe produkowane przez firmę CHIFA')
        ->toContain('Ergonomiczna rękojeść')
        ->not->toContain('O firmie')
        ->not->toContain('Warunki dostawy')
        ->not->toContain('Zamówienia');
});

it('keeps the full description pane for products whose description starts with a heading', function (): void {
    // Saved from https://sklep.iconic.pl/produkty/nightsplint.html (2026-11-29).
    $product = app(IconicProductScraper::class)->extract(
        iconicFixture('nightsplint.html'),
        'https://sklep.iconic.pl/produkty/nightsplint.html',
    );

    expect($product['description_plain'])
        ->toContain('Orteza nocna DARCO NightSplint')
        ->toContain('Wskazania do stosowania')
        ->not->toContain('O firmie')
        ->not->toContain('Inne produkty w kategorii');
});

it('never starts a fallback description at a footer heading', function (): void {
    $html = <<<'HTML'
        <!doctype html>
        <html lang="pl">
            <head><title>Sonda podologiczna | ICONIC</title></head>
            <body>
                <main>
                    <h1>Sonda podologiczna</h1>
                </main>
                <footer class="page__footer footer">
                    <h3 class="footer__text footer__text--header">O sklepie</h3>
                    <ul>
                        <li><a href="/o-sklepie/o-firmie">O firmie</a></li>
                        <li><a href="/o-sklepie/zamowienia">Zamówienia</a></li>
                        <li><a href="/o-sklepie/warunki-dostawy">Warunki dostawy dla zamówień składanych w sklepie</a></li>
                    </ul>
                </footer>
            </body>
        </html>
        HTML;

    $product = app(IconicProductScraper::class)->extract($html, 'https://sklep.iconic.pl/produkty/sonda-podologiczna.html');

    expect($product['description_html'])->toBeNull()
        ->and($product['description_plain'])->toBeNull();
});
