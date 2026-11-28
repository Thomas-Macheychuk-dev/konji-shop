<?php

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('dry-runs cleaning anchor tags from imported Peruka product descriptions without writing changes', function (): void {
    $product = Product::query()->create([
        'name' => 'Peruka linked description product',
        'slug' => 'peruka-linked-description-product',
        'short_description' => '<p>Short <a href="https://www.peruka.pl/example.html">link text</a>.</p>',
        'description' => '<p>Read <a href="https://www.peruka.pl/example.html">product guide</a>.</p>',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'peruka',
        'external_id' => 'clean-001',
    ]);

    $this->artisan('peruka:clean-descriptions', [
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Mode: dry-run')
        ->expectsOutputToContain('Products that would be updated: 1')
        ->assertSuccessful();

    $product->refresh();

    expect($product->description)->toContain('<a href=')
        ->and($product->short_description)->toContain('<a href=');
});

it('removes anchor tags from already imported Peruka product descriptions while keeping link text', function (): void {
    $product = Product::query()->create([
        'name' => 'Peruka linked description product',
        'slug' => 'peruka-linked-description-product',
        'short_description' => '<p>Short <a href="https://www.peruka.pl/example.html">link text</a>.</p>',
        'description' => '<p>Read <a href="https://www.peruka.pl/example.html">product guide</a> and <a href="/more"><strong>details</strong></a>.</p>',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'peruka',
        'external_id' => 'clean-001',
    ]);

    $otherProduct = Product::query()->create([
        'name' => 'Other linked description product',
        'slug' => 'other-linked-description-product',
        'short_description' => null,
        'description' => '<p>Keep <a href="https://example.com">external link</a>.</p>',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'mobilex',
        'external_id' => 'other-001',
    ]);

    $this->artisan('peruka:clean-descriptions')
        ->expectsOutputToContain('Updated Peruka product descriptions: 1')
        ->assertSuccessful();

    $product->refresh();
    $otherProduct->refresh();

    expect($product->description)->toBe('<p>Read product guide and <strong>details</strong>.</p>')
        ->and($product->short_description)->toBe('<p>Short link text.</p>')
        ->and($product->description)->not->toContain('<a ')
        ->and($product->description)->not->toContain('</a>')
        ->and($otherProduct->description)->toContain('<a href=');
});

it('removes stylesheets and scripts from imported Peruka product descriptions', function (): void {
    $product = Product::query()->create([
        'name' => 'Turban z jedwabiem LENA SS02',
        'slug' => 'turban-z-jedwabiem-lena-ss02',
        'short_description' => '<style>.produkty { font-family: system-ui, -apple-system, Arial, sans-serif; color: #333333; }</style><div class="produkty"><p>Turban do spania.</p></div>',
        'description' => '<p>Jedwab.</p><script>console.log(1)</script>',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'peruka',
        'external_id' => 'clean-style-001',
    ]);

    $this->artisan('peruka:clean-descriptions')
        ->expectsOutputToContain('Updated Peruka product descriptions: 1')
        ->assertSuccessful();

    $product->refresh();

    expect($product->short_description)->toBe('<div class="produkty"><p>Turban do spania.</p></div>')
        ->and($product->description)->toBe('<p>Jedwab.</p>');
});

it('clears a short description that is only stylesheet text from peruka.pl meta description', function (): void {
    $product = Product::query()->create([
        'name' => 'Turban z jedwabiem do spania granatowy LENA SS02',
        'slug' => 'turban-lena-ss02',
        'short_description' => '.produkty { font-family: system-ui, -apple-system, Arial, sans-serif; color: #333333; max-width: 1150px; margin: 0 auto; line-height: 1.6; background-color: #fcfcfc; } .',
        'description' => '<p>Turban kolor ofer .produkty p { margin: 0 } granatowy.</p>',
        'status' => ProductStatus::DRAFT,
        'external_source' => 'peruka',
        'external_id' => 'clean-style-002',
    ]);

    $this->artisan('peruka:clean-descriptions')
        ->expectsOutputToContain('Changed fields: 2')
        ->assertSuccessful();

    $product->refresh();

    expect($product->short_description)->toBeNull()
        // The words before a rule stay.
        ->and($product->description)->toBe('<p>Turban kolor ofer granatowy.</p>');
});
