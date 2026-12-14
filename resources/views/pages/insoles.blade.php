@extends('layouts.storefront')

@section('content')
    <div class="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="text-sm font-medium text-zinc-500">Usługa w sklepie stacjonarnym w Poznaniu</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-zinc-900">{{ $page->title }}</h1>
            <div class="mt-3 max-w-2xl text-base leading-7 text-zinc-600">
                {!! $page->intro !!}
            </div>

            @include('pages.legal._highlights', ['items' => [
                ['title' => '1. Badanie stóp', 'text' => 'Analiza stopy na podoskopie i pobranie odcisku.'],
                ['title' => '2. Formowanie na gorąco', 'text' => 'Wkładki SIDAS dopasowane do Twoich stóp i butów.'],
                ['title' => '3. Konsultacja w cenie', 'text' => 'Konsultacja fizjoterapeutyczna wliczona w cenę wkładek.'],
            ]])

            <div class="prose prose-zinc mt-10 max-w-none prose-h2:mt-8 prose-h2:text-xl prose-a:font-medium">
                {!! $page->content !!}
            </div>
        </div>
    </div>
@endsection
