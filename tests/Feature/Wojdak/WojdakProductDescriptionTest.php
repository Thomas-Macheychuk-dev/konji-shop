<?php

declare(strict_types=1);

use App\Services\Wojdak\WojdakProductNormalizer;
use App\Services\Wojdak\WojdakProductPayloadExtractor;

it('reads the description body from the current wojdak.pl product page', function (): void {
    // Saved from https://wojdak.pl/produkt/bluza-damska-2002-flex-162 (2026-11-29).
    $payload = app(WojdakProductPayloadExtractor::class)->extract(
        (string) file_get_contents(base_path('tests/Fixtures/Wojdak/bluza-damska-2002-flex.html')),
        'https://wojdak.pl/produkt/bluza-damska-2002-flex-162',
    );

    expect($payload['description_text'])
        ->toStartWith('bluza chirurgiczna')
        ->toContain('Kopertowy dekolt w szpic')
        ->toContain('Zapraszamy do skorzystania z usługi haftu')
        ->not->toContain('Opis produktu')
        ->not->toContain('Specyfikacja');
});

it('skips a description block that only holds the tab labels', function (): void {
    $html = <<<'HTML'
        <!doctype html>
        <html lang="pl">
            <head><link rel="canonical" href="https://sklep.wojdak.pl/produkt/bluza-e2002/"></head>
            <body>
                <h1 class="product_title">Bluza E2002</h1>
                <div class="product-description">
                    <ul class="tabs wc-tabs" role="tablist">
                        <li class="description_tab"><a href="#tab-description">Opis</a></li>
                        <li class="size_tab"><a href="#tab-size">Tabela rozmiarów</a></li>
                    </ul>
                </div>
                <div id="tab-description" class="woocommerce-Tabs-panel woocommerce-Tabs-panel--description">
                    <h2>Opis</h2>
                    <p>Bluza medyczna z dekoltem w szpic i trzema kieszeniami.</p>
                </div>
            </body>
        </html>
        HTML;

    $payload = app(WojdakProductPayloadExtractor::class)->extract($html, 'https://sklep.wojdak.pl/produkt/bluza-e2002/');

    expect($payload['description_text'])->toBe('Bluza medyczna z dekoltem w szpic i trzema kieszeniami.');
});

it('stores no tab labels when the page has no description text', function (): void {
    $html = <<<'HTML'
        <!doctype html>
        <html lang="pl">
            <head><link rel="canonical" href="https://sklep.wojdak.pl/produkt/spodnie-e536/"></head>
            <body>
                <h1 class="product_title">Spodnie E536</h1>
                <div class="product-description">
                    <ul class="tabs wc-tabs" role="tablist">
                        <li><a href="#tab-description">Opis</a></li>
                        <li><a href="#tab-size">Tabela rozmiarów</a></li>
                    </ul>
                </div>
                <div id="tab-description" class="woocommerce-Tabs-panel--description"><h2>Opis</h2></div>
                <a class="size-table" href="https://sklep.wojdak.pl/wp-content/uploads/tabela-rozmiarow.pdf">Tabela rozmiarów</a>
            </body>
        </html>
        HTML;

    $payload = app(WojdakProductPayloadExtractor::class)->extract($html, 'https://sklep.wojdak.pl/produkt/spodnie-e536/');
    $normalized = app(WojdakProductNormalizer::class)->normalize($payload);

    expect($payload['description_html'])->toBeNull()
        ->and($payload['description_text'])->toBeNull()
        ->and($normalized['short_description_html'])->toBeNull()
        ->and((string) $normalized['description_html'])->not->toMatch('/<p>\s*Opis\s*<\/p>|>\s*Opis\s*</u');
});
