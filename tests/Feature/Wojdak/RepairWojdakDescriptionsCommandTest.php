<?php

declare(strict_types=1);

use App\Console\Commands\RepairWojdakDescriptionsCommand;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

// Product 536 on production, 29 November 2026.
const WOJDAK_536_DESCRIPTION = '<h2>Opis</h2><h3>Tabela rozmiarów</h3><p><a href="https://sklep.wojdak.pl/wp-content/uploads/2023/12/Tabela-rozmiarow-odziez.pdf" target="_blank" rel="noopener">Zobacz tabelę rozmiarową Wojdak</a></p>';

function wojdakRepairProduct(array $attributes = []): Product
{
    static $n = 0;
    $n++;

    return Product::query()->create(array_merge([
        'name' => 'Wojdak T2048 Żakiet '.$n,
        'slug' => 'wojdak-t2048-zakiet-'.$n,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'wojdak',
        'external_id' => 'zakiet-t2048-'.$n,
        'description' => WOJDAK_536_DESCRIPTION,
        'short_description' => 'Opis',
        'seo_description' => 'Żakiet medyczny Wojdak T2048 w rozmiarach 34–60.',
    ], $attributes));
}

it('drops the Opis tab label and points the size table at wojdak.pl', function (): void {
    expect(RepairWojdakDescriptionsCommand::repairDescription(WOJDAK_536_DESCRIPTION))->toBe(
        '<h3>Tabela rozmiarów</h3><p><a href="'.RepairWojdakDescriptionsCommand::CLOTHING_SIZE_TABLE_URL.'" target="_blank" rel="noopener">Zobacz tabelę rozmiarową Wojdak</a></p>'
    )
        ->and(RepairWojdakDescriptionsCommand::repairShortDescription('Opis'))->toBeNull()
        ->and(RepairWojdakDescriptionsCommand::repairShortDescription('<p>Opis</p>'))->toBeNull();
});

it('keeps real text and maps footwear tables, and removes links it cannot map', function (): void {
    $withText = '<h2>Opis</h2><p>Bluza medyczna z dekoltem w szpic.</p>';
    $shoes = '<p>Obuwie medyczne.</p><h3>Tabela rozmiarów</h3><p><a href="https://sklep.wojdak.pl/wp-content/uploads/2023/12/Tabela-rozmiarow-obuwie.pdf" target="_blank" rel="noopener">Zobacz tabelę rozmiarową Wojdak</a></p>';
    $unknown = '<p>Spodnie.</p><h3>Tabela rozmiarów</h3><p><a href="https://sklep.wojdak.pl/wp-content/uploads/2023/12/inna.pdf" target="_blank" rel="noopener">Zobacz tabelę rozmiarową Wojdak</a></p>';

    expect(RepairWojdakDescriptionsCommand::repairDescription($withText))->toBe('<p>Bluza medyczna z dekoltem w szpic.</p>')
        ->and(RepairWojdakDescriptionsCommand::repairDescription($shoes))->toContain(RepairWojdakDescriptionsCommand::FOOTWEAR_SIZE_TABLE_URL)
        ->and(RepairWojdakDescriptionsCommand::repairDescription($unknown))->toBe('<p>Spodnie.</p>')
        ->and(RepairWojdakDescriptionsCommand::repairDescription('<p>Opis produktu jest tutaj.</p>'))->toBe('<p>Opis produktu jest tutaj.</p>')
        ->and(RepairWojdakDescriptionsCommand::repairShortDescription('Opis bluzy medycznej'))->toBe('Opis bluzy medycznej');
});

it('previews without writing', function (): void {
    $product = wojdakRepairProduct();

    $this->artisan('wojdak:repair-descriptions')
        ->expectsOutputToContain('CHANGES=1')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(WOJDAK_536_DESCRIPTION)
        ->and(Storage::disk('local')->files('catalogue-repairs'))->toBe([]);
});

it('writes only Wojdak descriptions, leaves seo_description and status, and rolls back', function (): void {
    $product = wojdakRepairProduct();
    $other = wojdakRepairProduct(['external_source' => 'rehafund']);

    $this->artisan('wojdak:repair-descriptions', ['--write' => true])
        ->expectsOutputToContain('CHANGES=1')
        ->expectsOutputToContain('WRITTEN=1')
        ->assertSuccessful();

    $fresh = $product->fresh();
    expect($fresh->description)->not->toContain('Opis</h2>')
        ->not->toContain('sklep.wojdak.pl')
        ->toContain(RepairWojdakDescriptionsCommand::CLOTHING_SIZE_TABLE_URL)
        ->and($fresh->short_description)->toBeNull()
        ->and($fresh->seo_description)->toBe('Żakiet medyczny Wojdak T2048 w rozmiarach 34–60.')
        ->and($fresh->status)->toBe(ProductStatus::ACTIVE)
        ->and($other->fresh()->description)->toBe(WOJDAK_536_DESCRIPTION);

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();
    $this->artisan('wojdak:repair-descriptions', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=1 OF 1')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(WOJDAK_536_DESCRIPTION)
        ->and($product->fresh()->short_description)->toBe('Opis');
});

it('limits the run to the given product IDs', function (): void {
    $target = wojdakRepairProduct();
    $untouched = wojdakRepairProduct();

    $this->artisan('wojdak:repair-descriptions', ['--id' => [$target->id], '--write' => true])
        ->expectsOutputToContain('SCANNED=1')
        ->assertSuccessful();

    expect($target->fresh()->short_description)->toBeNull()
        ->and($untouched->fresh()->short_description)->toBe('Opis');
});
