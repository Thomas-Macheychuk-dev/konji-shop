<?php

declare(strict_types=1);

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Support\Catalogue\DescriptionHeadingRepair;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

// Shape of the CzSalus 200 den K2 leggings description in the old shop (p14019):
// one <h2> per printed line of the supplier's PDF, the list as "<br>- " lines.
const HEADING_REPAIR_PDF_LINES = '<h2>Medyczne kryjące legginsy przeciwżylakowe - eleganckie, idealnie przylegające,</h2>'."\n"
    .'<h2>trwałe, skuteczne - ucisk 30-35 mmHg (II klasa kompresji) 200 den<br><br>Zalecane w przypadku:<br><br>- niewydolności układu żylnego kończyn dolnych<br>- po skleroterapii oraz po operacji żylaków<br>- pomocne są także w leczeniu zespołu POTS, coraz częściej</h2>'."\n"
    .'<h2>występującego po długim przechorowaniu COVID.<br><br>Legginsy noszone regularnie zapobiegają tworzeniu się nowych zmian żylakowych.</h2>';

function headingRepairProduct(array $attributes = []): Product
{
    static $n = 0;
    $n++;

    return Product::query()->create(array_merge([
        'name' => 'Legginsy przeciwżylakowe '.$n,
        'slug' => 'legginsy-przeciwzylakowe-'.$n,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'ortezka-old',
        'external_id' => 'p'.(14000 + $n),
        'description' => HEADING_REPAIR_PDF_LINES,
        'short_description' => '<p>Legginsy uciskowe CCL2.</p>',
    ], $attributes));
}

it('turns PDF lines stored as headings into joined paragraphs and a list', function (): void {
    $repair = DescriptionHeadingRepair::repair(HEADING_REPAIR_PDF_LINES);

    expect($repair['html'])
        ->not->toContain('<h2>')
        ->toContain('<p>Medyczne kryjące legginsy przeciwżylakowe - eleganckie, idealnie przylegające, trwałe, skuteczne - ucisk 30-35 mmHg (II klasa kompresji) 200 den</p>')
        ->toContain('<p>Zalecane w przypadku:</p>')
        ->toContain('<ul><li>niewydolności układu żylnego kończyn dolnych</li><li>po skleroterapii oraz po operacji żylaków</li><li>pomocne są także w leczeniu zespołu POTS, coraz częściej występującego po długim przechorowaniu COVID.</li></ul>')
        ->toContain('<p>Legginsy noszone regularnie zapobiegają tworzeniu się nowych zmian żylakowych.</p>')
        ->and($repair['converted'])->toBe(3)
        ->and($repair['merged'])->toBe(2)
        ->and($repair['lists'])->toBe(1);
});

it('keeps short headings and unwraps headings used as list items', function (): void {
    $html = '<h3>Ortezy CTi zapewniają stabilizację stawu kolanowego</h3><h3></h3><h3><strong>Wskazania:</strong></h3>'
        .'<ul><li><h3>Zwichnięcie i podwichnięcie rzepki</h3></li><li><h3>Syndrom rzepkowo-udowy</h3></li></ul>'
        .'<h3>Wykonywana na zamówienie orteza wyposażona jest w zawiasy Accutrac z ogranicznikami wyprostu, które płynnie zmieniają</h3>'
        .'<h3>położenie wraz z kolanem.</h3>';

    expect(DescriptionHeadingRepair::repair($html)['html'])->toBe(
        '<h3>Ortezy CTi zapewniają stabilizację stawu kolanowego</h3><h3><strong>Wskazania:</strong></h3>'
        .'<ul><li>Zwichnięcie i podwichnięcie rzepki</li><li>Syndrom rzepkowo-udowy</li></ul>'
        .'<p>Wykonywana na zamówienie orteza wyposażona jest w zawiasy Accutrac z ogranicznikami wyprostu, które płynnie zmieniają położenie wraz z kolanem.</p>'
    );
});

it('turns dash lines stored as headings into one list', function (): void {
    $html = '<h3>WSKAZANIA:</h3><h3><span>-</span><span>po operacjach jamy brzusznej</span></h3><h3><br>-ogranicza powiększanie się przepuklin</h3><h3>-wspomaga utrzymanie sprzętu stomijnego</h3><h3>SPOSÓB ZAKŁADANIA:</h3>';

    expect(DescriptionHeadingRepair::repair($html)['html'])->toBe(
        '<h3>WSKAZANIA:</h3><ul><li><span></span><span>po operacjach jamy brzusznej</span></li><li>ogranicza powiększanie się przepuklin</li><li>wspomaga utrzymanie sprzętu stomijnego</li></ul><h3>SPOSÓB ZAKŁADANIA:</h3>'
    );
});

