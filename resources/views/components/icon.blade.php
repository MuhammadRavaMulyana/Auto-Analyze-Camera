@props(['name', 'size' => 20, 'stroke' => 2])
<svg {{ $attributes->merge(['class' => 'ic']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! \App\Support\Icons::paths($name) !!}</svg>
