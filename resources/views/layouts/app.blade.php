<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · Camera Auto Analysis</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%233b82f6' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z'/%3E%3Ccircle cx='12' cy='13' r='4'/%3E%3C/svg%3E">
    <script>
        try {
            if (localStorage.getItem('camera-theme') === 'light') {
                document.documentElement.dataset.theme = 'light';
            }
        } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $initials = collect(preg_split('/[\s.]+/', $ui['operator']))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
@endphp
<body data-page="{{ $page ?? '' }}"
      data-shift1="{{ \App\Support\CameraRegistry::shiftStart(1) }}"
      data-shift2="{{ \App\Support\CameraRegistry::shiftStart(2) }}"
      data-status-url="{{ route('api.status') }}">

{{-- ============================================================ SIDEBAR (drawer) --}}
<aside class="sidebar" id="sidebar" aria-label="Menu navigasi">
    <div class="sidebar-head">
        <div class="brand">
            <div class="brand-row">
                <span class="brand-logo">{{ $ui['brand'] }}</span>
                <span class="brand-x">×</span>
                <span class="brand-sub">{{ $ui['brand_sub'] }}</span>
            </div>
            <span class="brand-ver">{{ $ui['version'] }}</span>
        </div>
        <button class="icon-btn" type="button" data-sidebar-close aria-label="Tutup menu"><x-icon name="x" :size="22"/></button>
    </div>
    <nav class="sidebar-nav">
        @foreach ($nav as $group)
            <div class="nav-group">
                <div class="nav-label">{{ $group['label'] }}</div>
                @foreach ($group['items'] as $item)
                    @php
                        $href = route($item['route']).(! empty($item['hash']) ? '#'.$item['hash'] : '');
                        $active = request()->routeIs($item['route']) && empty($item['hash']);
                    @endphp
                    <a href="{{ $href }}" class="nav-item {{ $active ? 'active' : '' }}">
                        <span class="nav-ico c-{{ $item['color'] }}"><x-icon :name="$item['icon']" :size="18"/></span>
                        <span>{{ $item['label'] }}</span>
                        @if (! empty($item['badge']))<span class="badge-new">{{ $item['badge'] }}</span>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
        <div class="nav-group">
            <div class="nav-label">Info</div>
            <div class="note" style="padding:4px 8px">
                {{ $ui['line'] }} · Program {{ $program }}<br>
                Shift 1 {{ str_replace(':', '.', \App\Support\CameraRegistry::shiftStart(1)) }}–{{ str_replace(':', '.', \App\Support\CameraRegistry::shiftStart(2)) }} ·
                Shift 2 {{ str_replace(':', '.', \App\Support\CameraRegistry::shiftStart(2)) }}–{{ str_replace(':', '.', \App\Support\CameraRegistry::shiftStart(1)) }}
            </div>
        </div>
    </nav>
</aside>
<div class="sidebar-backdrop" data-sidebar-close></div>

{{-- ============================================================ HEADER --}}
<header class="topbar">
    <div class="topbar-left">
        <button class="icon-btn" type="button" data-sidebar-open aria-label="Buka menu"><x-icon name="menu" :size="22"/></button>
        <a href="{{ route('home') }}" class="brand-mini">
            <span class="brand-logo">{{ $ui['brand'] }}</span><span class="brand-x">×</span><span class="brand-sub">{{ $ui['brand_sub'] }}</span>
        </a>
    </div>
    <div class="topbar-title">{{ $title ?? 'Camera Auto Analysis' }}</div>
    <div class="topbar-right">
        <select class="select sm theme-select" id="theme-select" aria-label="Tema tampilan">
            <option value="dark">Gelap</option>
            <option value="light">Terang</option>
        </select>
        <span class="shift-pill" id="shift-pill" title="Shift berjalan">
            <x-icon :name="$currentShift['shift'] === 1 ? 'sun' : 'moon'" :size="14"/>
            <span>Shift {{ $currentShift['shift'] }}</span>
        </span>
        <span class="clock" id="clock"><span class="clock-date"></span><span class="clock-time"></span></span>
        <div class="bell" style="position:relative">
            <button class="icon-btn" type="button" id="bell-btn" aria-label="Notifikasi temuan" aria-expanded="false">
                <x-icon name="bell" :size="20"/>
            </button>
            <span class="bell-badge hidden" id="bell-badge">0</span>
            <div class="dropdown hidden" id="bell-menu" role="menu">
                <div class="dropdown-head">Temuan auto analysis (harian terbaru)</div>
                <div id="bell-list"><div class="dropdown-empty">Memuat…</div></div>
            </div>
        </div>
        <div class="user-chip">
            <span class="avatar">{{ mb_strtoupper($initials) }}</span>
            <span class="user-name">{{ $ui['operator'] }}</span>
            <x-icon name="chevron-down" :size="16"/>
        </div>
    </div>
</header>

<main class="page">
    @yield('content')
</main>

<div class="modal-root" id="modal-root" aria-hidden="true"></div>
<div class="toasts" id="toasts" aria-live="polite"></div>

@stack('data')
</body>
</html>
