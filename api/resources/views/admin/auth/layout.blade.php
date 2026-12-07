<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · FootballPredict Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap">
<link rel="stylesheet" href="{{ asset('admin.css') }}?v=1">
</head>
<body>
<div class="auth">
  <div class="brand">
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#FFE57B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7.5l4.3 3.1-1.6 5h-5.4l-1.6-5z"/></svg>
    <b>Football<span>Predict</span></b><i>Admin</i>
  </div>
  <main class="box">@yield('content')</main>
  <p class="foot">For FootballPredict staff only. Member accounts can't sign in here. Every sign-in is logged with its IP address and device.<br><a href="{{ config('footballpredict.site_url') }}">Back to footballpredict.com</a></p>
</div>
@stack('scripts')
</body>
</html>
