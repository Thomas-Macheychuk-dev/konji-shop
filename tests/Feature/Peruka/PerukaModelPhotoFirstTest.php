<?php

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Images\RemoteImageImporter;
use App\Services\Peruka\PerukaPhotoOrder;
use App\Services\Peruka\PerukaProductImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const WIG_MEDIA = 'https://www.peruka.pl/media/products/028c0b0c56b48b548584ed6b3066b843/images/';

it('tells peruka.pl colour samples from model photos and charts', function (): void {
    foreach (['15-23-6R.jpg', '61.jpg', '2.jpg', '6-8-4R-hh.jpg', '10-14-80-A.jpg', '830-6-4.jpg', 'PER001757-52732.jpg', 'Hai001468-69110.jpg', 'large_26-27-19-8R.jpg', 'EuroBeauty-14-900x900.jpg', 'EuroBeauty-H16-613-900x900.jpg', 'sahara-beige.jpg', 'darkchocolate-mix.jpg', 'sandyblonde-rooted.jpg', 'salt-pepper-mix.jpg', 'ELL000421-17677.jpg', 'dop002161-65009.jpg'] as $file) {
        expect(PerukaPhotoOrder::isColourSample(WIG_MEDIA.$file))->toBeTrue($file);
    }

    foreach (['Pudding-01.jpeg', 'JELLY-8-14-6R-front-900x900.jpg', 'Hair-Up-Calata-15-23-6R-900x900.jpg', 'turn-mono-part-hotmocca-rooted-bs.jpg', 'baza-tresy.JPG', '-dlugosci.webp', 'cayenne-bernstein-mix-02.jpg', 'cayenne-bernstein-mix-cap.jpeg', '68e3ae384482b-cayenne-bernstein-mix-01.jpg'] as $file) {
        expect(PerukaPhotoOrder::isColourSample(WIG_MEDIA.$file))->toBeFalse($file);
    }

    expect(PerukaPhotoOrder::isChart(WIG_MEDIA.'baza-tresy-przedzialek-linia.JPG'))->toBeTrue()
        ->and(PerukaPhotoOrder::isChart(WIG_MEDIA.'-dlugosci.webp'))->toBeTrue()
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'PER001442-37205.jpg', WIG_MEDIA.'baza-tresy.JPG', WIG_MEDIA.'Eclair-01.jpg', WIG_MEDIA.'Eclair-02.jpeg']))->toBe([2, 0, 1, 3])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'Eclair-01.jpg', WIG_MEDIA.'PER001442-37205.jpg']))->toBe([0, 1])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'PER001442-37205.jpg', WIG_MEDIA.'-dlugosci.webp']))->toBe([0, 1])
        // Party wig MODEL 8133 14: the EuroBeauty sample, the cap chart, the model, then the other colours.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['EuroBeauty-14-900x900.jpg', 'baza-tresy.JPG', '001723-19958.jpeg', 'EuroBeauty-12TT26-900x900.jpg'])))->toBe([2, 0, 1, 3])
        // MODEL 2423V: the wig on a mannequin head is numbered like a colour code.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['EuroBeauty-14-900x900.jpg', '1.jpg', '3.jpg', 'baza-tresy.JPG'])))->toBe([1, 0, 2, 3])
        // Hair clips: Polish colour names, then the clip itself.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['zimny-bez.jpg', 'srL-bez-z-900x900-1.JPG', 'czarny.jpg', 'jasny-braz.jpg'])))->toBe([1, 0, 2, 3])
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['srebrny.jpg', 'medium-silver-K-900x900-1.JPG', 'czarny.jpg'])))->toBe([1, 0, 2])
        // LIA MONO PART II: Ellen Wille stock numbers throughout; the main one is the sample.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['ELL000733-68960.jpg', 'ELL000733-68956.jpg', 'baza-ew-przedzialek-linia-1.jpg'])))->toBe([1, 0, 2])
        // HUGO: a "dop" stock number in front of photos named after the model.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['dop002161-65009.jpg', 'hugo-nougat-mix-02.jpg']), 'hugo-ginger-blonde-dopinka'))->toBe([1, 0])
        // RISK SENSITIVE: the sample and its beauty shot share a name.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['risk-sensitive-sandyblonde-rooted.jpg', 'risk-sensitive-sandyblonde-rooted-bs.jpg', 'ELL003649-54430.jpg'])))->toBe([1, 0, 2])
        ->and(PerukaPhotoOrder::startsWithSample([WIG_MEDIA.'ginger-mono-pearl-mix.jpg', WIG_MEDIA.'ginger-mono-pearl-mix-bs.jpg']))->toBeTrue()
        ->and(PerukaPhotoOrder::startsWithSample([WIG_MEDIA.'ginger-mono-pearl-mix-bs.jpg', WIG_MEDIA.'ginger-mono-pearl-mix.jpg']))->toBeFalse()
        // BEAM: the misspelt beauty shot in front stays there, on every run.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['bem-metallic-purple-rooted.jpg', 'bem-metallic-purple-rooted-bs.jpg', 'beam-3.jpg']), 'beam-metallic-purple-rooted'))->toBe([1, 0, 2])
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['bem-metallic-purple-rooted-bs.jpg', 'bem-metallic-purple-rooted.jpg', 'beam-3.jpg']), 'beam-metallic-purple-rooted'))->toBe([0, 1, 2])
        ->and(PerukaPhotoOrder::startsWithSample(array_map(fn (string $file): string => WIG_MEDIA.$file, ['bem-metallic-purple-rooted-bs.jpg', 'bem-metallic-purple-rooted.jpg', 'beam-3.jpg']), 'beam-metallic-purple-rooted'))->toBeFalse()
        // A sample with a beauty shot is never picked as the model photo.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['zitrone.jpg', 'stevia-mix.jpg', 'stevia-mix-bs.jpg']), 'stevia-mix'))->toBe([2, 0, 1])
        // Ellen Wille STEVIA: a German colour name, and the model's name only on the wig photos.
        ->and(PerukaPhotoOrder::isColourSample(WIG_MEDIA.'lightchampagner.jpg'))->toBeTrue()
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['zitrone.jpg', 'stevia-sahara-beige-mix-01.jpg', 'stevia-sahara-beige-mix-cap.jpg']), 'stevia-champagne-mix'))->toBe([1, 0, 2])
        ->and(PerukaPhotoOrder::startsWithSample([WIG_MEDIA.'zitrone.jpg', WIG_MEDIA.'stevia-sahara-beige-mix-01.jpg'], 'stevia-champagne-mix'))->toBeTrue()
        // Not without the slug, not once the model photo is first, and not when no photo carries the model's name.
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'zitrone.jpg', WIG_MEDIA.'stevia-sahara-beige-mix-01.jpg']))->toBe([0, 1])
        ->and(PerukaPhotoOrder::startsWithSample([WIG_MEDIA.'stevia-sahara-beige-mix-01.jpg', WIG_MEDIA.'zitrone.jpg'], 'stevia-champagne-mix'))->toBeFalse()
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'zestaw-hit-sq.jpg', WIG_MEDIA.'Pudding-01.jpeg'], 'pudding-61'))->toBe([1, 0])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'zestaw-hit-sq.jpg', WIG_MEDIA.'baza-tresy.JPG'], 'pudding-61'))->toBe([0, 1])
        // Ellen Wille CAYENNE sahara beige/mix: the colour name, then photos named after the model.
        ->and(PerukaPhotoOrder::order(array_map(fn (string $file): string => WIG_MEDIA.$file, ['sahara-beige.jpg', 'cayenne-bernstein-mix-02.jpg', 'cayenne-bernstein-mix-03.jpg'])))->toBe([1, 0, 2]);
});

