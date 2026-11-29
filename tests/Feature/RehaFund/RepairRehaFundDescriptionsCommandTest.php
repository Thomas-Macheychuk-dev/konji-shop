<?php

declare(strict_types=1);

use App\Console\Commands\RepairRehaFundDescriptionsCommand;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

// Shape the importer stored for the CZZ spare part "Koło tylne lane do wózka
// inwalidzkiego" (sklep.rehafund.pl/…/3-299-2260) before PR #296.
const REHAFUND_CZZ_DESCRIPTION = '<h2>Opis towaru</h2> <p>Pasuje do: RF-6, RF-21</p><p><strong>Producent:</strong> Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa, www.rehafund.pl, e-mail: info@rehafund.pl</p><p><strong>Podmiot prowadzący reklamę:</strong> Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa, www.rehafund.pl, e-mail: info@rehafund.pl</p> <section class="rehafund-parameters"><h2>Parametry produktu</h2><table><tbody><tr><th>Symbol</th><td>CZZ/R/KT/01/PU</td></tr></tbody></table></section> <section class="rehafund-product-meta"><h2>Dane produktu</h2><table><tbody><tr><th>SKU</th><td>CZZ/R/KT/01/PU</td></tr></tbody></table></section>';

const REHAFUND_CZZ_SHORT = '<p>Pasuje do: RF-6, RF-21 Producent: Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa, www.rehafund.pl, e-mail: info@rehafund.pl Podmiot prowadzący reklamę: Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa</p>';

function rehaFundRepairProduct(array $attributes = []): Product
{
    static $n = 0;
    $n++;

    return Product::query()->create(array_merge([
        'name' => 'Koło tylne lane do wózka inwalidzkiego '.$n,
        'slug' => 'kolo-tylne-lane-'.$n,
        'status' => ProductStatus::ACTIVE,
        'external_source' => 'rehafund',
        'external_id' => '2260-'.$n,
        'description' => REHAFUND_CZZ_DESCRIPTION,
        'short_description' => REHAFUND_CZZ_SHORT,
        'seo_description' => 'Koło tylne lane do wózków RF-6 i RF-21.',
    ], $attributes));
}

it('removes the tab heading and the RehaFund address block and keeps the generated sections', function (): void {
    $repair = RepairRehaFundDescriptionsCommand::repairDescription(REHAFUND_CZZ_DESCRIPTION);

    expect($repair['description'])
        ->toStartWith('<p>Pasuje do: RF-6, RF-21</p>')
        ->not->toContain('Opis towaru')
        ->not->toContain('Staniewicka')
        ->not->toContain('Podmiot prowadzący reklamę')
        ->toContain('<section class="rehafund-parameters">')
        ->toContain('CZZ/R/KT/01/PU')
        ->and($repair['heading_removed'])->toBeTrue()
        ->and($repair['removed'])->toHaveCount(2)
        ->and(RepairRehaFundDescriptionsCommand::repairShortDescription(REHAFUND_CZZ_SHORT, $repair['description']))
        ->toBe('<p>Pasuje do: RF-6, RF-21</p>');
});

it('takes the short description from the description when the meta was only the shop name', function (): void {
    $description = '<h2>Opis towaru</h2> <p>Lekki wózek o aluminiowej ramie.</p><p><strong>Producent:</strong> Reha Fund sp. z o. o., ul. Staniewicka 14</p>';
    $repair = RepairRehaFundDescriptionsCommand::repairDescription($description);

    expect($repair['description'])->toBe('<p>Lekki wózek o aluminiowej ramie.</p>')
        ->and(RepairRehaFundDescriptionsCommand::repairShortDescription('<p>REHA FUND Sp. z o.o.</p>', $repair['description']))
        ->toBe('<p>Lekki wózek o aluminiowej ramie.</p>')
        ->and(RepairRehaFundDescriptionsCommand::repairShortDescription('<p>REHA FUND Sp. z o.o.</p>', null))->toBeNull();
});

it('leaves a product without the supplier block or heading alone, and keeps another manufacturer', function (): void {
    $clean = '<p>Materac zmiennociśnieniowy z pompą.</p><p><strong>Producent:</strong> Antar Sp. z o.o., Pruszków</p>';

    expect(RepairRehaFundDescriptionsCommand::repairDescription($clean)['description'])->toBe($clean)
        ->and(RepairRehaFundDescriptionsCommand::repairShortDescription('<p>Materac zmiennociśnieniowy z pompą.</p>', $clean))
        ->toBe('<p>Materac zmiennociśnieniowy z pompą.</p>');
});

