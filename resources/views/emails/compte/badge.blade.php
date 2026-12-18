{{-- Pastille d'état. `$ton` : attente, ok, alerte ou info. --}}
@php
    $teintes = [
        'attente' => ['#fff4e5', '#b45309'],
        'ok'      => ['#e8f8ee', '#15803d'],
        'alerte'  => ['#fdecec', '#b91c1c'],
        'info'    => ['#e8f0fe', '#1d4ed8'],
    ][$ton ?? 'info'] ?? ['#e8f0fe', '#1d4ed8'];
@endphp
<span style="display:inline-block;padding:6px 14px;border-radius:999px;background:{{ $teintes[0] }};color:{{ $teintes[1] }};font-size:12px;font-weight:bold;letter-spacing:.6px;text-transform:uppercase;">&#9679;&nbsp;{{ $texte }}</span>
