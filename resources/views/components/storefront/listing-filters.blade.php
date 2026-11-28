@props([
    'action',
    'filters',
    'brands' => [],
    'attributeFilters' => [],
    'searchQuery' => null,
])

{{--
    The filter sidebar of a product listing, shown under the category list. On a wide screen ticking a box reloads
    the list; the price waits for its button. On a phone the panel folds away on every reload, so there the boxes
    wait for "Pokaż wyniki", which stays at the bottom of the screen while the panel is open. The sort select in the listing's sort bar belongs to this form (form="listing-filters").
--}}
@php
    $activeCount = ($filters['price_min'] !== null || $filters['price_max'] !== null ? 1 : 0)
        + count($filters['brands'])
        + ($filters['available'] ? 1 : 0)
        + array_sum(array_map('count', $filters['attributes'] ?? []));
    $resetUrl = $searchQuery !== null ? $action.'?'.http_build_query(['q' => $searchQuery]) : $action;
    $priceValue = static fn (?int $amount): string => $amount === null ? '' : rtrim(rtrim(number_format($amount / 100, 2, '.', ''), '0'), '.');
    // Filters whose every value has a colour (hair colour) are a grid of swatches instead of a list.
    $isSwatchFilter = static fn (array $attributeFilter): bool => $attributeFilter['values'] !== []
        && array_filter($attributeFilter['values'], static fn (array $value): bool => $value['swatch'] === null) === [];
    $summaryClass = 'flex cursor-pointer list-none items-center justify-between gap-3 py-3 text-sm font-bold text-slate-900 [&::-webkit-details-marker]:hidden';
    $chevron = '<svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>';
@endphp