it('treats gallery photos with stock numbers as wig photos', function (): void {
    // Bachata 23/66/8R on peruka.pl: the main photo is the colour sample, the gallery shows the wig.
    expect(PerukaPhotoOrder::order([WIG_MEDIA.'Hai001421-68529.jpg', WIG_MEDIA.'Hai001421-68241.jpg', WIG_MEDIA.'Hai001421-68242.jpg']))->toBe([1, 0, 2])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'14-16.jpg', WIG_MEDIA.'Hai001358-68796.jpg']))->toBe([1, 0])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'PER001819-52674.jpg', WIG_MEDIA.'26-27-19-8R.jpg', WIG_MEDIA.'baza-tresy.JPG', WIG_MEDIA.'PER001819-52009.jpg']))->toBe([3, 0, 1, 2])
        // Diana, Identica and Nr 377: stock numbers without a prefix.
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'002095-17622.jpg', WIG_MEDIA.'baza-tresy.JPG', WIG_MEDIA.'002095-17621.jpeg']))->toBe([2, 0, 1])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'002300-38054.jpg', WIG_MEDIA.'002300-38026.jpg']))->toBe([1, 0])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'0277-17386.jpg', WIG_MEDIA.'0277-17385.jpeg']))->toBe([1, 0])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'1.jpg', WIG_MEDIA.'baza-tresy.JPG', WIG_MEDIA.'000935-4092.jpeg']))->toBe([2, 0, 1])
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'830-131-14.jpg'))->toBeTrue()
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'133-130.jpg'))->toBeTrue()
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'000124-835.jpeg'))->toBeFalse()
        // Steven (Ellen Wille men's wigs): the main photo is the colour "M14S", the gallery shows the head.
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'large_M14S.jpg'))->toBeTrue()
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'M3S.jpg'))->toBeTrue()
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'Steven-1.jpg'))->toBeFalse()
        ->and(PerukaPhotoOrder::isColourCode(WIG_MEDIA.'Miami-2.jpg'))->toBeFalse()
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'M14S.jpg', WIG_MEDIA.'steven-3.jpg', WIG_MEDIA.'steven-1.jpg', WIG_MEDIA.'baza-ew-tiul-mono-linia.jpg']))->toBe([1, 0, 2, 3])
        ->and(PerukaPhotoOrder::order([WIG_MEDIA.'M3S.jpg', WIG_MEDIA.'baza-ew-mono-linia-1.jpg', WIG_MEDIA.'Steven-2.jpg']))->toBe([2, 0, 1])
        // Bachata after the reorder: the wig photo in front has a stock number too; the sample is second.
        ->and(PerukaPhotoOrder::colourSampleIndex([WIG_MEDIA.'Hai001421-68241.jpg', WIG_MEDIA.'Hai001421-68529.jpg']))->toBe(1)
        // Delmar hair piece: only a sample and the base photo, not reordered.
        ->and(PerukaPhotoOrder::colourSampleIndex([WIG_MEDIA.'6-8-30.jpg', WIG_MEDIA.'delmar-baza-23-32.jpeg']))->toBe(0)
        ->and(PerukaPhotoOrder::colourSampleIndex([WIG_MEDIA.'Eclair-01.jpg', WIG_MEDIA.'PER001442-37205.jpg']))->toBe(1)
        ->and(PerukaPhotoOrder::colourSampleIndex([WIG_MEDIA.'Eclair-01.jpg', WIG_MEDIA.'Eclair-02.jpg', WIG_MEDIA.'2.jpg']))->toBeNull();
});

