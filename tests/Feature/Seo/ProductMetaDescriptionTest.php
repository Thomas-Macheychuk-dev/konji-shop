<?php

use App\Enums\AttributeDisplayType;
use App\Enums\CategoryStatus;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Seo\ProductMetaDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('recognises weak meta descriptions', function (?string $meta, bool $weak): void {
    expect(ProductMetaDescription::isWeak($meta))->toBe($weak);
})->with([
    'empty' => [null, true],
    'short' => ['Orteza stopy ze stabilizatorem stawu skokowego.', true],
    'supplier breadcrumb' => ['Vermeiren Sprzęt przeciwodleżynowy Poduszki przeciwodleżynowe VICAIR ACTIVE O2', true],
    'supplier shop' => ['Sklep RelaxSan oferuje Pończochy przeciwżylakowe do paska 280 DEN 2 klasa ucisku 22-27 mmHg.', true],
    'shop medi' => ['Odkryj pończochy Mediven Forte w Shop Medi. Trwałe, wygodne, wykonane z dzianiny o wysokiej gęstości.', true],
    'boilerplate' => ['bluza kosmetyczna damska ze spandexem MIA. Sprawdź opis i parametry produktu w Ortezka.pl.', true],
    'good' => ['Poduszka przeciwodleżynowa z komorami powietrznymi. Pokrowiec zdejmowany, do prania w 60°C, dostępne cztery rozmiary.', false],
    'scraped page tabs' => ['Orteza stawu nadgarstkowego SZW-01 Opis Wskazania Dostępne rozmiary Rozmiar UNI Detale produktu Powiązane produkty', true],
    'sizes mentioned in real copy' => ['Różne modele dętek do wózków inwalidzkich – dostępne rozmiary i typy wentyli: prosty, 90/30, 90/90, 45/45 – do wózków aktywnych i standardowych', false],
    'size prompt in marketing copy' => ['Wybierz ortezę kciuka AT53065! Komfortowa tkanina welurowa, aluminiowa szyna i doskonałe wsparcie w leczeniu urazów. Sprawdź dostępne rozmiary.', false],
    'supplier shop sales line' => ['Kup Seni Super pieluchomajtki dla dorosłych zapinane na rzepy za 19,25 zł | Darmowa dostawa od 119 zł - już w 24h', true],
    'broken list punctuation' => ['Przeciążenia mięśnia brzuchatego łydki,. Niewydolność krążenia kończyn dolnych,. Zapalenie rozcięgna.', true],
    'supplier stylesheet' => ['.produkty { font-family: system-ui, -apple-system, Arial, sans-serif; color: #333333; max-width: 1150px; margin: 0 auto; line-height: 1.6; background-color: #fcfcfc; } .', true],
]);

it('repairs broken list punctuation in stored descriptions and keeps valid long ones whole', function (): void {
    expect(ProductMetaDescription::clean('Przeciążenia mięśnia łydki,. Niewydolność krążenia,. Zapalenie rozcięgna podeszwowego,.'))
        ->toBe('Przeciążenia mięśnia łydki. Niewydolność krążenia. Zapalenie rozcięgna podeszwowego.');

    $long = 'POKROWIEC ELASTYCZNY – miękki i przyjemny w dotyku pokrowiec wykonany z „oddychającej” dzianiny elastycznej. '
        .'Doskonale dopasowuje się poduszki, a tym samym, idealnie odwzorowuje jej kształt. '
        .'Materiał odznacza się niebywałą delikatnością oraz funkcją sprawnego odprowadzania wilgoci.';

    expect(ProductMetaDescription::clean('<p>'.$long.'</p>'))->toBe($long)
        ->and(ProductMetaDescription::isWeak($long))->toBeFalse();
});

it('drops trailing list commas and list lead-ins when building from the description', function (): void {
    $html = '<p>Dzięki bazie peruki Rich Mono zyskujesz:</p><ul><li>naturalny prześwit skóry na górze głowy,</li><li>lekkość i przewiewność przez cały dzień noszenia,</li></ul>';

    expect(ProductMetaDescription::build($html, null, 'Rich Mono'))
        ->toBe('Naturalny prześwit skóry na górze głowy. Lekkość i przewiewność przez cały dzień noszenia.');
});

