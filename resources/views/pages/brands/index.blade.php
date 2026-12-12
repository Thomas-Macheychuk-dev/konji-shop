@extends('layouts.storefront')

@section('content')
    <x-storefront.category-page-shell wide>
        <section>
            <div class="mx-auto max-w-[1480px] px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
                <nav class="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500" aria-label="Okruszki">
                    <a href="{{ route('home') }}" class="transition hover:text-[#155fa8]">Strona główna</a>
                    <span aria-hidden="true">/</span>
                    <span class="text-slate-900" aria-current="page">Marki</span>
                </nav>

                <p class="mt-6 text-xs font-bold uppercase tracking-[0.18em] text-[#1674c4]">Marki</p>
                <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-950 sm:text-4xl">Marki i producenci</h1>
                <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-600 sm:text-base">
                    {{ $brandCount }} {{ trans_choice('marka|marki|marek', $brandCount) }} w naszym sklepie. Wybierz producenta, aby zobaczyć wszystkie jego produkty.
                </p>

                @if ($groups !== [])
                    <nav class="mt-8 flex flex-wrap gap-1.5" aria-label="Litery">
                        @foreach (array_keys($groups) as $letter)
                            <a href="#marki-{{ \Illuminate\Support\Str::slug($letter) ?: 'cyfry' }}" class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 px-2 text-sm font-bold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#155fa8]">{{ $letter }}</a>
                        @endforeach
                    </nav>

                    <div class="mt-10 space-y-10">
                        @foreach ($groups as $letter => $letterBrands)
                            <section id="marki-{{ \Illuminate\Support\Str::slug($letter) ?: 'cyfry' }}" class="scroll-mt-48">
                                <h2 class="text-xl font-extrabold text-slate-950">{{ $letter }}</h2>
                                <ul class="mt-4 grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                    @foreach ($letterBrands as $brand)
                                        <li>
                                            <a href="{{ route('brands.show', $brand['slug']) }}" class="flex items-baseline justify-between gap-3 rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-blue-50 hover:text-[#155fa8]">
                                                <span>{{ $brand['name'] }}</span>
                                                <span class="text-xs font-medium text-slate-400">{{ $brand['count'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </x-storefront.category-page-shell>
@endsection
