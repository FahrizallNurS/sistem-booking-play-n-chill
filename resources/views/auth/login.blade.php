<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="google" content="notranslate">
  <title>Play N Chill | Login</title>

  <!-- Google Font -->
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700&display=swap">
  <!-- Font Awesome -->
  <link rel="stylesheet" href="{{ asset('adminLTE/plugins/fontawesome-free/css/all.min.css') }}">

  <style>
    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      min-height: 100vh;
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      background-color: #3a1fa8;
      font-family: 'Nunito', sans-serif;
      overflow-x: hidden;
    }

    .bg-pattern {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background-image: url('{{ asset("images/bg-segitiga.png") }}');
      background-repeat: no-repeat;
      background-size: cover;
      background-position: center;
      z-index: -1;
      pointer-events: none;
    }

    .login-box {
      position: relative;
      z-index: 1;
      background: #ffffff;
      border-radius: 24px;
      padding: 36px 40px 36px;
      width: 100%;
      max-width: 460px;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
      animation: slideUp 0.5s ease forwards;
    }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(30px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    @media (prefers-reduced-motion: reduce) {
      .login-box { animation: none; }
    }

    @media (max-width: 480px) {
      .login-box { padding: 28px 22px 28px; border-radius: 20px; }
    }

    /* ---------- LOGO ----------
       File logo.png punya area transparan yang lebar di sekelilingnya,
       jadi logo tampak kecil dan jaraknya renggang.
       Trik di bawah memperbesar gambar lalu memotong area kosongnya.
       - height   : tinggi area logo (kecilkan kalau masih renggang)
       - width/max-width pada img : ukuran logo (besarkan kalau kurang besar)
       Kalau PNG sudah di-trim, hapus overflow & height, pakai max-width: 260px saja. */
    .login-logo {
      display: flex;
      align-items: center;
      justify-content: center;
      height: 190px;
      margin-bottom: 24px;
      overflow: hidden;
    }

    .login-logo img {
      flex-shrink: 0;
      width: 130%;
      max-width: 380px;
      height: auto;
    }

    @media (max-width: 480px) {
      .login-logo { height: 170px; margin-bottom: 20px; }
    }

    /* ---------- FORM ---------- */
    .field-label {
      display: flex;
      align-items: center;
      gap: 10px;
      color: #3a1fa8;
      font-weight: 700;
      font-size: 1.05rem;
      margin-bottom: 8px;
    }

    .field-label i {
      width: 20px;
      text-align: center;
      font-size: 1.15rem;
      color: #3a1fa8;
    }

    .input-group {
      margin-bottom: 20px;
    }

    .input-group input {
      display: block;
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #7c4dff;
      border-radius: 12px;
      font-size: 1rem;
      font-family: 'Nunito', sans-serif;
      outline: none;
      transition: border-color 0.2s, box-shadow 0.2s;
      color: #333;
      background: #ffffff;
    }

    .input-group input:focus {
      border-color: #3a1fa8;
      box-shadow: 0 0 0 3px rgba(58, 31, 168, 0.14);
    }

    .input-group input.is-invalid {
      border-color: #e63946;
    }

    .input-group input.is-invalid:focus {
      box-shadow: 0 0 0 3px rgba(230, 57, 70, 0.15);
    }

    /* Warna biru muda bawaan autofill Chrome diganti putih */
    .input-group input:-webkit-autofill,
    .input-group input:-webkit-autofill:focus {
      -webkit-box-shadow: 0 0 0 1000px #ffffff inset;
      -webkit-text-fill-color: #333;
    }

    .error-msg {
      color: #e63946;
      font-size: 0.85rem;
      font-weight: 700;
      margin-top: 6px;
    }

    .alert-error {
      background: #fff0f0;
      border: 1px solid #e63946;
      border-radius: 12px;
      padding: 12px 16px;
      margin-bottom: 20px;
      color: #e63946;
      font-size: 0.9rem;
    }

    .btn-login {
      display: block;
      width: 100%;
      padding: 16px;
      background: #7c4dff;
      color: white;
      border: none;
      border-radius: 12px;
      font-size: 1.2rem;
      font-family: 'Fredoka One', cursive;
      letter-spacing: 2px;
      cursor: pointer;
      transition: background 0.2s, transform 0.1s;
      margin-top: 8px;
    }

    .btn-login:hover { background: #3a1fa8; }
    .btn-login:active { transform: scale(0.98); }

    .btn-login:focus-visible,
    .btn-google:focus-visible {
      outline: 3px solid rgba(124, 77, 255, 0.45);
      outline-offset: 2px;
    }

    .forgot-link {
      text-align: right;
      margin: 14px 0 22px;
      font-size: 0.9rem;
    }

    .forgot-link a {
      color: #7c4dff;
      font-weight: 700;
      text-decoration: none;
    }

    .forgot-link a:hover { text-decoration: underline; }

    .divider {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 20px;
      color: #aaa;
      font-size: 0.9rem;
    }

    .divider::before,
    .divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: #e0e0e0;
    }

    .btn-google {
      width: 100%;
      padding: 14px;
      background: #ffffff;
      border: 2px solid #e0e0e0;
      border-radius: 12px;
      font-size: 1rem;
      font-family: 'Nunito', sans-serif;
      font-weight: 700;
      color: #444;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      transition: border-color 0.2s, box-shadow 0.2s;
      text-decoration: none;
    }

    .btn-google:hover {
      border-color: #aaa;
      box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    }

    .google-icon { width: 22px; height: 22px; }

    .register-link {
      text-align: center;
      font-size: 0.95rem;
      color: #666;
      margin-top: 24px;
    }

    .register-link a {
      color: #7c4dff;
      font-weight: 700;
      text-decoration: none;
    }

    .register-link a:hover { text-decoration: underline; }
  </style>
</head>
<body>

<div class="bg-pattern"></div>

<div class="login-box">

  <div class="login-logo">
    <img src="{{ asset('assets/logo.png') }}" alt="Play N Chill">
  </div>

  {{-- Banner hanya untuk error di luar field email/password (hindari pesan dobel) --}}
  @if ($errors->any() && !$errors->has('email') && !$errors->has('password'))
    <div class="alert-error">{{ $errors->first() }}</div>
  @endif

  <form action="{{ route('login.post') }}" method="post">
    @csrf

    <div class="input-group">
      <div class="field-label">
        <i class="fas fa-envelope"></i>
        <span>Email</span>
      </div>
      <input
        type="email"
        name="email"
        value="{{ old('email') }}"
        class="{{ $errors->has('email') ? 'is-invalid' : '' }}"
        autocomplete="email"
        required
      >
      @error('email')
        <div class="error-msg">{{ $message }}</div>
      @enderror
    </div>

    <div class="input-group">
      <div class="field-label">
        <i class="fas fa-lock"></i>
        <span>Password</span>
      </div>
      <input
        type="password"
        name="password"
        class="{{ $errors->has('password') ? 'is-invalid' : '' }}"
        autocomplete="current-password"
        required
      >
      @error('password')
        <div class="error-msg">{{ $message }}</div>
      @enderror
    </div>

    <button type="submit" class="btn-login">LOGIN</button>

    <div class="forgot-link">
      <a href="{{ route('password.request') }}">Lupa password?</a>
    </div>
  </form>

  <div class="divider">atau</div>

  {{-- Tombol Google pakai route('login.google') --}}
  <a href="{{ route('login.google') }}" class="btn-google">
    <svg class="google-icon" viewBox="0 0 48 48" aria-hidden="true">
      <path fill="#EA4335" d="M24 9.5c3.1 0 5.8 1.1 8 2.9l6-6C34.5 3.1 29.6 1 24 1 14.8 1 7 6.7 3.7 14.7l7 5.4C12.4 13.6 17.7 9.5 24 9.5z"/>
      <path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 3-2.3 5.5-4.8 7.2l7.4 5.7c4.3-4 6.8-9.9 6.8-16.9z"/>
      <path fill="#FBBC05" d="M10.7 28.4A14.6 14.6 0 0 1 9.5 24c0-1.5.2-3 .6-4.4l-7-5.4A23.9 23.9 0 0 0 .5 24c0 3.9.9 7.5 2.6 10.8l7.6-6.4z"/>
      <path fill="#34A853" d="M24 46.5c5.6 0 10.3-1.8 13.7-5l-7.4-5.7c-1.9 1.3-4.4 2-6.3 2-6.3 0-11.6-4.2-13.5-9.9l-7.6 6.4C7.2 41 15 46.5 24 46.5z"/>
    </svg>
    Masuk dengan Google
  </a>

  <p class="register-link">
    Belum punya akun? <a href="{{ route('register') }}">Daftar</a>
  </p>

</div>

</body>
</html>