@php
    $seller = config('legal.seller');
    $phoneHref = 'tel:'.preg_replace('/[^0-9+]/', '', (string) $seller['phone']);
@endphp
W naszym sklepie w {{ $seller['city'] === 'Poznań' ? 'Poznaniu' : $seller['city'] }} wykonujemy wkładki ortopedyczne na indywidualne zamówienie:
termoformowalne wkładki SIDAS dopasowane do kształtu Twoich stóp. Cena: <strong>400 zł za parę</strong>, z konsultacją fizjoterapeutyczną.
Umów się pod numerem <a href="{{ $phoneHref }}" class="font-medium text-zinc-900 underline underline-offset-4">{{ $seller['phone'] }}</a>.