it('never rebuilds a description from scraped page tabs or shop wording', function (): void {
    $scraped = '<p>Kolano Orteza stawu kolanowego DR-K092 Orteza stawu kolanowego DR-K092 Opis Wskazania Dostępne rozmiary Rozmiar M L XL cm 26 – 31 31 – 36 36 – 41 Detale produktu Powiązane produkty Masz jakieś pytania? Jeśli potrzebujesz pomocy lub dodatkowych informacji skontaktuj się z nami mailowo lub telefonicznie</p>';

    expect(ProductMetaDescription::build($scraped, null, 'Orteza stawu kolanowego DR-K092'))->toBeNull();

    $shop = '<p>W naszym sklepie internetowym znajdziesz pełną gamę dętek do wózków inwalidzkich, zaprojektowanych z myślą o niezawodności.</p>'
        .'<p>Dętki są dostępne w rozmiarach od 12 do 24 cali, z wentylami prostymi i kątowymi do wózków aktywnych.</p>';

    expect(ProductMetaDescription::build($shop, null, 'Dętki'))
        ->toBe('Dętki są dostępne w rozmiarach od 12 do 24 cali, z wentylami prostymi i kątowymi do wózków aktywnych.');
});

it('builds whole sentences from the product description without headings or tables', function (): void {
    $html = '<h2>VICAIR ACTIVE O2</h2><p>Poduszka z komorami powietrznymi dopasowuje się do kształtu ciała. Pokrowiec jest zdejmowany i można go prać.</p>'
        .'<table><tr><td>Waga</td><td>1,2 kg</td></tr></table><p>Dostępna w czterech rozmiarach dopasowanych do szerokości siedziska wózka.</p>';

    $meta = ProductMetaDescription::build($html, null, 'VICAIR ACTIVE O2');

    expect($meta)->toBe('Poduszka z komorami powietrznymi dopasowuje się do kształtu ciała. Pokrowiec jest zdejmowany i można go prać.')
        ->and(mb_strlen($meta))->toBeLessThanOrEqual(ProductMetaDescription::MAX_LENGTH)
        ->and($meta)->not->toContain('Waga');
});

it('removes supplier shop wording and cuts a single long sentence at a word boundary', function (): void {
    $long = '<p>Sklep RelaxSan oferuje pończochy przeciwżylakowe do paska wykonane z miękkiej przędzy z mikrofibry, która zapewnia stopniowany ucisk od kostki aż do uda przez cały dzień noszenia bez uczucia ściskania.</p>';
    $meta = ProductMetaDescription::build($long, null, 'Pończochy');

    expect($meta)->toStartWith('Pończochy przeciwżylakowe do paska')
        ->and($meta)->toEndWith('…')
        ->and(mb_strlen($meta))->toBeLessThanOrEqual(ProductMetaDescription::MAX_LENGTH)
        ->and($meta)->not->toContain('Sklep');
});

it('never uses manufacturer or contact details as the meta description', function (): void {
    $html = '<p>Materac HF6001 bez pompy.</p><p>Producent: Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa, www.rehafund.pl, e-mail: info@rehafund.pl.</p>';

    expect(ProductMetaDescription::build($html, null, 'Materac HF6001'))->toBeNull();

    $html .= '<p>Materac przeciwodleżynowy o konstrukcji bąbelkowej wykonany z PVC, przeznaczony do stosowania z pompą zmiennociśnieniową.</p>';

    expect(ProductMetaDescription::build($html, null, 'Materac HF6001'))
        ->toBe('Materac HF6001 bez pompy. Materac przeciwodleżynowy o konstrukcji bąbelkowej wykonany z PVC, przeznaczony do stosowania z pompą zmiennociśnieniową.');
});