it('keeps the real manufacturer when RehaFund is named later in the same paragraph', function (): void {
    // Shape of "Maska donosowa Yuwell YP-06" (sklep.rehafund.pl/…/3-279-2361, product 10494).
    $repair = RepairRehaFundDescriptionsCommand::repairDescription(
        '<h2>Opis towaru</h2> <p>YP-06 to lekka maska donosowa.</p><p><strong>Producent:</strong> Yuwell (Suzhou Yuyue Medical Technology Co. Ltd.), Suzhou Jiangsu, Peoples Republic of China, yuyue.com.cn<strong>Upoważniony przedstawiciel (EC REP:</strong> Metrax GmbH, Rottweil, Germany<strong>Importer: </strong>Reha Fund sp. z o. o., ul. Staniewicka 14, 03-310 Warszawa<strong>Podmiot prowadzący reklamę: </strong>Reha Fund sp. z o. o., ul. Staniewicka 14</p>'
    );

    expect($repair['description'])
        ->toBe('<p>YP-06 to lekka maska donosowa.</p><p><strong>Producent:</strong> Yuwell (Suzhou Yuyue Medical Technology Co. Ltd.), Suzhou Jiangsu, Peoples Republic of China, yuyue.com.cn<strong>Upoważniony przedstawiciel (EC REP:</strong> Metrax GmbH, Rottweil, Germany</p>')
        ->and($repair['removed'])->toHaveCount(1)
        ->and($repair['removed'][0])->toStartWith('Importer: Reha Fund');
});

it('keeps only the generated sections when the address block was the whole text', function (): void {
    $repair = RepairRehaFundDescriptionsCommand::repairDescription(
        '<h2>Opis towaru</h2> <p><strong>Producent:</strong> Reha Fund sp. z o. o., ul. Staniewicka 14</p> <section class="rehafund-parameters"><h2>Parametry produktu</h2><table><tbody><tr><th>Symbol</th><td>RF-200/2</td></tr></tbody></table></section>'
    );

    expect($repair['description'])->toStartWith('<section class="rehafund-parameters">')
        ->and($repair['main_emptied'])->toBeTrue();
});

it('previews without writing, then writes only RehaFund products and rolls back', function (): void {
    $product = rehaFundRepairProduct();
    $other = rehaFundRepairProduct(['external_source' => 'iconic']);

    $this->artisan('rehafund:repair-descriptions')
        ->expectsOutputToContain('CHANGES=1')
        ->expectsOutputToContain('SUPPLIER_BLOCKS_REMOVED=1')
        ->expectsOutputToContain('SHORT_DESCRIPTIONS_CLEANED=1')
        ->expectsOutputToContain('REMOVED: Producent: Reha Fund')
        ->expectsOutputToContain('MODE=READ_ONLY')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(REHAFUND_CZZ_DESCRIPTION);

    $this->artisan('rehafund:repair-descriptions', ['--write' => true])
        ->expectsOutputToContain('WRITTEN=1')
        ->assertSuccessful();

    $fresh = $product->fresh();
    expect($fresh->description)->not->toContain('Staniewicka')
        ->and($fresh->short_description)->toBe('<p>Pasuje do: RF-6, RF-21</p>')
        ->and($fresh->seo_description)->toBe('Koło tylne lane do wózków RF-6 i RF-21.')
        ->and($fresh->status)->toBe(ProductStatus::ACTIVE)
        ->and($other->fresh()->description)->toBe(REHAFUND_CZZ_DESCRIPTION);

    $this->artisan('rehafund:repair-descriptions')->expectsOutputToContain('CHANGES=0')->assertSuccessful();

    $backup = collect(Storage::disk('local')->files('catalogue-repairs'))->sole();
    $this->artisan('rehafund:repair-descriptions', ['--rollback' => $backup])
        ->expectsOutputToContain('RESTORED=1 OF 1')
        ->assertSuccessful();

    expect($product->fresh()->description)->toBe(REHAFUND_CZZ_DESCRIPTION)
        ->and($product->fresh()->short_description)->toBe(REHAFUND_CZZ_SHORT);
});
