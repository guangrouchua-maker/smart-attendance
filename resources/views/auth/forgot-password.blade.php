<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Smart Attendance | Forgot Password</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
</head>
<body class="login-page">
  <main class="login-layout">
    <section class="login-intro" aria-labelledby="intro-heading">
      <a class="brand brand-light" href="{{ route('login') }}"><span class="brand-mark">SA</span>Smart Attendance</a>
      <div class="intro-copy"><p class="eyebrow eyebrow-light">SECURE ATTENDANCE MANAGEMENT</p><h1 id="intro-heading">Attendance you can trust.</h1><p>Record attendance quickly and securely with dynamic QR code and location verification.</p></div>
      <ul class="intro-points"><li>Dynamic QR code verification</li><li>Location-aware attendance</li><li>Clear attendance records</li></ul>
    </section>
    <section class="login-form-area" aria-labelledby="reset-heading">
      <div class="mobile-brand"><a class="brand" href="{{ route('login') }}"><span class="brand-mark">SA</span>Smart Attendance</a></div>

      @if (session('reset_sent'))
        <div class="login-card reset-confirm">
          <span class="reset-confirm-icon" aria-hidden="true">✓</span>
          <h2 id="reset-heading">Check your inbox</h2>
          <p>If an account matches that ID, we've sent password reset instructions to the email address on file. The link is valid for {{ config('auth.passwords.users.expire') }} minutes.</p>
          <p class="reset-small">Didn't get it? Check your spam folder, or wait a minute and try again.</p>
          @if (session('debug_reset_url'))
            <p class="reset-debug">Testing (APP_DEBUG only): <a href="{{ session('debug_reset_url') }}">open the reset link</a> — the email itself is in storage/logs/laravel.log.</p>
          @endif
          <a class="primary-button" href="{{ route('login') }}">Back to sign in</a>
        </div>
      @else
        <form class="login-card" method="POST" action="{{ route('password.email') }}">
          @csrf
          <p class="eyebrow">RESET PASSWORD</p>
          <h2 id="reset-heading">Forgot your password?</h2>
          <p class="form-intro">Enter your Student ID or Staff ID and we'll email password reset instructions to the address on file.</p>

          @if ($errors->any())
            <p class="form-error" role="alert">{{ $errors->first() }}</p>
          @endif

          <label for="reset-login">Student ID / Staff ID</label>
          <input id="reset-login" name="login" type="text" value="{{ old('login') }}" placeholder="Enter your ID" autocomplete="username" required autofocus>
          <button class="primary-button reset-submit" type="submit">Send reset link <span aria-hidden="true">→</span></button>
          <p class="support-text">Remembered your password? <a href="{{ route('login') }}">Back to sign in</a></p>
        </form>
      @endif
    </section>
  </main>
  <script src="{{ asset('js/ui.js') }}"></script>
  
</body>
</html>