it('never cuts a word in half and capitalises lowercase list items', function (): void {
    $wig = '<p>Model Ginger to peruka z włosów syntetycznych utkanych na bazie, którą charakteryzuje wykonanie maszynowe na tresach, mikroskóra na czubku głowy oraz linia przedziałka.</p>';
    $meta = ProductMetaDescription::build($wig, null, 'Ginger');

    expect($meta)->toEndWith('głowy oraz…')
        ->and(mb_strlen($meta))->toBeLessThanOrEqual(ProductMetaDescription::MAX_LENGTH);

    $list = '<ul><li>model dostępny w kilku wersjach artykulatora</li><li>miękkie, naturalne dziąsła i realistyczne zęby</li><li>kompatybilny z wszystkimi fantomami NISSIN</li></ul>';

    expect(ProductMetaDescription::build($list, null, 'Model PDI2001'))
        ->toBe('Model dostępny w kilku wersjach artykulatora. Miękkie, naturalne dziąsła i realistyczne zęby. Kompatybilny z wszystkimi fantomami NISSIN.');
});

it('returns nothing when the description is too thin to describe the product', function (): void {
    expect(ProductMetaDescription::build('<p>Orteza kolana.</p>', 'Orteza.', 'Orteza kolana'))->toBeNull();
});

it('previews, writes with a backup and rolls back weak product meta descriptions', function (): void {
    Storage::fake('local');
    $weak = Product::query()->forceCreate([
        'name' => 'VICAIR ACTIVE O2', 'slug' => 'vicair-active-o2', 'status' => ProductStatus::ACTIVE,
        'seo_description' => 'Vermeiren Sprzęt przeciwodleżynowy Poduszki przeciwodleżynowe VICAIR ACTIVE O2',
        'description' => '<p>Poduszka z komorami powietrznymi dopasowuje się do kształtu ciała. Pokrowiec jest zdejmowany i można go prać.</p>',
    ]);
    $good = Product::query()->forceCreate([
        'name' => 'Good', 'slug' => 'good', 'status' => ProductStatus::ACTIVE,
        'seo_description' => 'Poduszka przeciwodleżynowa z komorami powietrznymi. Pokrowiec zdejmowany, do prania w 60°C, dostępne cztery rozmiary.',
        'description' => '<p>Inny opis produktu, który nie powinien zostać użyty, bo meta jest już dobra.</p>',
    ]);
    $thin = Product::query()->forceCreate([
        'name' => 'Thin', 'slug' => 'thin', 'status' => ProductStatus::ACTIVE, 'seo_description' => null,
        'description' => '<p>Krótki opis.</p>', 'external_source' => 'eldan',
    ]);
    Product::query()->forceCreate([
        'name' => 'Archived', 'slug' => 'archived', 'status' => ProductStatus::ARCHIVED, 'seo_description' => null,
        'description' => '<p>Poduszka z komorami powietrznymi dopasowuje się do kształtu ciała. Pokrowiec jest zdejmowany i można go prać.</p>',
    ]);

    expect(Artisan::call('seo:product-meta-descriptions'))->toBe(0)
        ->and(Artisan::output())->toContain('WEAK_META=2')->toContain('REBUILT_META=1')->toContain('NO_SOURCE eldan=1')->toContain('MODE=READ_ONLY');

    expect(Artisan::call('seo:product-meta-descriptions', ['--show-unusable' => 1]))->toBe(0)
        ->and(Artisan::output())->toContain('UNUSABLE '.$thin->id.' [eldan] Thin')->toContain('TEXT(12): Krótki opis.');

    expect(Artisan::call('seo:product-meta-descriptions', ['--write' => true]))->toBe(0);
    $output = Artisan::output();
    $backup = trim(str($output)->after('BACKUP=')->before("\n"));
    expect($output)->toContain('WRITTEN_META=1')
        ->and($weak->fresh()->seo_description)->toBe('Poduszka z komorami powietrznymi dopasowuje się do kształtu ciała. Pokrowiec jest zdejmowany i można go prać.')
        ->and($good->fresh()->seo_description)->toStartWith('Poduszka przeciwodleżynowa')
        ->and($thin->fresh()->seo_description)->toBeNull();

    expect(Artisan::call('seo:product-meta-descriptions', ['--rollback' => $backup]))->toBe(0)
        ->and(Artisan::output())->toContain('RESTORED_META=1 OF 1')
        ->and($weak->fresh()->seo_description)->toBe('Vermeiren Sprzęt przeciwodleżynowy Poduszki przeciwodleżynowe VICAIR ACTIVE O2');
});

