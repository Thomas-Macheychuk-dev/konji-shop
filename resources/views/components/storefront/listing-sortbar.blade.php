@props([
    'action',
    'filters',
    'sorts',
    'total',
    'brands' => [],
    'attributeFilters' => [],
])

{{--
    Above a product list: the count, the sort select (part of the sidebar's #listing-filters form) and the chosen
    filters, each removable on its own.
--}}
@php
    $query = request()->except('page');
    $without = static function (array $keys, ?string $value = null) use ($query, $action): string {
        foreach ($keys as $key) {
            if ($value === null) {
                unset($query[$key]);
            } elseif (is_array($query[$key] ?? null)) {
                $query[$key] = array_values(array_filter($query[$key], static fn ($chosen): bool => $chosen !== $value));
            }
        }

        $query = array_filter($query, static fn ($item): bool => $item !== [] && $item !== null && $item !== '');

        return $query === [] ? $action : $action.'?'.http_build_query($query);
    };
    $money = static fn (int $amount): string => rtrim(rtrim(number_format($amount / 100, 2, ',', ' '), '0'), ',');

    $chips = [];

    if ($filters['price_min'] !== null || $filters['price_max'] !== null) {
        $label = match (true) {
            $filters['price_max'] === null => 'od '.$money($filters['price_min']).' zł',
            $filters['price_min'] === null => 'do '.$money($filters['price_max']).' zł',
            default => $money($filters['price_min']).'–'.$money($filters['price_max']).' zł',
        };
        $chips[] = ['label' => 'Cena: '.$label, 'url' => $without(['cena_od', 'cena_do'])];
    }

    if ($filters['available']) {
        $chips[] = ['label' => 'Tylko dostępne', 'url' => $without(['dostepne'])];
    }

    foreach ($attributeFilters as $attributeFilter) {
        foreach ($attributeFilter['values'] as $value) {
            if (in_array($value['slug'], $filters['attributes'][$attributeFilter['slug']] ?? [], true)) {
                $chips[] = ['label' => $value['name'], 'swatch' => $value['swatch'], 'url' => $without([$attributeFilter['slug']], $value['slug'])];
            }
        }
    }

    foreach ($brands as $brand) {
        if (in_array($brand['slug'], $filters['brands'], true)) {
            $chips[] = ['label' => $brand['name'], 'url' => $without(['marka'], $brand['slug'])];
        }
    }
@endphp

<div class="mb-6" x-data>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">
            <strong class="font-bold text-slate-900">{{ $total }}</strong> {{ trans_choice('produkt|produkty|produktów', $total) }}
        </p>

        <label class="flex items-center gap-2">
            <span class="text-sm font-semibold text-slate-600">Sortuj</span>
            <select
                name="sort"
                form="listing-filters"
                x-on:change="$el.form.requestSubmit()"
                class="block rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
            >
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @if ($chips !== [])
        <div class="mt-4 flex flex-wrap items-center gap-2">
            @foreach ($chips as $chip)
                <a href="{{ $chip['url'] }}" class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-sm font-medium text-[#155fa8] transition hover:border-[#155fa8]" aria-label="Usuń filtr: {{ $chip['label'] }}">
                    @if (($chip['swatch'] ?? null) !== null)
                        <span class="inline-block h-3 w-3 rounded-full border border-slate-300" style="background-color: {{ $chip['swatch'] }}" aria-hidden="true"></span>
                    @endif
                    {{ $chip['label'] }}
                    <span class="text-base leading-none" aria-hidden="true">×</span>
                </a>
            @endforeach
        </div>
    @endif
</div>
