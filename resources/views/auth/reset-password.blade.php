<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Smart Attendance | Reset Password</title>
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

      <form class="login-card" method="POST" action="{{ route('password.update') }}" id="reset-password-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="email" value="{{ $email }}">

        <p class="eyebrow">RESET PASSWORD</p>
        <h2 id="reset-heading">Choose a new password</h2>
        <p class="form-intro">
          @if ($idNumber)
            For account <strong>{{ $idNumber }}</strong> ({{ $maskedEmail }}).
          @endif
          You'll be signed out on every device, then you can sign in with the new password.
        </p>

        @if ($errors->any())
          <p class="form-error" role="alert">{{ $errors->first() }}
            @if (str_contains($errors->first(), 'expired'))<br><a href="{{ route('password.request') }}">Request a new link →</a>@endif
          </p>
        @endif

        <label for="new-password">New password</label>
        <div class="password-input">
          <input id="new-password" name="password" type="password" autocomplete="new-password" required>
          <button class="password-toggle" type="button" aria-label="Show password" data-toggle-target="new-password">Show</button>
        </div>

        <label for="confirm-password" class="reset-label-gap">Confirm new password</label>
        <div class="password-input">
          <input id="confirm-password" name="password_confirmation" type="password" autocomplete="new-password" required>
          <button class="password-toggle" type="button" aria-label="Show password" data-toggle-target="confirm-password">Show</button>
        </div>

        <ul class="password-checklist" id="password-checklist" aria-live="polite">
          <li data-rule="length">At least 8 characters</li>
          <li data-rule="upper">One uppercase letter</li>
          <li data-rule="lower">One lowercase letter</li>
          <li data-rule="number">One number</li>
          <li data-rule="symbol">One symbol (e.g. ! @ # $)</li>
          <li data-rule="match">Both passwords match</li>
        </ul>

        <button class="primary-button reset-submit" type="submit">Reset password <span aria-hidden="true">→</span></button>
        <p class="support-text"><a href="{{ route('login') }}">Back to sign in</a></p>
      </form>
    </section>
  </main>
  <script src="{{ asset('js/ui.js') }}"></script>
  <script src="{{ asset('js/reset-password.js') }}?v={{ filemtime(public_path('js/reset-password.js')) }}"></script>
</body>
</html>
