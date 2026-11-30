@extends('layouts.app', ['title' => 'Analisa Kamera', 'page' => 'visualisasi'])

@section('content')
<style>
/* Teks berjalan (running text) disembunyikan khusus di halaman ini */
.marquee { display: none !important; }
body { --marquee-h: 0px; }
</style>

@endsection