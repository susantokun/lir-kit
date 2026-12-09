{{--
    Meta untuk mesin pencari dan pratinjau tautan (WhatsApp, Slack, media sosial) yang tidak menjalankan JavaScript.
    Pasang di <head> sebelum @inertiaHead: @include('lir-kit::seo'). Setelah halaman jalan, SiteHead mengganti
    semuanya sesuai halaman (kunci data-inertia sama dengan head-key di sana).
--}}
@php
    $lirSite = \Lir\Kit\LirKit::site();
    $lirText = $lirSite['tagline'] ?: $lirSite['name'];
    $lirUrl = url()->current();
@endphp
<meta name="description" content="{{ $lirText }}" data-inertia="description">
<link rel="canonical" href="{{ $lirUrl }}" data-inertia="canonical">
<meta property="og:type" content="website" data-inertia="og:type">
<meta property="og:site_name" content="{{ $lirSite['name'] }}" data-inertia="og:site_name">
<meta property="og:title" content="{{ $lirSite['name'] }}" data-inertia="og:title">
<meta property="og:description" content="{{ $lirText }}" data-inertia="og:description">
<meta property="og:url" content="{{ $lirUrl }}" data-inertia="og:url">
@if ($lirSite['logo'])
<meta property="og:image" content="{{ url($lirSite['logo']) }}" data-inertia="og:image">
@endif
<meta name="twitter:card" content="summary" data-inertia="twitter:card">
