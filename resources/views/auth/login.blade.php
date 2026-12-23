<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Smart Attendance sign in">
  <title>Smart Attendance | Sign in</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
</head>
<body class="login-page">
  <main class="login-layout">
    <section class="login-intro" aria-labelledby="intro-heading">
      <a class="brand brand-light" href="{{ route('login') }}"><span class="brand-mark">SA</span>Smart Attendance</a>
      <div class="intro-copy"><p class="eyebrow eyebrow-light">SECURE ATTENDANCE MANAGEMENT</p><h1 id="intro-heading">Attendance you can trust.</h1><p>Record attendance quickly and securely with dynamic QR code and location verification.</p></div>
      <ul class="intro-points"><li>Dynamic QR code verification</li><li>Location-aware attendance</li><li>Clear attendance records</li></ul>
    </section>
    <section class="login-form-area" aria-labelledby="login-heading">
      <div class="mobile-brand"><a class="brand" href="{{ route('login') }}"><span class="brand-mark">SA</span>Smart Attendance</a></div>

      <form class="login-card" method="POST" action="{{ route('login.attempt') }}">
        @csrf
        <p class="eyebrow">WELCOME BACK</p>
        <h2 id="login-heading">Sign in to continue</h2>
        <p class="form-intro">Access your attendance management system.</p>

        @if (session('status'))
          <p class="form-status" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
          <p class="form-error" role="alert">{{ $errors->first() }}</p>
        @endif

        <label for="id_number">Student ID / Staff ID</label>
        <input id="id_number" name="id_number" type="text" value="{{ old('id_number') }}" placeholder="Enter your ID" autocomplete="username" required autofocus>

        <div class="password-label"><label for="password">Password</label><a href="{{ route('password.request') }}">Forgot password?</a></div>
        <div class="password-input">
          <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
          <button class="password-toggle" type="button" aria-label="Show password" data-password-toggle>Show</button>
        </div>

        <p class="security-note">For security, you are signed out automatically when you close the browser or after {{ config('session.lifetime') }} minutes of inactivity.</p>

        <button class="primary-button" type="submit">Sign in <span aria-hidden="true">→</span></button>
        <p class="support-text">Need help accessing your account? Use “Forgot password?”, or contact your university's IT Service Desk.</p>
      </form>
    </section>
  </main>
  <script src="{{ asset('js/ui.js') }}"></script>
</body>
</html>
