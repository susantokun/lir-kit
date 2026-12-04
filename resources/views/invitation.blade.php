<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('Undangan') }} · {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #f6f7f9; color: #111827; }
        main { width: min(24rem, calc(100% - 2rem)); background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.5rem; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { margin: 0 0 1rem; color: #4b5563; line-height: 1.5; }
        label { display: block; font-size: .875rem; margin: 0 0 .75rem; }
        input { width: 100%; box-sizing: border-box; margin-top: .25rem; padding: .55rem .7rem; border: 1px solid #d1d5db; border-radius: 8px; font: inherit; }
        button, a.button { display: block; width: 100%; box-sizing: border-box; padding: .6rem; border: 0; border-radius: 8px; background: #111827; color: #fff; font: inherit; text-align: center; text-decoration: none; cursor: pointer; }
        .error { color: #b91c1c; font-size: .875rem; }
    </style>
</head>
<body>
<main>
    @if ($invitation === null)
        <h1>{{ __('Undangan tidak berlaku') }}</h1>
        <p>{{ __('Tautan ini sudah dipakai, kedaluwarsa, atau dibatalkan. Minta undangan baru.') }}</p>
        <a class="button" href="{{ url('/') }}">{{ __('Ke beranda') }}</a>
    @else
        <h1>{{ __('Bergabung dengan :company', ['company' => $invitation->tenant->name]) }}</h1>
        <p>{{ __('Undangan untuk :email.', ['email' => $invitation->email]) }}</p>

        @foreach ($errors->all() as $error)
            <p class="error">{{ $error }}</p>
        @endforeach

        @if ($state === 'other')
            <p>{{ __('Anda sedang masuk dengan akun lain. Keluar dulu, lalu buka tautan ini lagi.') }}</p>
        @elseif ($state === 'sign-in')
            <p>{{ __('Masuk dengan akun itu untuk menerima undangan.') }}</p>
            <a class="button" href="{{ route('lir-kit.invitation.login', $token) }}">{{ __('Masuk') }}</a>
        @else
            <form method="post" action="{{ route('lir-kit.invitation.accept', $token) }}">
                @csrf
                @if ($state === 'register')
                    <label>{{ __('Nama') }}<input name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name"></label>
                    <label>{{ __('Kata sandi') }}<input type="password" name="password" required autocomplete="new-password"></label>
                    <label>{{ __('Ulangi kata sandi') }}<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
                @endif
                <button type="submit">{{ $state === 'register' ? __('Buat akun dan bergabung') : __('Terima undangan') }}</button>
            </form>
        @endif
    @endif
</main>
</body>
</html>
