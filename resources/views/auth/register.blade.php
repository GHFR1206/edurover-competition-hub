@extends('layouts.roborace-auth')

@section('title', 'Daftar Sekolah · RoboRace')
@section('app-class', 'app--register')
@section('layout-class', 'auth-layout--register')
@section('footer-class', 'footer--register')

@section('intro-eyebrow', 'SATU SEKOLAH, BANYAK KEMUNGKINAN')
@section('intro-title', 'Ide hebat dimulai dari timmu!')
@section('intro-description', 'Buat akun, daftarkan sekolah, lalu ajak robotmu menjelajah lintasan.')
@section('intro-mascot', 'dc500.png')
@section('intro-note', 'Data sekolahmu membantu panitia memverifikasi tim. Isi dengan teliti, ya!')
@section('intro-note-mascot', 'e638f.png')

@section('content')
<form class="auth-card register-card" method="POST" action="{{ route('register') }}" novalidate>
    @csrf

    <span class="card-kicker">LANGKAH PERTAMA MENUJU ARENA</span>
    <h2>Daftar sekolah</h2>

    <label class="field">
        <span>Nama lengkap</span>
        <input name="name" type="text" value="{{ old('name') }}" placeholder="Rani Wulandari"
               required autofocus autocomplete="name" @if ($errors->has('name')) aria-invalid="true" @endif>
        @error('name') <small class="field-error">{{ $message }}</small> @enderror
    </label>

    <label class="field">
        <span>Sekolah / Institusi</span>
        <input name="school" type="text" value="{{ old('school') }}" placeholder="SMP Garuda A"
               required @if ($errors->has('school')) aria-invalid="true" @endif>
        @error('school') <small class="field-error">{{ $message }}</small> @enderror
        <small class="field-hint">Satu sekolah boleh mendaftarkan satu tim per jenjang (SD, SMP, atau SMA).</small>
    </label>

    <label class="field">
        <span>Email</span>
        <input name="email" type="email" value="{{ old('email') }}" placeholder="rani@garuda.contoh"
               required autocomplete="username" inputmode="email"
               @if ($errors->has('email')) aria-invalid="true" @endif>
        @error('email') <small class="field-error">{{ $message }}</small> @enderror
        <small class="field-hint field-hint--warning">
            <span aria-hidden="true">⚠</span>
            <span>
                Gunakan format email yang valid, misalnya <strong>nama@sekolah.sch.id</strong>.
                Email ini dipakai untuk verifikasi akun.
            </span>
        </small>
    </label>

    <label class="field">
        <span>Kata sandi</span>
        <div class="password-input @error('password') input-error @enderror">
            <input name="password" type="password" placeholder="••••••••" required
                   autocomplete="new-password" id="register-password" minlength="8"
                   @if ($errors->has('password')) aria-invalid="true" @endif>
            <button type="button" class="eye-button" aria-label="Tampilkan kata sandi" aria-pressed="false"
                    data-password-toggle="register-password">
                <img src="{{ asset('assets/79260.svg') }}" alt="">
            </button>
        </div>
        @error('password') <small class="field-error">{{ $message }}</small> @enderror
    </label>

    <label class="field">
        <span>Konfirmasi kata sandi</span>
        <div class="password-input @error('password_confirmation') input-error @enderror">
            <input name="password_confirmation" type="password" placeholder="••••••••" required
                   autocomplete="new-password" id="register-password-confirmation" minlength="8"
                   @if ($errors->has('password_confirmation')) aria-invalid="true" @endif>
            <button type="button" class="eye-button" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false"
                    data-password-toggle="register-password-confirmation">
                <img src="{{ asset('assets/79260.svg') }}" alt="">
            </button>
        </div>
        @error('password_confirmation') <small class="field-error">{{ $message }}</small> @enderror
    </label>

    <div class="strength" aria-hidden="true">
        @foreach (['Lemah', 'Cukup', 'Baik', 'Kuat'] as $label)
            <div><i data-strength-bar></i><span>{{ $label }}</span></div>
        @endforeach
    </div>

    <div class="password-rules" role="note">
        <strong><span aria-hidden="true">⚠</span> Ketentuan kata sandi</strong>
        <span>○ Wajib minimal 8 karakter</span>
        <span>○ Disarankan mengandung huruf besar, huruf kecil, dan angka</span>
        <span>○ Konfirmasi kata sandi harus sama persis</span>
    </div>

    <button class="submit-button submit-button--yellow" type="submit">Daftar &amp; lanjut</button>

    <p class="terms">
        Dengan mendaftar, kamu menyetujui aturan kompetisi dan penggunaan data untuk verifikasi sekolah.
    </p>
    <p class="switch-page">
        Sudah punya akun? <a href="{{ route('login') }}">Masuk →</a>
    </p>
</form>
@endsection

@push('scripts')
<script>
    // Show/hide toggles: one handler for every password field on the page so the
    // main and confirmation inputs behave identically.
    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        var input = document.getElementById(button.getAttribute('data-password-toggle'));
        if (!input) return;

        button.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            button.setAttribute(
                'aria-label',
                (show ? 'Sembunyikan ' : 'Tampilkan ') + (input.name === 'password' ? 'kata sandi' : 'konfirmasi kata sandi')
            );
        });
    });

    // Live strength meter so the warning block is actionable, not decorative.
    var password = document.getElementById('register-password');
    var bars = document.querySelectorAll('[data-strength-bar]');

    function score(value) {
        var points = 0;
        if (value.length >= 8) points++;
        if (/[a-z]/.test(value) && /[A-Z]/.test(value)) points++;
        if (/[0-9]/.test(value)) points++;
        if (/[^A-Za-z0-9]/.test(value) || value.length >= 12) points++;
        return points;
    }

    if (password) {
        password.addEventListener('input', function () {
            var points = score(password.value);
            bars.forEach(function (bar, index) {
                bar.classList.toggle('active', index < points);
            });
        });
    }
</script>
@endpush