<div x-data="{ open: false }">
    <button
        type="button"
        class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3.5 text-left shadow-sm lg:hidden"
        :aria-expanded="open.toString()"
        aria-controls="listing-filters"
        @click="open = ! open"
    >
        <span class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-[#155fa8]">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0" />
                    <circle cx="16" cy="6" r="2" /><circle cx="10" cy="12" r="2" /><circle cx="18" cy="18" r="2" />
                </svg>
            </span>
            <span>
                <strong class="block text-sm font-bold text-slate-900">Filtry</strong>
                <span class="block text-xs text-slate-500">{{ $activeCount > 0 ? 'Wybrane: '.$activeCount : 'Zawęź listę produktów' }}</span>
            </span>
        </span>
        <svg class="h-5 w-5 text-slate-400 transition-transform" :class="{ 'rotate-180': open }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
        </svg>
    </button>

    <form
        id="listing-filters"
        method="GET"
        action="{{ $action }}"
        aria-label="Filtry"
        class="rounded-[24px] border border-slate-200 bg-white px-5 pb-5 pt-3 shadow-[0_14px_45px_rgba(15,23,42,0.06)] max-lg:mt-3 max-lg:hidden max-lg:data-open:block"
        x-bind:data-open="open"
        x-on:change="if ($event.target.type === 'checkbox' && window.matchMedia('(min-width: 1024px)').matches) $el.requestSubmit()"
    >
        @if ($searchQuery !== null)
            <input type="hidden" name="q" value="{{ $searchQuery }}">
        @endif

        <div class="flex items-center justify-between gap-3 py-2">
            <h2 class="text-base font-extrabold text-slate-950">Filtry</h2>
            @if ($activeCount > 0)
                <a href="{{ $resetUrl }}" class="text-xs font-semibold text-[#155fa8] hover:text-[#0b3b70]">Wyczyść wszystkie</a>
            @endif
        </div>

        <details class="group border-t border-slate-100" open>
            <summary class="{{ $summaryClass }}">Cena i dostępność {!! $chevron !!}</summary>
            <div class="pb-4">
                <div class="flex items-end gap-2">
                    <label class="block min-w-0 flex-1">
                        <span class="mb-1 block text-xs font-semibold text-slate-500">od (zł)</span>
                        <input type="number" name="cena_od" min="0" step="1" inputmode="numeric" value="{{ $priceValue($filters['price_min']) }}" class="block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </label>
                    <label class="block min-w-0 flex-1">
                        <span class="mb-1 block text-xs font-semibold text-slate-500">do (zł)</span>
                        <input type="number" name="cena_do" min="0" step="1" inputmode="numeric" value="{{ $priceValue($filters['price_max']) }}" class="block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </label>
                    <button type="submit" class="rounded-xl bg-[#155fa8] px-3 py-2 text-sm font-bold text-white transition hover:bg-[#0b3b70]">Zastosuj</button>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="dostepne" value="1" @checked($filters['available']) class="h-4 w-4 rounded border-slate-300">
                    Tylko dostępne
                </label>
            </div>
        </details>

        @foreach ($attributeFilters as $attributeFilter)
            @php($chosen = $filters['attributes'][$attributeFilter['slug']] ?? [])
            <details class="group border-t border-slate-100" @if ($chosen !== [] || $loop->index < 4) open @endif>
                <summary class="{{ $summaryClass }}">
                    <span>
                        {{ $attributeFilter['name'] }}
                        @if ($chosen !== [])
                            <span class="ml-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-bold text-[#155fa8]">{{ count($chosen) }}</span>
                        @endif
                    </span>
                    {!! $chevron !!}
                </summary>

                @if ($isSwatchFilter($attributeFilter))
                    <div class="grid grid-cols-4 gap-x-1 gap-y-3 pb-4">
                        @foreach ($attributeFilter['values'] as $value)
                            <label class="group/swatch flex cursor-pointer flex-col items-center gap-1.5 text-center text-xs leading-tight text-slate-600 has-checked:font-semibold has-checked:text-[#155fa8]" title="{{ $value['name'] }} ({{ $value['count'] }})">
                                <input type="checkbox" name="{{ $attributeFilter['slug'] }}[]" value="{{ $value['slug'] }}" @checked(in_array($value['slug'], $chosen, true)) class="peer sr-only">
                                <span class="block h-9 w-9 rounded-full border border-slate-300 ring-offset-2 transition group-hover/swatch:scale-105 peer-checked:ring-2 peer-checked:ring-[#155fa8] peer-focus-visible:ring-2 peer-focus-visible:ring-[#155fa8]/50" style="background-color: {{ $value['swatch'] }}" aria-hidden="true"></span>
                                {{ $value['name'] }}
                            </label>
                        @endforeach
                    </div>
                @else
                    <div class="max-h-72 space-y-0.5 overflow-y-auto pb-4">
                        @foreach ($attributeFilter['values'] as $value)
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-1 py-1 text-sm text-slate-700 hover:bg-slate-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" name="{{ $attributeFilter['slug'] }}[]" value="{{ $value['slug'] }}" @checked(in_array($value['slug'], $chosen, true)) class="h-4 w-4 rounded border-slate-300">
                                    {{ $value['name'] }}
                                </span>
                                <span class="text-xs text-slate-400">{{ $value['count'] }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </details>
        @endforeach

        @if ($brands !== [])
            <details class="group border-t border-slate-100" @if ($filters['brands'] !== [] || count($brands) <= 8) open @endif>
                <summary class="{{ $summaryClass }}">
                    <span>
                        Producent
                        @if ($filters['brands'] !== [])
                            <span class="ml-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-bold text-[#155fa8]">{{ count($filters['brands']) }}</span>
                        @endif
                    </span>
                    {!! $chevron !!}
                </summary>
                <div class="max-h-72 space-y-0.5 overflow-y-auto pb-4">
                    @foreach ($brands as $brand)
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-1 py-1 text-sm text-slate-700 hover:bg-slate-50">
                            <span class="flex items-center gap-2">
                                <input type="checkbox" name="marka[]" value="{{ $brand['slug'] }}" @checked(in_array($brand['slug'], $filters['brands'], true)) class="h-4 w-4 rounded border-slate-300">
                                {{ $brand['name'] }}
                            </span>
                            <span class="text-xs text-slate-400">{{ $brand['count'] }}</span>
                        </label>
                    @endforeach
                </div>
            </details>
        @endif

        <div class="sticky bottom-0 -mx-5 mt-2 bg-white px-5 pb-1 pt-3 lg:hidden">
            <button type="submit" class="w-full rounded-xl bg-[#155fa8] px-5 py-3 text-sm font-bold text-white shadow-lg transition hover:bg-[#0b3b70]">
                Pokaż wyniki
            </button>
        </div>
    </form>
</div>
