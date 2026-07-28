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

**Restaurant:** {{ $restaurantName }}

**Datum:** {{ $date }}

**Uhrzeit:** {{ $time }}

**Personen:** {{ $persons }}

@if (! empty($tableName))
**Tisch:** {{ $tableName }}
@endif

@if (! empty($notes))
**Notizen:** {{ $notes }}
@endif

<x-mail::button :url="$guestUrl">
Reservierung ansehen
</x-mail::button>

@if (! empty($address) || ! empty($contactEmail) || ! empty($contactPhone))
---

**Kontakt**

@if (! empty($address))
{{ $address }}

@endif
@if (! empty($contactEmail))
E-Mail: {{ $contactEmail }}

@endif
@if (! empty($contactPhone))
Telefon: {{ $contactPhone }}
@endif
@endif

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $restaurantName }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
