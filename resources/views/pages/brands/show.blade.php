@extends('layouts.storefront')

@section('content')
    <x-storefront.category-page-shell>
    @if ($products->count() > 0 || $isFiltered)
        <x-slot:filters>
            <x-storefront.listing-filters
                :action="route('brands.show', $brand['slug'])"
                :filters="$filters"
                :attribute-filters="$attributeFilters"
            />
        </x-slot:filters>
    @endif
    <section class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-[1480px] px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
            <nav class="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500" aria-label="Okruszki">
                <a href="{{ route('home') }}" class="transition hover:text-[#155fa8]">Strona główna</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('brands.index') }}" class="transition hover:text-[#155fa8]">Marki</a>
                <span aria-hidden="true">/</span>
                <span class="text-slate-600" aria-current="page">{{ $brand['name'] }}</span>
            </nav>

            <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_auto] lg:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#1674c4]">Marka</p>
                    <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-950 sm:text-4xl lg:text-5xl">
                        {{ $brand['name'] }}
                    </h1>
                    <p class="mt-4 max-w-3xl text-sm leading-7 text-slate-600 sm:text-base">{{ $intro }}</p>
                </div>

                <div class="inline-flex w-fit items-center gap-3 rounded-2xl border border-blue-100 bg-blue-50 px-4 py-3">
                    <span>
                        <strong class="block text-sm font-bold text-slate-900">{{ $brand['count'] }} {{ trans_choice('produkt|produkty|produktów', $brand['count']) }}</strong>
                        <span class="block text-xs text-slate-600">tej marki</span>
                    </span>
                </div>
            </div>

            @if ($brandCategories !== [])
                <div class="mt-8 flex flex-wrap gap-2.5" aria-label="Kategorie z produktami marki">
                    @foreach ($brandCategories as $brandCategory)
                        <a
                            href="{{ route('categories.show', $brandCategory['slug']) }}"
                            class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#155fa8]"
                        >
                            {{ $brandCategory['name'] }}
                            <span class="text-xs font-medium text-slate-400">{{ $brandCategory['count'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section>
        <div class="mx-auto max-w-[1480px] px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
            <h2 class="sr-only">Produkty marki {{ $brand['name'] }}</h2>
            <x-storefront.listing-sortbar
                :action="route('brands.show', $brand['slug'])"
                :filters="$filters"
                :sorts="\App\Services\Storefront\ProductListing::SORTS"
                :total="$products->total()"
                :attribute-filters="$attributeFilters"
            />

            @if ($products->count() === 0)
                <div class="rounded-[28px] border border-blue-100 bg-blue-50/70 px-6 py-10 text-center">
                    <h2 class="text-xl font-bold text-slate-900">Brak produktów dla wybranych filtrów</h2>
                    <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-slate-600">Usuń część filtrów albo wyczyść wszystkie.</p>
                    <a href="{{ route('brands.show', $brand['slug']) }}" class="mt-5 inline-flex rounded-xl bg-[#155fa8] px-5 py-3 text-sm font-bold text-white transition hover:bg-[#0b3b70]">Wyczyść filtry</a>
                </div>
            @else
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($products as $product)
                        <x-storefront.product-card :product="$product" :show-code="in_array(mb_strtolower($product->name), $duplicateNames, true)" />
                    @endforeach
                </div>

                <div class="mt-10 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                    {{ $products->onEachSide(1)->links() }}
                </div>
            @endif
        </div>
    </section>
    </x-storefront.category-page-shell>
@endsection
