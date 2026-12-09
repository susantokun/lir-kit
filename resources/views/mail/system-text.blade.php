{{ $body }}
@if (filled($action ?? null))

{{ $action['label'] }}: {{ $action['url'] }}
@endif
@if (filled($code ?? null))

{{ $code }}
@endif
