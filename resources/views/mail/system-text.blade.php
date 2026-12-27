{{-- Teks biasa, bukan HTML: escape mengubah & di tautan menjadi &amp; dan merusak tanda tangannya. --}}{!! $body !!}
@if (filled($action ?? null))

{!! $action['label'] !!}: {!! $action['url'] !!}
@endif
@if (filled($code ?? null))

{!! $code !!}
@endif