it('keeps a product name heading followed by a lower-level code line', function (): void {
    $repair = DescriptionHeadingRepair::repair('<h2>Ligaflex® Classic Open</h2><h3><strong>nr ID: 2437 02</strong></h3><p>Pełne otwarcie ułatwiające zakładanie.</p>');

    expect($repair['html'])->toBe('<h2>Ligaflex® Classic Open</h2><p><strong>nr ID: 2437 02</strong></p><p>Pełne otwarcie ułatwiające zakładanie.</p>');
});

// RelaxSan woollen knee-highs (product 9775): one short heading split over two <h2> lines.
it('joins a short heading wrapped over two lines into one heading', function (): void {
    $repair = DescriptionHeadingRepair::repair('<h2 style="text-align: center;"><strong>Podkolanówki uciskowe z wełną i kaszmirem</strong></h2><h2 style="text-align: center;"><strong>idealne na jesień i zimę</strong></h2><p>Tekst.</p>');

    expect($repair['html'])->toBe('<h2 style="text-align: center;"><strong>Podkolanówki uciskowe z wełną i kaszmirem</strong> <strong>idealne na jesień i zimę</strong></h2><p>Tekst.</p>')
        ->and($repair['converted'])->toBe(0)
        ->and($repair['merged'])->toBe(1);
});

it('keeps the text alignment of a converted heading and drops its other inline style', function (): void {
    $repair = DescriptionHeadingRepair::repair('<h2 style="text-align: center; font-size: 12pt; line-height: 100%;">Miękkie i komfortowe profilaktyczne przeciwżylakowe podkolanówki uciskowe na pierwsze objawy zmęczenia nóg</h2><p>Tekst.</p>');

    expect($repair['html'])->toBe('<p style="text-align: center;">Miękkie i komfortowe profilaktyczne przeciwżylakowe podkolanówki uciskowe na pierwsze objawy zmęczenia nóg</p><p>Tekst.</p>');
});

it('returns descriptions without body-text headings unchanged, byte for byte', function (?string $html): void {
    expect(DescriptionHeadingRepair::repair($html)['html'])->toBe($html);
})->with([
    'null' => [null],
    'no headings' => ['<p>Lekki wózek&nbsp;o aluminiowej ramie.<br/></p>'],
    'real headings, empty ones too' => ["<h2>Opis</h2>\n<h3></h3><p style='x'>Tekst.</p><h3>Wskazania:</h3><ul><li>bóle</li></ul>"],
]);

it('previews without writing, then writes with a backup and rolls back', function (): void {
    $broken = headingRepairProduct();
    $fine = headingRepairProduct(['description' => '<h2>Opis</h2><p>Tekst.</p>']);
    $other = headingRepairProduct(['external_source' => 'qmed']);

    $this->artisan('catalogue:repair-description-headings', ['--source' => ['ortezka-old']])
        ->expectsOutput('SCANNED=2')
        ->expectsOutput('CHANGES=1')
        ->expectsOutput('SOURCE ortezka-old: 1')
        ->expectsOutput('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($broken->fresh()->description)->toBe(HEADING_REPAIR_PDF_LINES);

    $this->artisan('catalogue:repair-description-headings', ['--source' => ['ortezka-old'], '--write' => true])
        ->expectsOutput('WRITTEN=1')
        ->assertSuccessful();

    expect($broken->fresh()->description)->not->toContain('<h2>')->toContain('<ul><li>')
        ->and($broken->fresh()->short_description)->toBe('<p>Legginsy uciskowe CCL2.</p>')
        ->and($fine->fresh()->description)->toBe('<h2>Opis</h2><p>Tekst.</p>')
        ->and($other->fresh()->description)->toBe(HEADING_REPAIR_PDF_LINES);

    $backup = Storage::disk('local')->files('catalogue-repairs')[0];

    $this->artisan('catalogue:repair-description-headings', ['--rollback' => $backup])
        ->expectsOutput('RESTORED=1 OF 1')
        ->assertSuccessful();

    expect($broken->fresh()->description)->toBe(HEADING_REPAIR_PDF_LINES);
});