it('puts the model photo before the colour sample when importing a wig', function (): void {
    $remote = Mockery::mock(RemoteImageImporter::class);
    $remote->shouldReceive('import')->andReturnUsing(static fn (string $url, string $directory): array => [
        'disk' => 'public',
        'path' => $directory.'/'.basename($url),
        'source_url' => $url,
        'mime_type' => 'image/jpeg',
        'file_size' => 128,
        'sha256' => hash('sha256', $url),
    ]);
    app()->instance(RemoteImageImporter::class, $remote);

    $product = app(PerukaProductImporter::class)->import([
        'external_product_id' => '15545',
        'slug' => 'eclair-10-14-80-a-peruka-syntetyczna',
        'name' => 'Peruka z włosów syntetycznych wielotonowy blond ECLAIR 10/14/80-A',
        'price_gross_amount' => 1034.0,
        'images' => [
            ['url' => WIG_MEDIA.'PER001442-37205.jpg', 'alt' => null],
            ['url' => WIG_MEDIA.'Eclair-01.jpg', 'alt' => null],
            ['url' => WIG_MEDIA.'baza-tresy-przedzialek-linia.JPG', 'alt' => null],
        ],
    ], ProductStatus::ACTIVE)['product'];

    $images = $product->images()->orderBy('sort_order')->get();

    expect($images->pluck('path')->map(fn (string $path): string => basename($path))->all())
        ->toBe(['Eclair-01.jpg', 'PER001442-37205.jpg', 'baza-tresy-przedzialek-linia.JPG'])
        ->and($images->where('is_main', true)->pluck('path')->map(fn (string $path): string => basename($path))->all())
        ->toBe(['Eclair-01.jpg']);
});

