<?php

use App\Enums\CategoryStatus;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

it('renders homepage SEO metadata, structured data and category links', function (): void {
    Config::set('app.name', 'Konji Shop');
    Config::set('app.url', 'https://konji-shop.example.test');
    Config::set('legal.seller.shop_name', 'Konji Shop');
    Config::set('legal.seller.company_name', 'Konji Shop Sp. z o.o.');

    $category = Category::query()->create([
        'name' => 'Knee supports',
        'slug' => 'knee-supports',
        'description' => 'Support products for knees.',
        'status' => CategoryStatus::ACTIVE,
    ]);

    Category::query()->create([
        'name' => 'Archived supports',
        'slug' => 'archived-supports',
        'description' => 'Archived category.',
        'status' => CategoryStatus::ARCHIVED,
    ]);

    $homeUrl = route('home');

    $this
        ->get($homeUrl)
        ->assertOk()
        ->assertSee('<title>Sklep medyczny Poznań – sprzęt rehabilitacyjny, ortezy, wypożyczalnia - Konji Shop</title>', false)
        ->assertSee('<meta property="og:image" content="'.asset('images/ortezka-logo-v4.png').'">', false)
        ->assertSee('<meta name="description" content="Sklep medyczny w Poznaniu i online: sprzęt rehabilitacyjny, ortezy, stabilizatory i pieluchomajtki. Wypożyczalnia sprzętu medycznego i refundacja NFZ.">', false)
        ->assertSee('<link rel="canonical" href="'.$homeUrl.'">', false)
        ->assertSee('"@type": "WebSite"', false)
        ->assertSee('"@type": "Organization"', false)
        ->assertSee(route('categories.show', $category->slug), false)
        ->assertDontSee('Archived supports');
});

it('uses the visible storefront name rather than an old shop-setting name in website schema', function (): void {
    Config::set('app.name', 'Ortezka.pl');
    Config::set('legal.seller.shop_name', 'Konji Shop');
    $response = $this->get('https://ortezka.pl')->assertOk();

    expect($response->viewData('structuredData')[0]['name'])->toBe('Ortezka.pl');
});

it('links the legal company to the storefront brand and logo in organization schema', function (): void {
    Config::set('app.name', 'Ortezka.pl');
    $organization = $this->get('https://ortezka.pl')->assertOk()->viewData('structuredData')[1];

    expect($organization['@type'])->toBe('Organization')
        ->and($organization['alternateName'])->toBe('Ortezka.pl')
        ->and($organization['logo'])->toBe(asset('images/ortezka-logo-v4.png'));
});

it('keeps the local shop topics the old homepage ranked for', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Sklep medyczny w Poznaniu i online')
        ->assertSee('Sklep medyczny i ortopedyczny w Poznaniu</h2>', false)
        ->assertSee('internetowy sklep medyczny i ortopedyczny')
        ->assertSee('Stacjonarnie zapraszamy do naszego sklepu medycznego i ortopedycznego')
        ->assertSee('na poznańskich Jeżycach')
        ->assertSee(route('rental.index'), false)
        ->assertSee(route('legal.nfz'), false)
        ->assertSee(route('categories.show', 'higiena-i-nietrzymanie-moczu'), false)
        ->assertSee('pieluchomajtki')
        ->assertDontSee('Meta-Med');
});

it('keeps the local copy off search result pages', function (): void {
    $this->get(route('home', ['q' => 'orteza']))
        ->assertOk()
        ->assertDontSee('Stacjonarnie zapraszamy');
});
