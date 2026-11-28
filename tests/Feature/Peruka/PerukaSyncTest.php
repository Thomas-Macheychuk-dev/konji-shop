<?php

use App\Enums\Currency;
use App\Enums\ProductStatus;
use App\Enums\ProductVariantStatus;
use App\Enums\StockStatus;
use App\Enums\VatRate;
use App\Models\Product;
use App\Services\Peruka\PerukaProductScraper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const SYNC_DATA = 'scrapers/peruka/test-sync.json';

it('reads the colours of the model from a product page', function (): void {
    $html = '<html><head><title>Peruka CALATA # 15/23/6R | Peruka.pl</title></head><body>
        <div id="product-colors">
            <a href="/calata-15-23-6r-peruka-syntetyczna.html">15/23/6R</a>
            <a href="/calata-8-14-6r-peruka-syntetyczna.html"> 8/14/6R </a>
        </div></body></html>';

    $data = app(PerukaProductScraper::class)->extract($html, 'https://www.peruka.pl/calata-15-23-6r-peruka-syntetyczna.html');

    expect($data['colour_label'])->toBe('15/23/6R')
        ->and($data['colour_siblings'])->toBe(['https://www.peruka.pl/calata-8-14-6r-peruka-syntetyczna.html' => '8/14/6R']);
});

it('links the colours of a model from a product-data crawl without fetching pages', function (): void {
    Storage::fake('local');
    Http::preventStrayRequests();

    $a = syncWig('calata-15-23-6r');
    $b = syncWig('calata-8-14-6r');
    syncWig('cherry-14');

    syncData([
        syncPage('calata-15-23-6r', '15/23/6R', ['calata-8-14-6r' => '8/14/6R']),
        syncPage('calata-8-14-6r', '8/14/6R', ['calata-15-23-6r' => '15/23/6R']),
        syncPage('cherry-14', '14', []),
    ]);

    $this->artisan('peruka:link-colours', ['--product-data' => SYNC_DATA, '--write' => true])
        ->expectsOutputToContain('PAGES=3 FAILED=0 GROUPS=1 LINKED=2')
        ->assertSuccessful();

    expect($a->fresh()->colour_group)->not->toBeNull()
        ->and($a->fresh()->colour_group)->toBe($b->fresh()->colour_group)
        ->and($a->fresh()->colour_label)->toBe('15/23/6R');
});

it('marks products peruka.pl no longer sells after confirming their pages', function (): void {
    Storage::fake('local');

    $kept = syncWig('cherry-14');
    $gone = syncWig('pilea-10');
    $moved = syncWig('sorrel-8');
    $hidden = syncWig('pansy-6');
    $renamed = syncWig('layla-305k');
    $failed = syncWig('tulsi-3');

    syncData([syncPage('cherry-14', '14', [])], failed: ['https://www.peruka.pl/tulsi-3-peruka-syntetyczna.html']);

    Http::fake([
        'www.peruka.pl/pilea-10-*' => Http::response('', 404),
        'www.peruka.pl/sorrel-8-*' => Http::response('', 301, ['Location' => 'https://www.peruka.pl/category/peruki']),
        'www.peruka.pl/pansy-6-*' => Http::response('<html></html>', 200),
        'www.peruka.pl/layla-305k-*' => Http::response('', 301, ['Location' => 'http://peruka.pl/layla-305k-peruka-syntetyczna.html']),
    ]);

    // The crawl reached one page of six: too little to tell what is gone.
    $this->artisan('peruka:discontinued', ['--data' => SYNC_DATA, '--delay-ms' => 0])
        ->expectsOutputToContain('CRAWL_INCOMPLETE')
        ->assertFailed();

    syncData([
        syncPage('cherry-14', '14', []),
        ...array_map(fn (int $n): array => syncPage('other-'.$n, null, []), range(1, 20)),
    ], failed: ['https://www.peruka.pl/tulsi-3-peruka-syntetyczna.html']);
    array_map(fn (int $n) => syncWig('other-'.$n), range(1, 20));

    $this->artisan('peruka:discontinued', ['--data' => SYNC_DATA, '--delay-ms' => 0, '--write' => true])
        ->expectsOutputToContain('SHOP=26 REACHED=21 CANDIDATES=4 ALREADY_MARKED=0 GONE=2 STILL_ON_PERUKA=2 UNCONFIRMED=0 AS=out-of-stock')
        ->expectsOutputToContain('GONE product='.$gone->id.' pilea-10 (HTTP 404)')
        ->expectsOutputToContain('STILL_ON_PERUKA pansy-6')
        ->expectsOutputToContain('MARKED=2')
        ->assertSuccessful();

    $stock = fn (Product $product): StockStatus => $product->variants()->first()->stock_status;

    expect($stock($gone))->toBe(StockStatus::OUT_OF_STOCK)
        ->and($stock($moved))->toBe(StockStatus::OUT_OF_STOCK)
        ->and($moved->fresh()->status)->toBe(ProductStatus::ACTIVE)
        ->and($stock($kept))->toBe(StockStatus::IN_STOCK)
        ->and($stock($hidden))->toBe(StockStatus::IN_STOCK)
        ->and($stock($renamed))->toBe(StockStatus::IN_STOCK)
        // A page the crawl failed to fetch says nothing; it is not even checked.
        ->and($stock($failed))->toBe(StockStatus::IN_STOCK);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'tulsi-3'));

    $this->artisan('peruka:discontinued', ['--data' => SYNC_DATA, '--delay-ms' => 0])
        ->expectsOutputToContain('ALREADY_MARKED=2 GONE=0')
        ->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();

    $this->artisan('peruka:discontinued', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=2 OF 2')
        ->assertSuccessful();

    expect($stock($gone))->toBe(StockStatus::IN_STOCK);

    // As drafts instead.
    $this->artisan('peruka:discontinued', ['--data' => SYNC_DATA, '--delay-ms' => 0, '--as' => 'draft', '--write' => true])
        ->expectsOutputToContain('GONE=2')
        ->assertSuccessful();

    expect($gone->fresh()->status)->toBe(ProductStatus::DRAFT)
        ->and($stock($gone))->toBe(StockStatus::IN_STOCK);
});

