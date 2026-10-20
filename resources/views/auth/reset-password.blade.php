<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="google" content="notranslate">
  <title>Play N Chill | Reset Password</title>

  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('adminLTE/plugins/fontawesome-free/css/all.min.css') }}">
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v=1">
</head>
<body>

<div class="bg-pattern"></div>

<div class="auth-card">

  <div class="auth-logo">
    <img src="{{ asset('images/logo.png') }}" alt="Play N Chill">
  </div>

  <p class="auth-desc">Masukkan password baru kamu.</p>

  {{-- Error umum (di luar field form, misalnya token tidak valid) --}}
  @php $generalErrors = collect($errors->getMessages())->except(['email', 'password'])->flatten(); @endphp
  @if ($generalErrors->isNotEmpty())
    <div class="alert alert-error">{{ $generalErrors->first() }}</div>
  @endif

  <form action="{{ route('password.update') }}" method="post">
    @csrf

    <input type="hidden" name="token" value="{{ $token }}">

    <div class="input-group">
      <div class="field-label">
        <i class="fas fa-envelope"></i>
        <span>Email</span>
      </div>
      <input
        type="email"
        name="email"
        value="{{ old('email', $email ?? '') }}"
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
        <span>Password Baru</span>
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

    <div class="input-group">
      <div class="field-label">
        <i class="fas fa-lock"></i>
        <span>Konfirmasi Password</span>
      </div>
      <input
        type="password"
        name="password_confirmation"
        autocomplete="new-password"
        required
      >
    </div>

    <button type="submit" class="btn btn-primary">RESET PASSWORD</button>
  </form>

  <p class="auth-footer">
    <a href="{{ route('login') }}"><i class="fas fa-arrow-left"></i> Kembali ke Login</a>
  </p>

</div>

</body>
</html>