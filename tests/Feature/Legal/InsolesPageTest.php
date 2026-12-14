<?php

use App\Enums\EditablePage;
use App\Support\Pages\PageContent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('describes the made-to-measure insoles service with price and booking', function (): void {
    $response = $this->get('/wkladki-ortopedyczne-na-wymiar')->assertOk();

    $response
        ->assertSee('<title>Wkładki ortopedyczne na wymiar Poznań – SIDAS', false)
        ->assertSee('badanie stóp, wkładki SIDAS formowane na gorąco i konsultacja fizjoterapeutyczna w cenie. 400 zł za parę.', false)
        ->assertSee('<h1 class="mt-2 text-3xl font-bold tracking-tight text-zinc-900">Wkładki ortopedyczne na wymiar</h1>', false)
        ->assertSee('400 zł')
        ->assertSee('podoskopie')
        ->assertSee('+48 697 595 045')
        ->assertSee(route('legal.contact'), false)
        ->assertSee(route('categories.show', 'wkladki-ortopedyczne'), false);
});

it('shows the texts an admin saved for the insoles page', function (): void {
    PageContent::save(EditablePage::INSOLES, [
        'title' => 'Wkładki ortopedyczne na wymiar',
        'intro' => 'Nowy wstęp o wkładkach.',
        'content' => '<p>Cena: 450 zł.</p>',
    ]);

    $this->get(route('services.insoles'))
        ->assertOk()
        ->assertSee('Nowy wstęp o wkładkach.')
        ->assertSee('Cena: 450 zł.')
        ->assertDontSee('400 zł za parę</strong>', false);
});

it('links the insoles page from the footer', function (): void {
    $this->get(route('home'))->assertOk()->assertSee(route('services.insoles'), false);
});