it('previews a sync without writing and applies it only from a previewed crawl', function (): void {
    Storage::fake('local');
    Http::preventStrayRequests();

    $wig = syncWig('calata-15-23-6r');
    syncWig('calata-8-14-6r');

    syncData([
        syncPage('calata-15-23-6r', '15/23/6R', ['calata-8-14-6r' => '8/14/6R'], ['price_gross_amount' => 200.0]),
        syncPage('calata-8-14-6r', '8/14/6R', ['calata-15-23-6r' => '15/23/6R']),
    ]);

    $this->artisan('peruka:sync', ['--write' => true])
        ->expectsOutputToContain('--write needs --data')
        ->assertFailed();

    $this->artisan('peruka:sync', ['--data' => SYNC_DATA, '--skip-filters' => true])
        ->expectsOutputToContain('Dry-run summary')
        ->expectsOutputToContain('GROUPS=1')
        ->expectsOutputToContain('GONE=0')
        ->expectsOutputToContain('MODE=READ_ONLY — apply with: php artisan peruka:sync --data='.SYNC_DATA.' --write')
        ->assertSuccessful();

    expect($wig->fresh()->colour_group)->toBeNull();

    $this->artisan('peruka:sync', ['--data' => SYNC_DATA, '--skip-filters' => true, '--write' => true])
        ->expectsOutputToContain('MODE=WRITE')
        ->assertSuccessful();

    expect($wig->fresh()->colour_group)->not->toBeNull()
        ->and($wig->variants()->first()->price_gross_amount)->toBe(18800)
        // The shop's status and name stay.
        ->and($wig->fresh()->status)->toBe(ProductStatus::ACTIVE)
        ->and($wig->fresh()->name)->toBe('Peruka calata-15-23-6r');
});

function syncWig(string $model): Product
{
    $product = Product::query()->create([
        'name' => 'Peruka '.$model,
        'slug' => $model,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'peruka',
        'external_id' => 'ext-'.$model,
        'external_parent_sku' => 'https://www.peruka.pl/'.$model.'-peruka-syntetyczna.html',
    ]);

    $product->variants()->create([
        'sku' => 'SKU-'.$model,
        'external_variant_id' => 'peruka-ext-'.$model.'-default',
        'status' => ProductVariantStatus::ACTIVE,
        'price_gross_amount' => 10000,
        'price_net_amount' => 9259,
        'currency' => Currency::PLN,
        'vat_rate' => VatRate::VAT_8,
        'stock_status' => StockStatus::IN_STOCK,
        'is_default' => true,
    ]);

    return $product;
}

/**
 * @param  array<string, string|null>  $siblings  model => colour label
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function syncPage(string $model, ?string $label, array $siblings, array $overrides = []): array
{
    $url = 'https://www.peruka.pl/'.$model.'-peruka-syntetyczna.html';

    return $overrides + [
        'source' => 'peruka',
        'external_product_id' => 'ext-'.$model,
        'source_url' => $url,
        'canonical_url' => $url,
        'slug' => $model,
        'name' => 'Peruka '.$model.' z peruka.pl',
        'price_gross_amount' => 100.0,
        'availability' => 'in_stock',
        'images' => [],
        'colour_label' => $label,
        'colour_siblings' => collect($siblings)->mapWithKeys(fn (?string $siblingLabel, string $sibling): array => ['https://www.peruka.pl/'.$sibling.'-peruka-syntetyczna.html' => $siblingLabel])->all(),
    ];
}

/**
 * @param  list<array<string, mixed>>  $products
 * @param  list<string>  $failed
 */
function syncData(array $products, array $failed = []): void
{
    $path = storage_path('app/'.SYNC_DATA);

    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, true);
    }

    file_put_contents($path, json_encode([
        'products' => $products,
        'scraped_product_urls' => array_column($products, 'source_url'),
        'failed_urls' => array_fill_keys($failed, 'HTTP 500'),
    ], JSON_THROW_ON_ERROR));
}