it('skips advertiser disclosures, manual links and file names and drops list bullets', function (): void {
    $html = '<p>Klipsy mocujące do wszystkich kul FDI:</p><p>• wyposażone w system bezpieczeństwa, • dopasowane do wszystkich modeli kul FDI,</p>'
        .'<p>Podmiot prowadzący reklamę: Antar Spółka Jawna.</p><p>User manual (multiversion).</p><p>CE_Vicky_2024-07-23_pl.pdf</p>';

    expect(ProductMetaDescription::build($html, null, 'Klipsy FDI'))
        ->toBe('Wyposażone w system bezpieczeństwa. Dopasowane do wszystkich modeli kul FDI.');
});

it('ignores the manuals and medical notice the vermeiren importer appends', function (): void {
    $html = '<p>Ułatwia osobom starszym wchodzenie do wanny i wychodzenie z niej bez pomocy drugiej osoby.</p>'
        .'<section class="vermeiren-documents"><h2>Dokumenty i materiały</h2><h3>Instrukcje i materiały wideo</h3><ul>'
        .'<li><a href="https://d1epzvmd6naoje.cloudfront.net/products/vermeiren/x/documents/manual/user-manual.pdf">User manual (multi version)</a></li>'
        .'<li><a href="https://d1epzvmd6naoje.cloudfront.net/products/vermeiren/x/documents/ce/ce-vicky.pdf">Deklaracja zgodności CE dla modelu Vicky</a></li></ul></section>'
        .'<section class="vermeiren-medical-notice"><p><strong>To jest wyrób medyczny. Używaj go zgodnie z instrukcją używania lub etykietą.</strong></p></section>';

    expect(ProductMetaDescription::build($html, null, 'Vicky'))
        ->toBe('Ułatwia osobom starszym wchodzenie do wanny i wychodzenie z niej bez pomocy drugiej osoby.');
});

it('skips bold headings, all-caps slogans and photo captions before the first real sentence', function (): void {
    $eldan = '<p><strong>Twoja pierwsza bluza medyczna – lekka i uniwersalna</strong></p><p>Lekka i uniwersalna bluza medyczna z zaokrąglonym dekoltem to idealny wybór dla osób rozpoczynających naukę lub praktykę w zawodzie. Klasyczny krój zapewnia swobodę ruchów i komfort noszenia przez cały dzień.</p>';

    expect(ProductMetaDescription::build($eldan, null, 'Bluza MELODY'))
        ->toBe('Lekka i uniwersalna bluza medyczna z zaokrąglonym dekoltem to idealny wybór dla osób rozpoczynających naukę lub praktykę w zawodzie.');

    $vermeiren = '<p dir="ltr"><span><strong>EZ1 – komfort, stabilizacja i indywidualne dopasowanie</strong></span></p><p>POCZUJESZ ULGĘ W BÓLU STÓP, KOLAN, BIODER I PLECÓW</p>'
        .'<p>Modelka w białym żakiecie siedzi na wózku w kolorze grafitowym.</p><p>Wózek model EZ1 zapewnia użytkownikowi stabilną, ergonomiczną pozycję siedzącą przez cały czas użytkowania.</p>';

    expect(ProductMetaDescription::build($vermeiren, null, 'EZ1'))
        ->toBe('Wózek model EZ1 zapewnia użytkownikowi stabilną, ergonomiczną pozycję siedzącą przez cały czas użytkowania.');
});

it('keeps a bold paragraph that is the description itself and splits on line breaks with attributes', function (): void {
    $herdegen = '<p><b><strong><br>Wózek Albatros </strong>to świetne wsparcie dla osób niepełnosprawnych i pacjentów o ograniczonych zdolnościach poruszania.<br><br></b></p>';

    expect(ProductMetaDescription::build($herdegen, null, 'Albatros'))
        ->toBe('Wózek Albatros to świetne wsparcie dla osób niepełnosprawnych i pacjentów o ograniczonych zdolnościach poruszania.');

    $timago = '<p data-start="112"><strong data-start="112">Automatyczne składanie jednym przyciskiem</strong><br data-start="159"> <span>Lekka, aluminiowa rama składa się samoczynnie.</span></p>';

    expect(ProductMetaDescription::build($timago, null, 'iFold'))
        ->toBe('Automatyczne składanie jednym przyciskiem. Lekka, aluminiowa rama składa się samoczynnie.');
});

