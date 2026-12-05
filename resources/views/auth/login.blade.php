<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · ITAKA</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="login-page">
    <main class="login-card">
        <div class="login-brand">
            <img class="brand-mark large" src="{{ asset('images/itaka-logo.png') }}" alt="Logo ITAKA">
            <p class="eyebrow">ATTENDANCE & SHIFT MANAGEMENT</p>
            <h1>ITAKA</h1>
            <p>Presensi dan pengelolaan shift karyawan</p>
        </div>
        <form class="login-form" method="post" action="{{ route('login.submit') }}">
            @csrf
            <label>Email perusahaan<input type="email" name="email" value="{{ old('email') }}" placeholder="nama@itaka.co.id" required autofocus></label>
            @error('email')<small class="field-error">{{ $message }}</small>@enderror
            <label>Kata sandi<input type="password" name="password" placeholder="Masukkan kata sandi" required></label>
            <button class="button button-primary full" type="submit">Masuk ke sistem <span>→</span></button>
        </form>
        <div class="login-note">Masuk menggunakan email dan kata sandi perusahaan. Wajah tidak digunakan untuk login; wajah yang didaftarkan satu kali hanya digunakan saat absensi.</div>
    </main>
</body>
</html>
