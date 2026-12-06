@props(['size' => 28])
{{-- Logo resmi PT TACI (public/img/taci-logo.png, latar transparan). --}}
<img class="brand-mark" src="{{ asset('img/taci-logo.png') }}" alt="{{ config('camera.ui.brand') }}"
     height="{{ $size }}" width="{{ (int) round($size * 389 / 104) }}" decoding="async">
