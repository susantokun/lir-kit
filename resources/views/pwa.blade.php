{{--
    Tag install seperti aplikasi (PWA). Pasang di <head> sebelum @inertiaHead: @include('lir-kit::pwa'). Browser
    menampilkan tombol Install di address bar saat manifest, ikon 192px dan 512px, serta HTTPS (atau localhost)
    terpenuhi; tidak perlu service worker. Nama dan warnanya mengikuti Pengaturan > Situs dan Desain, ikonnya
    public/pwa/icon-192.png dan icon-512.png (ganti dengan logo aplikasi).
--}}
@if (\Lir\Kit\Features::enabled(\Lir\Kit\Features::PWA))
    @php
        $lirPwaColor = \Lir\Kit\Support\ThemeColor::hex(config('lir-kit.pwa.theme_color') ?? config('lir-kit.design.color'));
    @endphp
    <link rel="manifest" href="{{ route('lir-kit.manifest') }}">
    @if ($lirPwaColor)
        <meta name="theme-color" content="{{ $lirPwaColor }}">
    @endif
    <meta name="apple-mobile-web-app-title" content="{{ \Lir\Kit\LirKit::site()['name'] }}">
@endif
