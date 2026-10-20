<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="google" content="notranslate">
  <title>Play N Chill | Lupa Password</title>

  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('adminLTE/plugins/fontawesome-free/css/all.min.css') }}">

  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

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
      top: 0; left: 0;
      width: 100%; height: 100%;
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
      padding: 36px 40px;
      width: 100%;
      max-width: 460px;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
      animation: slideUp 0.5s ease forwards;
    }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(30px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    @media (prefers-reduced-motion: reduce) { .login-box { animation: none; } }
    @media (max-width: 480px) { .login-box { padding: 28px 22px; border-radius: 20px; } }

    /* LOGO: gambar diperbesar lalu area transparannya dipotong.
       Atur height / max-width kalau perlu (sama seperti halaman login). */
    .login-logo {
      display: flex;
      align-items: center;
      justify-content: center;
      height: 190px;
      margin-bottom: 12px;
      overflow: hidden;
    }

    .login-logo img { flex-shrink: 0; width: 130%; max-width: 380px; height: auto; }

    @media (max-width: 480px) { .login-logo { height: 170px; } }

    .desc {
      text-align: center;
      color: #666;
      font-size: 0.92rem;
      line-height: 1.6;
      margin-bottom: 26px;
    }

    .field-label {
      display: flex;
      align-items: center;
      gap: 10px;
      color: #3a1fa8;
      font-weight: 700;
      font-size: 1.05rem;
      margin-bottom: 8px;
    }

    .field-label i { width: 20px; text-align: center; font-size: 1.15rem; color: #3a1fa8; }

    .input-group { margin-bottom: 20px; }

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

    .input-group input:focus { border-color: #3a1fa8; box-shadow: 0 0 0 3px rgba(58, 31, 168, 0.14); }
    .input-group input.is-invalid { border-color: #e63946; }
    .input-group input.is-invalid:focus { box-shadow: 0 0 0 3px rgba(230, 57, 70, 0.15); }

    .input-group input:-webkit-autofill,
    .input-group input:-webkit-autofill:focus {
      -webkit-box-shadow: 0 0 0 1000px #ffffff inset;
      -webkit-text-fill-color: #333;
    }

    .error-msg { color: #e63946; font-size: 0.85rem; font-weight: 700; margin-top: 6px; }

    .alert-error {
      background: #fff0f0;
      border: 1px solid #e63946;
      border-radius: 12px;
      padding: 12px 16px;
      margin-bottom: 20px;
      color: #e63946;
      font-size: 0.9rem;
    }

    .alert-success {
      background: #f0fff4;
      border: 1px solid #38a169;
      border-radius: 12px;
      padding: 12px 16px;
      margin-bottom: 20px;
      color: #2f855a;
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
    .btn-login:focus-visible { outline: 3px solid rgba(124, 77, 255, 0.45); outline-offset: 2px; }

    .back-link { text-align: center; font-size: 0.95rem; color: #666; margin-top: 24px; }
    .back-link a { color: #7c4dff; font-weight: 700; text-decoration: none; }
    .back-link a:hover { text-decoration: underline; }
  </style>
</head>
<body>

<div class="bg-pattern"></div>

<div class="login-box">

  <div class="login-logo">
    <img src="{{ asset('assets/logo.png') }}" alt="Play N Chill">
  </div>

  <p class="desc">Masukkan email kamu dan kami akan mengirimkan link untuk reset password.</p>

  {{-- Pesan sukses --}}
  @if (session('success'))
    <div class="alert-success">{{ session('success') }}</div>
  @endif

  {{-- Banner hanya untuk error di luar field email (hindari pesan dobel) --}}
  @if ($errors->any() && !$errors->has('email'))
    <div class="alert-error">{{ $errors->first() }}</div>
  @endif

  <form action="{{ route('password.email') }}" method="post">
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

    <button type="submit" class="btn-login">KIRIM LINK</button>
  </form>

  <p class="back-link">
    <a href="{{ route('login') }}"><i class="fas fa-arrow-left"></i> Kembali ke Login</a>
  </p>

</div>

</body>
</html>