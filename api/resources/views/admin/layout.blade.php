@php
  $nav = [
    ['admin.dashboard', 'Dashboard', 'M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z', 'dashboard', 0],
    ['admin.tips', 'Tips', 'M4 5h16v15H4zM4 10h16M9 3v4M15 3v4', 'tips', 0],
    ['admin.slips', 'Slips & codes', 'M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4zM10 6v12', 'tips', 0],
    ['admin.grading', 'Grading', 'M9 6h11M9 12h11M9 18h11M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2', 'tips', $decide ?? 0],
    ['admin.team', 'Admin team', 'M12 3l8 3v6c0 5-3.5 8-8 9c-4.5-1-8-4-8-9V6z', 'team', 0],
    ['admin.settings', 'Settings', 'M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1M15 4v4M9 10v4M17 16v4', 'settings', 0],
    ['admin.activity', 'Activity log', 'M12 8v4l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z', 'dashboard', 0],
  ];
  $current = request()->route()?->getName();
@endphp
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
<div class="shell">
  <nav class="side" aria-label="Admin">
    <div class="brand">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#FFE57B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7.5l4.3 3.1-1.6 5h-5.4l-1.6-5z"/></svg>
      <b>Football<span>Predict</span></b><i>Admin</i>
    </div>
    <div class="nav">
      @foreach ($nav as [$route, $label, $icon, $perm, $badge])
        @if ($me->can_($perm))
          <a href="{{ route($route) }}" @if (str_starts_with((string) $current, $route) && ($route !== 'admin.dashboard' || $current === 'admin.dashboard')) aria-current="page" @endif>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
            <span>{{ $label }}</span>@if ($badge)<em>{{ $badge }}</em>@endif
          </a>
        @endif
      @endforeach
    </div>
    <div class="side-foot">
      <a href="{{ config('footballpredict.site_url') }}" target="_blank" rel="noopener">View site ↗</a>
      <div class="me">
        <span class="av" aria-hidden="true">{{ $me->initials() }}</span>
        <span class="who"><a href="{{ route('admin.account') }}">{{ $me->name }}</a><span>{{ $me->roleName() }}</span></span>
        <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit" aria-label="Sign out" title="Sign out"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/></svg></button></form>
      </div>
    </div>
  </nav>
  <main class="page">
    <div class="head">
      <h1>@yield('title')</h1>
      <a class="pill-live" href="{{ config('footballpredict.site_url') }}" target="_blank" rel="noopener">Live site</a>
      <span class="today">{{ lagos(now(), 'l j F, H:i') }} WAT</span>
    </div>
    @if (session('toast'))<p class="toast" role="status">{{ session('toast') }}</p>@endif
    @if (session('error'))<p class="toast err" role="alert">{{ session('error') }}</p>@endif
    @if ($errors->any())<p class="toast err" role="alert">{{ $errors->first() }}</p>@endif
    @yield('content')
  </main>
</div>
</body>
</html>
