<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Storefront\Brands;
use App\Services\Storefront\ProductListing;
use App\Services\Storefront\StorefrontCache;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * One brand's products (/marki/{brand}), with the listing's sorting and filters. Old shop brand pages
 * (/brand/N-name) redirect here.
 */
final class BrandShowController extends Controller
{
    public function __construct(
        private readonly Brands $brands,
        private readonly StorefrontCache $cache,
        private readonly ProductListing $listing,
    ) {}

    public function __invoke(string $brand): View|RedirectResponse
    {
        $found = $this->brands->find($brand);
        abort_if($found === null, 404);

        // Another spelling of the brand ("tzmo-sa") has one page, under the brand's own slug.
        if ($found['slug'] !== $brand) {
            return redirect()->route('brands.show', $found['slug'], 301);
        }

        // "?page=abc" or "?page=0" is not a page of this listing.
        abort_if(request()->has('page') && preg_match('/^[1-9]\d{0,5}$/', (string) request()->query('page')) !== 1, 404);

        $page = max(1, request()->integer('page', 1));
        $filters = $this->listing->filtersFrom(request());
        // Every product here is the brand's, so a brand filter has nothing to choose.
        $filters['brands'] = [];
        $isFiltered = $this->listing->hasActiveFilters($filters) || $filters['sort'] !== array_key_first(ProductListing::SORTS);
        $ofBrand = fn (): Builder => $this->listing->query()->whereHas('attributeValues', function (Builder $values) use ($found): void {
            $values
                ->whereIn('attribute_values.slug', $found['slugs'])
                ->whereHas('attribute', fn (Builder $attribute) => $attribute->whereIn('slug', ProductListing::BRAND_ATTRIBUTE_SLUGS));
        });

        $products = $this->cache->rememberVersioned(
            StorefrontCache::NAMESPACE_CATALOGUE,
            sprintf('brand.v1.%s.%s.%s.page.%d', strtolower(request()->getSchemeAndHttpHost()), $brand, $this->listing->cacheKey($filters), $page),
            fn () => $this->listing->apply($ofBrand(), $filters)->paginate(ProductListing::PER_PAGE),
            $this->cache->categoryPageTtlSeconds(),
        );

        $attributeFilters = $this->cache->rememberVersioned(
            StorefrontCache::NAMESPACE_CATALOGUE,
            'brand.attribute-filters.v1.'.$brand,
            fn () => $this->listing->attributeOptions($ofBrand()),
            $this->cache->categoryPageTtlSeconds(),
        );

        abort_if($page > 1 && $products->isEmpty(), 404);

        $products = clone $products;
        $brandUrl = route('brands.show', $brand);
        $products->withPath($brandUrl)->appends($this->listing->queryParameters($filters, array_key_first(ProductListing::SORTS)));

        $categories = $this->brands->categories($found);
        $roots = array_values(array_unique(array_column($categories, 'root')));
        $name = $found['name'];
        $countText = $found['count'].' '.trans_choice('produkt|produkty|produktów', $found['count']);
        $topCategories = array_slice(array_column($categories, 'name'), 0, 3);

        $seoTitle = $this->title($name, $roots);
        $intro = $name.' w Ortezka.pl: '.$countText.' marki'
            .($topCategories === [] ? '' : ', m.in. '.implode(', ', array_map(mb_strtolower(...), $topCategories)))
            .'. Sprawdź ceny, rozmiary i dostępność.';
        $canonicalUrl = $page > 1 ? route('brands.show', ['brand' => $brand, 'page' => $page]) : $brandUrl;

        if ($page > 1) {
            $seoTitle .= ' — Strona '.$page;
        }

        $seoDescription = $this->limitText($intro, 160);

        return view('pages.brands.show', [
            'brand' => $found,
            'intro' => $intro,
            'brandCategories' => array_slice($categories, 0, 10),
            'products' => $products,
            'filters' => $filters,
            'isFiltered' => $isFiltered,
            'attributeFilters' => $attributeFilters,
            'duplicateNames' => $this->listing->duplicateNames($products->items()),
            'seoTitle' => $seoTitle,
            'seoDescription' => $seoDescription,
            'canonicalUrl' => $canonicalUrl,
            // Sorted and filtered views repeat the brand, and a brand with one or two products is too thin to index.
            'robots' => $isFiltered || ! Brands::isIndexed($found) ? 'noindex, follow' : null,
            'openGraphTitle' => $seoTitle,
            'openGraphDescription' => $seoDescription,
            'openGraphType' => 'website',
            'structuredData' => [[
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Strona główna', 'item' => route('home')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Marki', 'item' => route('brands.index')],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => $canonicalUrl],
                ],
            ]],
        ]);
    }

    /**
     * "{Brand} – {root}, {root}", with as many of the brand's top-level categories as fit in 70 characters,
     * so a long name is never cut mid-word.
     *
     * @param  list<string>  $roots
     */
    private function title(string $name, array $roots): string
    {
        $title = $name.' – '.($roots === [] ? 'produkty marki' : array_shift($roots));

        foreach (array_slice($roots, 0, 1) as $root) {
            if (mb_strlen($title.', '.$root) <= 70) {
                $title .= ', '.$root;
            }
        }

        return $title;
    }

    private function limitText(string $text, int $limit): string
    {
        return Str::limit(Str::squish($text), $limit, '');
    }
}