it('cuts the next sentence instead of giving up when the first one is too short alone', function (): void {
    $html = '<p>Absolutną prawdą jest, że ciąża to nie choroba. Jednakże, jest to okres wzmożonego obciążenia i wysiłku dla naszego organizmu, co często przekłada się na dolegliwości stóp.</p>';

    $meta = ProductMetaDescription::build($html, null, 'FootWave MAMA');

    expect($meta)->toStartWith('Absolutną prawdą jest, że ciąża to nie choroba. Jednakże')
        ->toEndWith('…')
        ->and(mb_strlen($meta))->toBeLessThanOrEqual(ProductMetaDescription::MAX_LENGTH);
});

it('does not end a sentence at a Polish abbreviation', function (): void {
    $meta = ProductMetaDescription::build(
        '<p>Problem nietrzymania moczu dotyka aż ok. 10% populacji. Ponad 2 miliony osób w Polsce potrzebuje specjalistycznych produktów.</p>',
        null,
        'Seni Super',
    );

    expect($meta)->toStartWith('Problem nietrzymania moczu dotyka aż ok. 10% populacji. Ponad 2 miliony osób');
});

it('reads old-shop copy written as headings and lists split mid-sentence when nothing else qualifies', function (): void {
    // Old shop (product 15307): the whole description sits in <h3> headings.
    $headings = '<h3>Thuasne Ortel® P Pas krzyżowo biodrowy</h3><div><h3><strong>nr ID: 2730 01</strong></h3>'
        .'<h3>Poduszeczki silikonowe 10,5 x 7 cm (zwiększają komfort i skuteczność podtrzymywania).</h3>'
        .'<h3><br />Podkładki biodrowe można wymieniać i regulować.<br /><br /><strong>Wersje :</strong></h3>'
        .'<ul><li><h3>jednostronna (2730 01)</h3></li></ul><h3><strong>Wskazania do zastosowania:</strong></h3></div>';

    expect(ProductMetaDescription::build($headings, null, 'Thuasne Ortel 2730 pas przepuklinowy jednostronny'))
        ->toBe('Thuasne Ortel® P Pas krzyżowo biodrowy. Poduszeczki silikonowe 10,5 x 7 cm (zwiększają komfort i skuteczność podtrzymywania).');

    // Vermeiren (product 268): one sentence split over three list items.
    $list = '<ul dir="ltr"> <li><span>Tapicerowany stolik z półokrągłym wycięciem,</span></li> <li><span>na czterech kółkach,</span></li> <li><span>konstrukcja składana.</span></li></ul>'
        .'<section class="vermeiren-colors"><h2>Dostępne kolory</h2><h3>Kolor ramy</h3><ul><li>C16 dotted niebieski</li></ul></section>'
        .'<section class="vermeiren-medical-notice"><p><strong>To jest wyrób medyczny. Używaj go zgodnie z instrukcją używania lub etykietą.</strong></p></section>';

    expect(ProductMetaDescription::build($list, null, '268'))
        ->toBe('Tapicerowany stolik z półokrągłym wycięciem, na czterech kółkach, konstrukcja składana.');

    // Sentences glued without a space.
    expect(ProductMetaDescription::build('<h3>Podkładki biodrowe można wymieniać.Pas zapinany na rzep, z poduszeczką silikonową.</h3>', null, 'Pas'))
        ->toBe('Podkładki biodrowe można wymieniać. Pas zapinany na rzep, z poduszeczką silikonową.');
});

