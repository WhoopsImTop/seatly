<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
@if (! empty($logoUrl))
<img src="{{ $logoUrl }}" alt="{{ $restaurantName }}" style="max-height: 56px; max-width: 200px;">
@else
{{ $restaurantName }}
@endif
</x-mail::header>
</x-slot:header>

# {{ $headline }}

{{ $intro }}

**Gast:** {{ $guestName }}

@if (! empty($guestEmail))
**E-Mail:** {{ $guestEmail }}
@endif

@if (! empty($guestPhone))
**Telefon:** {{ $guestPhone }}
@endif

**Datum:** {{ $date }}

**Uhrzeit:** {{ $time }}

**Personen:** {{ $persons }}

@if (! empty($guestAllergies))
**Allergien:** {{ $guestAllergies }}
@endif

@if (! empty($notes))
**Notizen:** {{ $notes }}
@endif

<x-mail::button :url="$dashboardUrl">
Reservierung im Dashboard öffnen
</x-mail::button>

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $restaurantName }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