it('previews, writes and rolls back putting the wig model photo first', function (): void {
    Storage::fake('local');
    $this->travelTo('2026-11-20 12:00:00');

    $eclair = wigWithPhotos('eclair-10-14-80-a-peruka-syntetyczna', ['PER001442-37205.jpg', 'Eclair-01.jpg', 'baza-tresy.JPG']);
    $sample = $eclair->images()->where('is_main', true)->firstOrFail();
    $eclair->update(['default_image_type' => Product::DEFAULT_IMAGE_TYPE_PRODUCT_IMAGE, 'default_image_id' => $sample->id]);
    $calata = wigWithPhotos('calata-15-23-6r-peruka-syntetyczna', ['Hair-Up-Calata-15-23-6R-900x900.jpg', '15-23-6R.jpg']);
    wigWithPhotos('flatwhite-small-61', ['61.jpg', '-dlugosci.webp']);
    $bachata = wigWithPhotos('bachata-23-66-8r-peruka-syntetyczna', ['Hai001421-68529.jpg', 'Hai001421-68241.jpg', 'Hai001421-68242.jpg']);

    $this->artisan('peruka:model-photo-first')
        ->expectsOutputToContain('PRODUCTS=4 ALREADY_DONE=0 CHANGES=2 NO_MODEL_PHOTO=1')
        ->expectsOutputToContain('MOVE product='.$eclair->id.' eclair-10-14-80-a-peruka-syntetyczna: PER001442-37205.jpg -> Eclair-01.jpg')
        ->expectsOutputToContain('NO_MODEL_PHOTO product=')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($eclair->fresh()->main_image_url)->toEndWith('PER001442-37205.jpg');

    $this->artisan('peruka:model-photo-first', ['--write' => true])
        ->expectsOutputToContain('REORDERED=2')
        ->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();

    expect($bachata->fresh()->main_image_url)->toEndWith('Hai001421-68241.jpg');

    // A second run would read the stock-number wig photo now in front as a colour sample.
    $this->artisan('peruka:model-photo-first', ['--write' => true])
        ->expectsOutputToContain('PRODUCTS=4 ALREADY_DONE=2 CHANGES=0 NO_MODEL_PHOTO=1')
        ->assertSuccessful();

    expect($bachata->fresh()->main_image_url)->toEndWith('Hai001421-68241.jpg');

    $this->travelTo('2026-11-24 12:00:00');
    $imported = wigWithPhotos('samba-830-131-14-peruka-syntetyczna', ['Hai001489-68485.jpg', 'Hai001489-68583.jpg']);

    $this->artisan('peruka:model-photo-first')
        ->expectsOutputToContain('PRODUCTS=5 ALREADY_DONE=3 CHANGES=0')
        ->assertSuccessful();

    expect($imported->fresh()->main_image_url)->toEndWith('Hai001489-68485.jpg');

    // Steven: imported after the importer fix, but its "M14S" sample was not recognised then.
    $steven = wigWithPhotos('steven-m14s-peruka-syntetyczna', ['M14S.jpg', 'steven-3.jpg', 'baza-ew-tiul-mono-linia.jpg']);

    $this->artisan('peruka:model-photo-first', ['--write' => true])
        ->expectsOutputToContain('PRODUCTS=6 ALREADY_DONE=3 CHANGES=1')
        ->expectsOutputToContain('REORDERED=1')
        ->assertSuccessful();

    expect($steven->fresh()->main_image_url)->toEndWith('steven-3.jpg');

    // Stevia: its sample is named after a colour no list knows, but the model's name is missing from it.
    $stevia = wigWithPhotos('stevia-champagne-mix', ['zitrone.jpg', 'stevia-sahara-beige-mix-01.jpg', 'stevia-sahara-beige-mix-cap.jpg']);

    $this->artisan('peruka:model-photo-first', ['--write' => true])
        ->expectsOutputToContain('PRODUCTS=7 ALREADY_DONE=4 CHANGES=1')
        ->assertSuccessful();

    expect($stevia->fresh()->main_image_url)->toEndWith('stevia-sahara-beige-mix-01.jpg');

    // Once the model photo is first, a further run leaves it (and Steven).
    $this->artisan('peruka:model-photo-first')
        ->expectsOutputToContain('PRODUCTS=7 ALREADY_DONE=5 CHANGES=0')
        ->assertSuccessful();

    $eclair->refresh()->load('images');

    expect($eclair->main_image_url)->toEndWith('Eclair-01.jpg')
        ->and($eclair->default_image_id)->toBeNull()
        ->and($eclair->images->sortBy('sort_order')->pluck('path')->map(fn (string $path): string => basename($path))->values()->all())
        ->toBe(['Eclair-01.jpg', 'PER001442-37205.jpg', 'baza-tresy.JPG'])
        ->and($calata->fresh()->main_image_url)->toEndWith('Hair-Up-Calata-15-23-6R-900x900.jpg');

    $this->artisan('peruka:model-photo-first', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=2 OF 2')
        ->assertSuccessful();

    $eclair->refresh();

    expect($eclair->main_image_url)->toEndWith('PER001442-37205.jpg')
        ->and($eclair->default_image_id)->toBe($sample->id)
        ->and(Storage::disk('local')->exists($backup.'.rolled-back'))->toBeTrue();

    $this->artisan('peruka:model-photo-first')
        ->expectsOutputToContain('ALREADY_DONE=3 CHANGES=2')
        ->assertSuccessful();
});

/** @param  list<string>  $files */
function wigWithPhotos(string $slug, array $files): Product
{
    $product = Product::query()->create([
        'name' => $slug,
        'slug' => $slug,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'peruka',
        'external_id' => $slug,
    ]);

    foreach ($files as $position => $file) {
        ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => 'public',
            'path' => 'products/peruka/'.$slug.'/gallery/'.$file,
            'source_url' => WIG_MEDIA.$file,
            'sort_order' => $position,
            'is_main' => $position === 0,
        ]);
    }

    return $product;
}