it('builds a factual meta description from the product data when the description has no usable text', function (): void {
    $sandal = metaProduct('Obuwie medyczne damskie BW 172 Wojdak', '<h2>Opis</h2><p>Sandały w kolorze białym.</p>', 'Wojdak', 'Obuwie medyczne', ['36', '37', '38', '39', '40', '41']);

    expect(ProductMetaDescription::fromProductData($sandal))
        ->toBe('Obuwie medyczne damskie BW 172 Wojdak. Sandały w kolorze białym. Rozmiary: 36–41.');

    // Only contact details and a parameter list; the company suffix is dropped from the brand.
    $footrest = metaProduct(
        'Podnóżek do wózka inwalidzkiego RF-3, para',
        '<p>Opis towaru Producent: Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa, www.rehafund.pl</p><p>Parametry produktu Podatek VAT 23,00% Kod EAN 5903940701448</p>',
        'Reha Fund sp. z o.o.',
        'Akcesoria do wózków inwalidzkich',
        [],
        'Podnóżek do wózka inwalidzkiego RF-3, para. Symbol: CZZ/R/POD/07/P.',
    );

    expect(ProductMetaDescription::fromProductData($footrest))
        ->toBe('Podnóżek do wózka inwalidzkiego RF-3, para marki Reha Fund – akcesoria do wózków inwalidzkich.');

    // A scraped shop footer: the old meta description's sentence is used instead.
    $forceps = metaProduct(
        'Kleszczyki naczyniowe Kocher',
        '<ul><li>O sklepie</li><li>O firmie</li><li>Zamówienia</li><li>Warunki dostawy</li><li>Gwarancja i reklamacje</li><li>Kontakt</li></ul>'
        .'<p>Parametry produktu</p><p>Jednostka miary szt.</p><p>Numer katalogowy KN-158-120-ZMS</p>',
        null,
        'Narzędzia chirurgiczne',
        [],
        'Kleszczyki naczyniowe typu Kocher - zagięte o długości 12 cm.',
    );

    expect(ProductMetaDescription::fromProductData($forceps))
        ->toBe('Kleszczyki naczyniowe Kocher – narzędzia chirurgiczne. Kleszczyki naczyniowe typu Kocher - zagięte o długości 12 cm.');

    // A description that starts with the name opens the text in its place; sizes are listed when few.
    $sheet = metaProduct('Prześcieradło jersey z gumą', '<p>Prześcieradło jersey z gumą na materac roz. 60x120 cm</p>', 'BabyMatex', 'Dla dzieci', ['S', 'M', 'L'], null, 'Pościel');

    expect(ProductMetaDescription::fromProductData($sheet))
        ->toBe('Prześcieradło jersey z gumą na materac roz. 60x120 cm marki BabyMatex – pościel. Rozmiary: S, M, L.');

    // Sizes imported in the wrong option order still read in order.
    $sneakers = metaProduct('Męskie sneakersy KD MED 226', '', 'Eldan', 'Obuwie medyczne męskie', ['43', '40', '42'], null, null, [2, 0, 1]);

    expect(ProductMetaDescription::fromProductData($sneakers))
        ->toBe('Męskie sneakersy KD MED 226 marki Eldan – obuwie medyczne męskie. Rozmiary: 40, 42, 43.');

    // Many sizes with labels that make no range are not listed.
    $insoles = metaProduct('Slimflex Simple 3/4 - średnia gęstość A50', '', null, 'Bazy do produkcji wkładek', ['CS (30-32)', 'CL (33-35)', 'XS (36-38)', 'S (39-41)', 'M (42-44)', 'XXL (49 - 51)']);

    expect(ProductMetaDescription::fromProductData($insoles))
        ->toBe('Slimflex Simple 3/4 - średnia gęstość A50 – bazy do produkcji wkładek. Sprawdź dostępne rozmiary.');

    // Brand or category but nothing else: a short line still beats boilerplate; the bare name alone does not.
    expect(ProductMetaDescription::fromProductData(metaProduct('Wojdak T1072 Fartuch', '', 'Wojdak', 'Fartuchy medyczne damskie', [])))
        ->toBe('Wojdak T1072 Fartuch – fartuchy medyczne damskie.')
        ->and(ProductMetaDescription::fromProductData(metaProduct('Krzesło pod prysznic na kółkach z oparciem Thuasne', '', null, null, [])))->toBeNull();

    // Too little to say: nothing rather than a padded line.
    expect(ProductMetaDescription::fromProductData(metaProduct('Testowy Produkt', '<p>Test123.</p>', null, null, [])))->toBeNull();
});

