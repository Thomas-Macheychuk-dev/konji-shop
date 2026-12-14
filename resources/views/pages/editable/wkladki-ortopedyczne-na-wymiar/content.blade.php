@php
    $seller = config('legal.seller');
    $phoneHref = 'tel:'.preg_replace('/[^0-9+]/', '', (string) $seller['phone']);
@endphp
<h2>Jak wykonujemy wkładki na wymiar</h2>
<p>Najpierw badamy stopy na podoskopie, który pokazuje rozkład nacisku i ustawienie stopy. Następnie na stanowisku SIDAS Custom Station pobieramy odcisk stopy: stajesz boso na specjalnym podłożu, a wkładka podgrzana do odpowiedniej temperatury formuje się pod kształt Twoich stóp. Na podstawie wyników badania dobieramy rodzaj wkładki, a w cenę wliczona jest konsultacja fizjoterapeutyczna.</p>
<p>Wkładki są wykonane z trwałych materiałów i zawierają jony srebra, które ograniczają powstawanie nieprzyjemnych zapachów.</p>

<h2>Do jakich butów</h2>
<p>Wkładki SIDAS formujemy do butów codziennych i eleganckich, a także sportowych: biegowych, tenisowych, rowerowych, narciarskich i snowboardowych. W butach narciarskich wkładka przenosi nacisk całą powierzchnią stopy, a nie tylko w kilku punktach, co poprawia stabilność i precyzję prowadzenia nart.</p>

<h2>Dla kogo</h2>
<ul>
    <li>dla osób z płaskostopiem, wysokim podbiciem i innymi wadami stóp,</li>
    <li>dla osób, które odczuwają ból stóp, kolan lub pleców przy chodzeniu i staniu,</li>
    <li>dla sportowców i wszystkich, którzy chcą wygodniej chodzić w swoich butach,</li>
    <li>dla dzieci: dobrze dopasowana wkładka wspiera korekcję wad stóp i kolan w okresie wzrostu.</li>
</ul>
<p>U dorosłych wkładki indywidualne ustawiają stopę i kolano w prawidłowej pozycji, odciążają najbardziej przeciążone miejsca i zmniejszają dolegliwości bólowe. U dzieci wcześnie skorygowana wada stopy nie pogłębia się wraz z dorastaniem.</p>

<h2>Cena i umówienie wizyty</h2>
<p>Wykonanie pary wkładek na wymiar kosztuje <strong>400 zł</strong>. W cenie jest badanie stóp i konsultacja fizjoterapeutyczna.</p>
<p>
    Wizytę umówisz telefonicznie pod numerem <a href="{{ $phoneHref }}">{{ $seller['phone'] }}</a>, mailowo na
    <a href="mailto:{{ $seller['email'] }}">{{ $seller['email'] }}</a> albo przez <a href="{{ route('legal.contact') }}">formularz kontaktowy</a>.
    Zapraszamy do sklepu: {{ $seller['company_name'] }}, ul. {{ $seller['street'] }}, {{ $seller['postcode'] }} {{ $seller['city'] }}.
</p>

<h2>Gotowe wkładki ortopedyczne</h2>
<p>Jeśli nie potrzebujesz wkładek na wymiar, zobacz <a href="{{ route('categories.show', 'wkladki-ortopedyczne') }}">gotowe wkładki ortopedyczne</a> i podkładki do zamówienia online.</p>
