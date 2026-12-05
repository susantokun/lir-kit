<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('Undangan') }} · {{ $appName }}</title>
    @if ($favicon)
        <link rel="icon" href="{{ $favicon }}">
    @endif
    <style>
        :root { --accent: {{ $accent }}; --accent-text: {{ $accentText }}; --text: #0f172a; --muted: #64748b; --border: #e2e8f0; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.5rem; padding: 2rem 1rem; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--text); background: #f8fafc radial-gradient(#dbe2ea 1px, transparent 1px) 0 0 / 22px 22px; -webkit-font-smoothing: antialiased; }
        .brand { display: flex; align-items: center; gap: .625rem; font-weight: 600; }
        .brand img, .brand .mark { width: 2rem; height: 2rem; border-radius: .5rem; object-fit: contain; }
        .mark { display: grid; place-items: center; background: var(--accent); color: var(--accent-text); font-weight: 700; }
        main { width: 100%; max-width: 26rem; background: #fff; border: 1px solid var(--border); border-radius: 1rem; padding: 2rem; box-shadow: 0 1px 2px rgb(15 23 42 / .04), 0 12px 32px -12px rgb(15 23 42 / .12); }
        header { text-align: center; margin-bottom: 1.5rem; }
        .avatar { width: 3.5rem; height: 3.5rem; margin: 0 auto 1rem; border-radius: 1rem; font-size: 1.25rem; }
        img.avatar { display: block; object-fit: contain; border: 1px solid var(--border); background: #fff; padding: .375rem; }
        h1 { font-size: 1.25rem; line-height: 1.4; letter-spacing: -.01em; margin: 0 0 .5rem; overflow-wrap: anywhere; }
        p { margin: 0; color: var(--muted); font-size: .9375rem; line-height: 1.6; overflow-wrap: anywhere; }
        .note { text-align: center; margin-bottom: 1.25rem; }
        .errors { margin: 0 0 1.25rem; padding: .75rem 1rem; list-style: none; border: 1px solid #fecaca; border-radius: .625rem; background: #fef2f2; color: #b91c1c; font-size: .875rem; line-height: 1.6; }
        label { display: block; margin: 0 0 1rem; font-size: .875rem; font-weight: 500; }
        input { display: block; width: 100%; height: 2.75rem; margin-top: .375rem; padding: 0 .875rem; border: 1px solid var(--border); border-radius: .625rem; background: #fff; color: inherit; font: inherit; font-weight: 400; }
        input:focus { outline: 0; border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent); }
        .button { display: flex; align-items: center; justify-content: center; width: 100%; height: 2.75rem; border: 0; border-radius: .625rem; background: var(--accent); color: var(--accent-text); font: inherit; font-weight: 500; text-decoration: none; cursor: pointer; transition: filter .15s; }
        .button:hover { filter: brightness(1.15); }
        .button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    </style>
</head>
<body>
<div class="brand">
    @if ($appLogo)
        <img src="{{ $appLogo }}" alt="">
    @else
        <span class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($appName, 0, 1)) }}</span>
    @endif
    <span>{{ $appName }}</span>
</div>

<main>
    @if ($invitation === null)
        <header>
            <h1>{{ __('Undangan tidak berlaku') }}</h1>
            <p>{{ __('Tautan ini sudah dipakai, kedaluwarsa, atau dibatalkan. Minta undangan baru.') }}</p>
        </header>
        <a class="button" href="{{ url('/') }}">{{ __('Ke beranda') }}</a>
    @else
        <header>
            @if ($companyLogo)
                <img class="avatar" src="{{ $companyLogo }}" alt="">
            @else
                <div class="avatar mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($invitation->tenant->name, 0, 1)) }}</div>
            @endif
            <h1>{{ __('Bergabung dengan :company', ['company' => $invitation->tenant->name]) }}</h1>
            <p>{{ __('Undangan untuk :email.', ['email' => $invitation->email]) }}</p>
        </header>

        @if ($errors->any())
            <ul class="errors" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($state === 'other')
            <p class="note">{{ __('Anda sedang masuk dengan akun lain. Keluar dulu, lalu buka tautan ini lagi.') }}</p>
            <a class="button" href="{{ url('/') }}">{{ __('Ke beranda') }}</a>
        @elseif ($state === 'sign-in')
            <p class="note">{{ __('Masuk dengan akun itu untuk menerima undangan.') }}</p>
            <a class="button" href="{{ route('lir-kit.invitation.login', $token) }}">{{ __('Masuk') }}</a>
        @else
            <form method="post" action="{{ route('lir-kit.invitation.accept', $token) }}">
                @csrf
                @if ($state === 'register')
                    <label>{{ __('Nama') }}<input name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name"></label>
                    <label>{{ __('Kata sandi') }}<input type="password" name="password" required autocomplete="new-password"></label>
                    <label>{{ __('Ulangi kata sandi') }}<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
                @endif
                <button class="button" type="submit">{{ $state === 'register' ? __('Buat akun dan bergabung') : __('Terima undangan') }}</button>
            </form>
        @endif
    @endif
</main>
</body>
</html>