it('rebuilds weak meta descriptions from the product data in the command', function (): void {
    $sandal = metaProduct('Obuwie medyczne damskie BW 172 Wojdak', '<h2>Opis</h2><p>Sandały w kolorze białym.</p>', 'Wojdak', 'Obuwie medyczne', ['36', '41'], 'Obuwie medyczne damskie BW 172 Wojdak. Sandały w kolorze białym.');

    expect(Artisan::call('seo:product-meta-descriptions', ['--write' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('REBUILT_META=1 FROM_DESCRIPTION=0 FROM_PRODUCT_DATA=1')->toContain('FROM_PRODUCT_DATA')
        ->and($sandal->fresh()->seo_description)->toBe('Obuwie medyczne damskie BW 172 Wojdak. Sandały w kolorze białym. Rozmiary: 36, 41.');

    // A short fallback is written too; on the next run it is reported as kept, not as unusable.
    $apron = metaProduct('Wojdak T1072 Fartuch', '', 'Wojdak', 'Fartuchy medyczne damskie', []);
    Artisan::call('seo:product-meta-descriptions', ['--write' => true]);

    expect($apron->fresh()->seo_description)->toBe('Wojdak T1072 Fartuch – fartuchy medyczne damskie.')
        ->and(Artisan::call('seo:product-meta-descriptions'))->toBe(0)
        ->and(Artisan::output())->toContain('WEAK_META=1')->toContain('NO_USABLE_DESCRIPTION=0')->toContain('SHORT_FALLBACK_KEPT=1');

    // The new text is not weak, so a second run leaves it alone.
    expect(Artisan::call('seo:product-meta-descriptions'))->toBe(0)
        ->and(Artisan::output())->toContain('WEAK_META=1')->toContain('SHORT_FALLBACK_KEPT=1');
});

it('keeps the fallback free of reworded names, promotions, supplier categories, notices and option labels', function (): void {
    // Wojdak: the promo category gives its first part, the old meta only rewords the name, sizes sort naturally.
    $apron = metaProduct('Wojdak T1068 Fartuch', '<h2>Opis</h2><h2>Tabela rozmiarów</h2><p><a href="#">Zobacz tabelę rozmiarową Wojdak</a></p>', 'Wojdak', 'Odzież — Okazje', ['54', '40', '56', '52'], 'Fartuch T1068 Wojdak. Elastyczny pas.');

    expect(ProductMetaDescription::fromProductData($apron))
        ->toBe('Wojdak T1068 Fartuch – odzież. Elastyczny pas. Rozmiary: 40, 52, 54, 56.');

    // Reha Fund: the medical-device notice is no description; a supplier-named category is skipped.
    $basket = metaProduct('Koszyk do chodzika czterokołowego RF-615', '<p>To jest wyrób medyczny. Używaj go zgodnie z instrukcją używania lub etykietą.</p>', 'Reha Fund', 'Rehafund', [], null, 'Akcesoria do podpórek i balkoników');

    expect(ProductMetaDescription::fromProductData($basket))
        ->toBe('Koszyk do chodzika czterokołowego RF-615 marki Reha Fund – akcesoria do podpórek i balkoników.');

    // Iconic: a brand before the dash is dropped, option lines are not sentences, letter sizes keep their order.
    $insole = metaProduct('Slimflex Simple 3/4 - mała gęstość A30 Shore', '<p>Rozmiar: Rozmiar S.</p><p>Rozmiar: Rozmiar M.</p>', null, 'SLIMFLEX - Bazy do produkcji wkładek', ['Rozmiar XL', 'Rozmiar S', 'Rozmiar M'], null);

    expect(ProductMetaDescription::fromProductData($insole))
        ->toBe('Slimflex Simple 3/4 - mała gęstość A30 Shore – bazy do produkcji wkładek. Rozmiary: S, M, XL.');

    // Eldan: a lowercase name is capitalised and a bare model code is no sentence.
    $sneakers = metaProduct('męskie wygodne skórzane sneakersy KD MED 226', '<p>KM MED 226</p><table><tr><td>40</td></tr></table>', 'Eldan', 'Obuwie medyczne męskie', ['45', '40', '43']);

    expect(ProductMetaDescription::fromProductData($sneakers))
        ->toBe('Męskie wygodne skórzane sneakersy KD MED 226 marki Eldan – obuwie medyczne męskie. Rozmiary: 40, 43, 45.');

    // Sanipur: "rozm." does not end the sentence.
    $blanket = metaProduct('BabyMatex Kocyk z microfibry BONO', '<p>Kocyk z mikrofibry Kaszmirowy Dotyk, rozm. 75*100</p>', 'BabyMatex', 'Kocyki', []);

    expect(ProductMetaDescription::fromProductData($blanket))
        ->toBe('BabyMatex Kocyk z microfibry BONO – kocyki. Kocyk z mikrofibry Kaszmirowy Dotyk, rozm. 75*100.');

    // Iconic: "Wariant:" option lines are no sentences.
    $glue = metaProduct('Klej Renia Ortec', '<p>Wariant: 4 kg.</p><p>Wariant: 10 kg.</p><p>Klej do materiałów ortopedycznych</p>', null, 'Kleje', []);

    expect(ProductMetaDescription::fromProductData($glue))
        ->toBe('Klej Renia Ortec – kleje. Klej do materiałów ortopedycznych.');

    // Ortezka: a category starting with "Kule," is still lowercased.
    $cane = metaProduct('Laska aluminiowa z uchwytem typu T', '', 'Thuasne', 'Kule, laski, trójnogi i czwórnogi', []);

    expect(ProductMetaDescription::fromProductData($cane))
        ->toBe('Laska aluminiowa z uchwytem typu T marki Thuasne – kule, laski, trójnogi i czwórnogi.');
});

/**
 * @param  list<string>  $sizes
 */
function metaProduct(string $name, string $description, ?string $brand, ?string $category, array $sizes, ?string $oldMeta = null, ?string $parentCategory = null, array $sizeOrder = []): Product
{
    static $sequence = 0;
    $sequence++;

    $product = Product::query()->forceCreate([
        'name' => $name, 'slug' => 'meta-product-'.$sequence, 'status' => ProductStatus::ACTIVE,
        'description' => $description, 'seo_description' => $oldMeta, 'external_source' => 'test',
    ]);

    if ($brand !== null) {
        $producer = Attribute::query()->firstOrCreate(['slug' => 'producent'], ['name' => 'Producent', 'display_type' => AttributeDisplayType::SELECT]);
        $product->attributeValues()->attach(AttributeValue::query()->create(['attribute_id' => $producer->id, 'value' => $brand, 'slug' => 'brand-'.$sequence])->id);
    }

    if ($category !== null) {
        $parent = $parentCategory === null ? null
            : Category::query()->create(['slug' => 'meta-parent-'.$sequence, 'name' => $parentCategory, 'status' => CategoryStatus::ACTIVE]);
        $leaf = Category::query()->create(['slug' => 'meta-category-'.$sequence, 'name' => $category, 'status' => CategoryStatus::ACTIVE, 'parent_id' => $parent?->id]);
        $product->categories()->attach($leaf->id, ['is_primary' => true]);
    }

    $size = Attribute::query()->firstOrCreate(['slug' => 'meta-size'], ['name' => 'Rozmiar', 'display_type' => AttributeDisplayType::SELECT]);

    foreach ($sizes as $index => $label) {
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'sku' => 'META-'.$sequence.'-'.$index, 'is_default' => $index === 0, 'status' => ProductVariantStatus::ACTIVE]);
        $variant->attributeValues()->attach(AttributeValue::query()->create(['attribute_id' => $size->id, 'value' => $label, 'slug' => 'size-'.$sequence.'-'.$index, 'sort_order' => $sizeOrder[$index] ?? 0])->id);
    }

    return $product->load(['categories.parent.parent.parent', 'attributeValues.attribute', 'variants.attributeValues.attribute']);
}
