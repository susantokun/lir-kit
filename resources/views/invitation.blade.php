{{-- Bingkai sama dengan halaman masuk (Pengaturan > Desain), dalam HTML biasa agar tidak perlu build aplikasi. --}}
@php($centered = $layout === 'centered')
@php($levels = ['owner' => __('Pemilik'), 'admin' => __('Admin'), 'member' => __('Anggota')])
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
        :root { --accent: {{ $accent }}; --accent-text: {{ $accentText }}; --text: #0a0a0a; --muted: #6b7280; --border: #e5e7eb; --soft: #f7f7f8; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; font-family: "Geist Variable", Geist, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--text); background: var(--soft); -webkit-font-smoothing: antialiased; }
        svg { width: 1rem; height: 1rem; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; flex: none; }

        .brand { display: flex; align-items: center; gap: .625rem; font-size: 1.125rem; font-weight: 600; }
        .brand img, .brand .mark { width: 2.25rem; height: 2.25rem; border-radius: .625rem; object-fit: contain; }
        .mark { display: grid; place-items: center; flex: none; background: var(--accent); color: var(--accent-text); font-weight: 700; }

        aside { position: relative; overflow: hidden; display: none; flex-direction: column; justify-content: space-between; gap: 2rem; padding: 3rem; background: var(--accent); color: var(--accent-text); }
        aside > * { position: relative; }
        aside .mark { background: var(--accent-text); color: var(--accent); }
        aside::before, body.page::before { content: ""; position: absolute; inset: 0; pointer-events: none; }
        .dots aside::before { background: radial-gradient(circle at 85% 0, rgb(255 255 255 / .16), transparent 45%), radial-gradient(circle at 0 100%, rgb(0 0 0 / .25), transparent 50%); }
        .dots aside::after { content: ""; position: absolute; inset: 0; background: radial-gradient(currentColor 1px, transparent 1px) 0 0 / 22px 22px; opacity: .15; pointer-events: none; }
        .grid aside::before { background: linear-gradient(currentColor 1px, transparent 1px) 0 0 / 44px 44px, linear-gradient(90deg, currentColor 1px, transparent 1px) 0 0 / 44px 44px; opacity: .1; }
        .aurora aside::before { background: radial-gradient(circle at 90% 5%, rgb(255 255 255 / .3), transparent 45%), radial-gradient(circle at 10% 95%, rgb(0 0 0 / .3), transparent 50%), radial-gradient(circle at 30% 40%, rgb(255 255 255 / .14), transparent 35%); }
        .binary aside::before { background: currentColor; -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='96' height='128'%3E%3Cg fill='black' font-family='Consolas,Menlo,monospace' font-size='12'%3E%3Ctext x='4' y='12' fill-opacity='0.2'%3E1%3C/text%3E%3Ctext x='4' y='28' fill-opacity='0.4'%3E0%3C/text%3E%3Ctext x='4' y='44' fill-opacity='0.6'%3E1%3C/text%3E%3Ctext x='4' y='60' fill-opacity='0.8'%3E1%3C/text%3E%3Ctext x='4' y='76' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='28' y='60' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='28' y='76' fill-opacity='0.5'%3E1%3C/text%3E%3Ctext x='28' y='92' fill-opacity='0.75'%3E0%3C/text%3E%3Ctext x='28' y='108' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='52' y='28' fill-opacity='0.17'%3E1%3C/text%3E%3Ctext x='52' y='44' fill-opacity='0.33'%3E1%3C/text%3E%3Ctext x='52' y='60' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='52' y='76' fill-opacity='0.67'%3E1%3C/text%3E%3Ctext x='52' y='92' fill-opacity='0.83'%3E0%3C/text%3E%3Ctext x='52' y='108' fill-opacity='1.0'%3E1%3C/text%3E%3Ctext x='76' y='92' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='76' y='108' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='76' y='124' fill-opacity='0.75'%3E1%3C/text%3E%3Ctext x='76' y='12' fill-opacity='1.0'%3E1%3C/text%3E%3C/g%3E%3C/svg%3E"); mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='96' height='128'%3E%3Cg fill='black' font-family='Consolas,Menlo,monospace' font-size='12'%3E%3Ctext x='4' y='12' fill-opacity='0.2'%3E1%3C/text%3E%3Ctext x='4' y='28' fill-opacity='0.4'%3E0%3C/text%3E%3Ctext x='4' y='44' fill-opacity='0.6'%3E1%3C/text%3E%3Ctext x='4' y='60' fill-opacity='0.8'%3E1%3C/text%3E%3Ctext x='4' y='76' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='28' y='60' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='28' y='76' fill-opacity='0.5'%3E1%3C/text%3E%3Ctext x='28' y='92' fill-opacity='0.75'%3E0%3C/text%3E%3Ctext x='28' y='108' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='52' y='28' fill-opacity='0.17'%3E1%3C/text%3E%3Ctext x='52' y='44' fill-opacity='0.33'%3E1%3C/text%3E%3Ctext x='52' y='60' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='52' y='76' fill-opacity='0.67'%3E1%3C/text%3E%3Ctext x='52' y='92' fill-opacity='0.83'%3E0%3C/text%3E%3Ctext x='52' y='108' fill-opacity='1.0'%3E1%3C/text%3E%3Ctext x='76' y='92' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='76' y='108' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='76' y='124' fill-opacity='0.75'%3E1%3C/text%3E%3Ctext x='76' y='12' fill-opacity='1.0'%3E1%3C/text%3E%3C/g%3E%3C/svg%3E"); opacity: .2; }
        .code aside::before { background: currentColor; -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='128' height='128'%3E%3Cg fill='black' font-family='Consolas,Menlo,monospace'%3E%3Ctext x='8' y='24' font-size='17'%3E%7B %7D%3C/text%3E%3Ctext x='70' y='18' font-size='12'%3E=%26gt;%3C/text%3E%3Ctext x='96' y='46' font-size='15'%3E%26lt;/%26gt;%3C/text%3E%3Ctext x='40' y='56' font-size='12'%3E();%3C/text%3E%3Ctext x='6' y='84' font-size='13'%3E//%3C/text%3E%3Ctext x='66' y='88' font-size='17'%3E%5B %5D%3C/text%3E%3Ctext x='28' y='116' font-size='12'%3E%26amp;%26amp;%3C/text%3E%3Ctext x='98' y='118' font-size='13'%3E!=%3C/text%3E%3C/g%3E%3C/svg%3E"); mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='128' height='128'%3E%3Cg fill='black' font-family='Consolas,Menlo,monospace'%3E%3Ctext x='8' y='24' font-size='17'%3E%7B %7D%3C/text%3E%3Ctext x='70' y='18' font-size='12'%3E=%26gt;%3C/text%3E%3Ctext x='96' y='46' font-size='15'%3E%26lt;/%26gt;%3C/text%3E%3Ctext x='40' y='56' font-size='12'%3E();%3C/text%3E%3Ctext x='6' y='84' font-size='13'%3E//%3C/text%3E%3Ctext x='66' y='88' font-size='17'%3E%5B %5D%3C/text%3E%3Ctext x='28' y='116' font-size='12'%3E%26amp;%26amp;%3C/text%3E%3Ctext x='98' y='118' font-size='13'%3E!=%3C/text%3E%3C/g%3E%3C/svg%3E"); opacity: .14; }
        .abap aside::before { background: linear-gradient(#f0ab00 .25rem, transparent .25rem), linear-gradient(rgb(255 255 255 / .16), transparent 40%, rgb(0 0 0 / .38)); }
        aside h2 { max-width: 28rem; margin: 0; font-size: 2.25rem; line-height: 1.2; letter-spacing: -.02em; }
        aside .tagline { max-width: 28rem; margin: .75rem 0 0; opacity: .75; line-height: 1.6; }
        aside ul { margin: 2rem 0 0; padding: 0; list-style: none; display: grid; gap: 1rem; font-size: .875rem; }
        aside li { display: flex; align-items: center; gap: .75rem; }
        aside li span { display: grid; place-items: center; width: 2rem; height: 2rem; flex: none; border-radius: .5rem; background: color-mix(in srgb, var(--accent-text) 14%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--accent-text) 20%, transparent); }
        aside footer { font-size: .75rem; opacity: .6; }

        main { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.5rem; padding: 3rem 1rem; }
        .content { width: 100%; max-width: 26rem; background: #fff; border: 1px solid var(--border); border-radius: 1rem; padding: 1.75rem; box-shadow: 0 1px 2px rgb(0 0 0 / .04); }
        .content > * + * { margin-top: 1.5rem; }
        .avatar { width: 3.25rem; height: 3.25rem; border-radius: .875rem; font-size: 1.25rem; }
        img.avatar { display: block; object-fit: contain; border: 1px solid var(--border); background: #fff; padding: .375rem; }
        .eyebrow { margin: 1.25rem 0 .375rem; font-size: .75rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        h1 { margin: 0; font-size: 1.75rem; line-height: 1.25; letter-spacing: -.02em; overflow-wrap: anywhere; }
        p { margin: .5rem 0 0; color: var(--muted); font-size: .875rem; line-height: 1.6; overflow-wrap: anywhere; }
        dl { margin-bottom: 0; border: 1px solid var(--border); border-radius: .75rem; overflow: hidden; font-size: .875rem; }
        dl div { display: flex; justify-content: space-between; gap: 1rem; padding: .75rem 1rem; }
        dl div + div { border-top: 1px solid var(--border); }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 500; text-align: right; overflow-wrap: anywhere; }
        .errors { margin-bottom: 0; padding: .75rem 1rem; list-style: none; border: 1px solid #fecaca; border-radius: .625rem; background: #fef2f2; color: #b91c1c; font-size: .875rem; line-height: 1.6; }
        .required { color: #dc2626; }
        label { display: block; margin-bottom: 1rem; font-size: .875rem; font-weight: 500; }
        input { display: block; width: 100%; height: 2.75rem; margin-top: .375rem; padding: 0 .875rem; border: 1px solid var(--border); border-radius: .625rem; background: #fff; color: inherit; font: inherit; font-weight: 400; }
        input:focus { outline: 0; border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent); }
        .button { display: flex; align-items: center; justify-content: center; gap: .5rem; width: 100%; height: 2.75rem; border: 0; border-radius: .625rem; background: var(--accent); color: var(--accent-text); font: inherit; font-size: .9375rem; font-weight: 500; text-decoration: none; cursor: pointer; transition: filter .15s; }
        .button:hover { filter: brightness(1.2); }
        .button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .help { text-align: center; font-size: .75rem; }
        .help a { color: inherit; }

        @media (min-width: 64rem) {
            body.split, body.split-right { grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); }
            body.split aside, body.split-right aside { display: flex; }
            body.split-right aside { order: 2; }
            body.split main, body.split-right main { background: #fff; }
            body.split main > .brand, body.split-right main > .brand { display: none; }
            body.split .content, body.split-right .content { max-width: 24rem; border: 0; padding: 0; box-shadow: none; }
        }
        body.centered { position: relative; }
        body.centered main { position: relative; }
        body.centered.dots { background: var(--soft) radial-gradient(#dcdfe4 1px, transparent 1px) 0 0 / 22px 22px; }
        body.centered.grid { background: linear-gradient(#e9ebee 1px, transparent 1px) 0 0 / 44px 44px, linear-gradient(90deg, #e9ebee 1px, var(--soft) 1px) 0 0 / 44px 44px; }
        body.centered.aurora { background: radial-gradient(circle at 80% 10%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 45%), radial-gradient(circle at 10% 90%, color-mix(in srgb, var(--accent) 12%, transparent), transparent 45%), var(--soft); }
        body.centered.binary { background: var(--soft) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='96' height='128'%3E%3Cg fill='%23cfd4da' font-family='Consolas,Menlo,monospace' font-size='12'%3E%3Ctext x='4' y='12' fill-opacity='0.2'%3E1%3C/text%3E%3Ctext x='4' y='28' fill-opacity='0.4'%3E0%3C/text%3E%3Ctext x='4' y='44' fill-opacity='0.6'%3E1%3C/text%3E%3Ctext x='4' y='60' fill-opacity='0.8'%3E1%3C/text%3E%3Ctext x='4' y='76' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='28' y='60' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='28' y='76' fill-opacity='0.5'%3E1%3C/text%3E%3Ctext x='28' y='92' fill-opacity='0.75'%3E0%3C/text%3E%3Ctext x='28' y='108' fill-opacity='1.0'%3E0%3C/text%3E%3Ctext x='52' y='28' fill-opacity='0.17'%3E1%3C/text%3E%3Ctext x='52' y='44' fill-opacity='0.33'%3E1%3C/text%3E%3Ctext x='52' y='60' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='52' y='76' fill-opacity='0.67'%3E1%3C/text%3E%3Ctext x='52' y='92' fill-opacity='0.83'%3E0%3C/text%3E%3Ctext x='52' y='108' fill-opacity='1.0'%3E1%3C/text%3E%3Ctext x='76' y='92' fill-opacity='0.25'%3E0%3C/text%3E%3Ctext x='76' y='108' fill-opacity='0.5'%3E0%3C/text%3E%3Ctext x='76' y='124' fill-opacity='0.75'%3E1%3C/text%3E%3Ctext x='76' y='12' fill-opacity='1.0'%3E1%3C/text%3E%3C/g%3E%3C/svg%3E"); }
        body.centered.code { background: var(--soft) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='128' height='128'%3E%3Cg fill='%23dfe3e8' font-family='Consolas,Menlo,monospace'%3E%3Ctext x='8' y='24' font-size='17'%3E%7B %7D%3C/text%3E%3Ctext x='70' y='18' font-size='12'%3E=%26gt;%3C/text%3E%3Ctext x='96' y='46' font-size='15'%3E%26lt;/%26gt;%3C/text%3E%3Ctext x='40' y='56' font-size='12'%3E();%3C/text%3E%3Ctext x='6' y='84' font-size='13'%3E//%3C/text%3E%3Ctext x='66' y='88' font-size='17'%3E%5B %5D%3C/text%3E%3Ctext x='28' y='116' font-size='12'%3E%26amp;%26amp;%3C/text%3E%3Ctext x='98' y='118' font-size='13'%3E!=%3C/text%3E%3C/g%3E%3C/svg%3E"); }
        body.centered.abap { background: linear-gradient(color-mix(in srgb, var(--accent) 22%, transparent), transparent 60%), var(--soft); }
        body.centered .content { box-shadow: 0 1px 2px rgb(0 0 0 / .04), 0 16px 40px -16px rgb(0 0 0 / .14); }
    </style>
</head>
<body class="{{ $layout }} {{ $background }}">
@unless ($centered)
    <aside>
        <div class="brand">
            @if ($appLogo)
                <img src="{{ $appLogo }}" alt="">
            @else
                <span class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($appName, 0, 1)) }}</span>
            @endif
            <span>{{ $appName }}</span>
        </div>
        <div>
            <h2>{{ __('Satu langkah lagi untuk bekerja bersama.') }}</h2>
            @if ($tagline)
                <p class="tagline" style="color: inherit">{{ $tagline }}</p>
            @endif
            <ul>
                <li><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-8 9-4.5-1.5-8-4-8-9V5l8-3 8 3z"/><path d="m9 12 2 2 4-4"/></svg></span>{{ __('Tautan ini hanya berlaku untuk email yang diundang') }}</li>
                <li><span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>{{ __('Satu akun untuk semua perusahaan yang Anda ikuti') }}</li>
                <li><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg></span>{{ __('Berpindah perusahaan kapan saja dari menu samping') }}</li>
            </ul>
        </div>
        <footer>&copy; {{ now()->year }} {{ $appName }}</footer>
    </aside>
@endunless

<main>
    <div class="brand">
        @if ($appLogo)
            <img src="{{ $appLogo }}" alt="">
        @else
            <span class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($appName, 0, 1)) }}</span>
        @endif
        <span>{{ $appName }}</span>
    </div>

    <div class="content">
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
                <p class="eyebrow">{{ __('Undangan perusahaan') }}</p>
                <h1>{{ __('Bergabung dengan :company', ['company' => $invitation->tenant->name]) }}</h1>
                <p>{{ __('Undangan untuk :email.', ['email' => $invitation->email]) }}</p>
            </header>

            <dl>
                <div><dt>{{ __('Sebagai') }}</dt><dd>{{ $levels[$invitation->level] ?? $invitation->level }}</dd></div>
                <div><dt>{{ __('Berlaku sampai') }}</dt><dd>{{ $invitation->expires_at->locale(app()->getLocale())->translatedFormat('j F Y') }}</dd></div>
            </dl>

            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            <div>
                @if ($state === 'other')
                    <p style="margin: 0 0 1rem">{{ __('Anda sedang masuk dengan akun lain. Keluar dulu, lalu buka tautan ini lagi.') }}</p>
                    <a class="button" href="{{ url('/') }}">{{ __('Ke beranda') }}</a>
                @elseif ($state === 'sign-in')
                    <a class="button" href="{{ route('lir-kit.invitation.login', $token) }}">{{ __('Masuk') }} <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></a>
                    <p class="help">{{ __('Masuk dengan akun itu untuk menerima undangan.') }}</p>
                @else
                    <form method="post" action="{{ route('lir-kit.invitation.accept', $token) }}">
                        @csrf
                        @if ($state === 'register')
                            <label>{{ __('Nama') }} <span class="required" aria-hidden="true">*</span><input name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name"></label>
                            @if ($sso)
                                <p class="help">{{ __('Tidak perlu kata sandi: setelah akun dibuat, masuk lewat tombol ":name".', ['name' => $sso]) }}</p>
                            @else
                                <label>{{ __('Kata sandi') }} <span class="required" aria-hidden="true">*</span><input type="password" name="password" required autocomplete="new-password"></label>
                                <label>{{ __('Ulangi kata sandi') }} <span class="required" aria-hidden="true">*</span><input type="password" name="password_confirmation" required autocomplete="new-password"></label>
                            @endif
                        @endif
                        <button class="button" type="submit">{{ $state === 'register' ? __('Buat akun dan bergabung') : __('Terima undangan') }}</button>
                    </form>
                @endif
            </div>
        @endif

        @if ($contact)
            <p class="help">{{ __('Butuh bantuan?') }} <a href="mailto:{{ $contact }}">{{ $contact }}</a></p>
        @endif
    </div>
</main>
</body>
</html>
