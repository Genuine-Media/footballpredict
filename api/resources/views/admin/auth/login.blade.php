<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin Login · FootballPredict Admin CMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="{{ asset('admin.css') }}?v=3">
</head>
<body>
<div class="auth">
  <div class="auth-box">
    <div class="auth-logo">Football<span>Predict</span></div>
    <main class="auth-card">
      <h1>Admin Login</h1>
      <p class="desc">Sign in to manage homepage predictions, tips and booking codes.</p>
      <form method="post" action="{{ route('admin.login') }}">
        @csrf
        <label class="field"><span>Email</span>
          <input class="in" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </label>
        <label class="field"><span>Password</span>
          <input class="in" type="password" name="password" autocomplete="current-password" required>
        </label>
        @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
        <button class="btn yellow" type="submit">Login</button>
      </form>
    </main>
    <p class="auth-foot">For FootballPredict staff only. Every sign-in is logged with its IP address and device.<br><a href="{{ config('footballpredict.site_url') }}">Back to footballpredict.com</a></p>
  </div>
</div>
</body>
</html>
