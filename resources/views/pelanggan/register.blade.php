<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="google" content="notranslate">
  <title>Play N Chill | Daftar</title>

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
      margin-bottom: 24px;
      overflow: hidden;
    }

    .login-logo img { flex-shrink: 0; width: 130%; max-width: 380px; height: auto; }

    @media (max-width: 480px) { .login-logo { height: 170px; margin-bottom: 20px; } }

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

    .register-link { text-align: center; font-size: 0.95rem; color: #666; margin-top: 24px; }
    .register-link a { color: #7c4dff; font-weight: 700; text-decoration: none; }
    .register-link a:hover { text-decoration: underline; }
  </style>
</head>
<body>

<div class="bg-pattern"></div>

<div class="login-box">

  <div class="login-logo">
    <img src="{{ asset('assets/logo.png') }}" alt="Play N Chill">
  </div>

  {{-- Banner hanya untuk error di luar field form (hindari pesan dobel) --}}
  @if ($errors->any() && !$errors->has('nama_pengguna') && !$errors->has('email') && !$errors->has('no_hp') && !$errors->has('password'))
    <div class="alert-error">{{ $errors->first() }}</div>
  @endif

  <form action="{{ route('register.post') }}" method="POST">
    @csrf

    <div class="input-group">
      <div class="field-label">
        <i class="fas fa-user"></i>
        <span>Username</span>
      </div>
      <input
        type="text"
        name="nama_pengguna"
        value="{{ old('nama_pengguna') }}"
        class="{{ $errors->has('nama_pengguna') ? 'is-invalid' : '' }}"
        autocomplete="username"
        required
      >
      @error('nama_pengguna')
        <div class="error-msg">{{ $message }}</div>
      @enderror
    </div>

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
        <i class="fas fa-phone"></i>
        <span>Nomor Telepon</span>
      </div>
      <input
        type="tel"
        name="no_hp"
        value="{{ old('no_hp') }}"
        class="{{ $errors->has('no_hp') ? 'is-invalid' : '' }}"
        inputmode="numeric"
        autocomplete="tel"
        required
      >
      @error('no_hp')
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
        autocomplete="new-password"
        required
      >
      @error('password')
        <div class="error-msg">{{ $message }}</div>
      @enderror
    </div>

    <button type="submit" class="btn-login">DAFTAR</button>
  </form>

  <p class="register-link">
    Sudah punya akun? <a href="{{ route('login') }}">Login</a>
  </p>

</div>

</body>
</html>