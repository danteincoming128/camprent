<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f2a1b">
    <title>@yield('title', 'Beranda') · CampRent</title>
    <link rel="icon" href="{{ asset('img/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ aset('css/app.css') }}">
    <link rel="stylesheet" href="{{ aset('css/diagram.css') }}">
    @stack('styles')
</head>
<body class="@yield('body_class')">
    @include('partials.topbar')

    <main class="halaman">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="footer">
        ⛺ CampRent — Sistem Informasi Penyewaan Peralatan Camping · Tugas PSBO ·
        Pembayaran QRIS pada aplikasi ini adalah <strong>simulasi</strong>.
    </footer>

    @include('partials.diagram-modal')

    <script src="{{ aset('js/drawio-parser.js') }}"></script>
    <script src="{{ aset('js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
