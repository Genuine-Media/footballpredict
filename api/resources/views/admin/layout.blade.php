@php
  // Sidebar: same sections and badge style as admin.betgenuine.com.
  $sections = [
    'CMS' => [
      ['admin.dashboard', 'Overview', 'OV', 'dashboard', 0],
    ],
    'Core' => [
      ['admin.homepage', 'Homepage', 'H', 'tips', 0],
      ['admin.predictions', 'Predictions', 'P', 'tips', 0],
      ['admin.game12', 'Game 1–2 Manual', '1–2', 'tips', $pending12 ?? 0],
      ['admin.tipsboard', 'Tips Dashboard', 'TD', 'tips', 0],
      ['admin.slips', 'Slips & Codes', 'SC', 'tips', 0],
      ['admin.grading', 'Grading', 'GR', 'tips', $decide ?? 0],
    ],
    'Content' => [
      ['admin.blog', 'Blog', 'BL', 'blog', 0],
      ['admin.seo', 'SEO', 'SEO', 'content', 0],
      ['admin.contact', 'Contact links', 'WA', 'content', 0],
    ],
    'Setup' => [
      ['admin.leagues', 'Leagues', 'LG', 'settings', 0],
      ['admin.settings', 'Settings', 'ST', 'settings', 0],
    ],
    'Administration' => [
      ['admin.profile', 'My Profile', 'ME', 'dashboard', 0],
      ['admin.admins', 'Admin Management', 'AM', 'team', 0],
      ['admin.audit', 'Audit Logs', 'AL', 'team', 0],
    ],
  ];
  $current = (string) request()->route()?->getName();
  $isOn = fn ($r) => $current === $r || str_starts_with($current, $r.'.');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · FootballPredict Admin CMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="{{ asset('admin.css') }}?v=3">
<script>try { if (localStorage.getItem('fpSide') === 'collapsed') document.documentElement.classList.add('side-collapsed') } catch (e) {}</script>
</head>
<body>
<div class="shell" id="shell">
  <aside class="side" aria-label="Admin menu">
    <div class="side-top">
      <a class="logo" href="{{ route('admin.dashboard') }}"><span class="lg">FP</span><span><b>FootballPredict</b><small>Admin</small></span></a>
      <button class="collapse" type="button" id="collapse" aria-label="Collapse admin sidebar" title="Collapse sidebar"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
    </div>
    <nav>
      @foreach ($sections as $title => $items)
        @php $visible = array_filter($items, fn ($i) => $me->can_($i[3])); @endphp
        @if ($visible)
          <div class="sec">{{ $title }}</div>
          @foreach ($visible as [$route, $label, $badge, $perm, $count])
            <a class="item" href="{{ route($route) }}" title="{{ $label }}" @if ($isOn($route)) aria-current="page" @endif>
              <span class="bd" aria-hidden="true">{{ $badge }}</span><span class="lb">{{ $label }}</span>@if ($count)<em aria-label="{{ $count }} waiting">{{ $count }}</em>@endif
            </a>
          @endforeach
        @endif
      @endforeach
    </nav>
    <div class="side-bottom">
      <a class="item" href="{{ config('footballpredict.site_url') }}" target="_blank" rel="noopener" title="View site"><span class="bd" aria-hidden="true">↗</span><span class="lb">View site</span></a>
      <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="item" type="submit" title="Logout"><span class="bd" aria-hidden="true">↪</span><span class="lb">Logout</span></button></form>
    </div>
  </aside>
  <div class="main-wrap" style="flex:1;min-width:0">
    <div class="topbar"><button type="button" id="menu" aria-label="Open menu">☰</button><b>FootballPredict Admin</b></div>
    <main class="main">
      <header class="ph">
        <div>
          <p class="eyebrow @yield('eyebrow-class')">@yield('eyebrow', 'FootballPredict CMS')</p>
          <h1>@yield('title')</h1>
          @hasSection('desc')<p class="desc">@yield('desc')</p>@endif
        </div>
        <div class="ph-aside">
          @hasSection('aside')
            @yield('aside')
          @else
            <div class="who-card"><b>{{ $me->name }}</b><span>{{ $me->roleName() }}</span></div>
          @endif
        </div>
      </header>
      @if (session('toast'))<p class="toast" role="status">{{ session('toast') }}</p>@endif
      @if (session('error'))<p class="toast err" role="alert">{{ session('error') }}</p>@endif
      @if ($errors->any())<p class="toast err" role="alert">{{ $errors->first() }}</p>@endif
      @yield('content')
    </main>
  </div>
</div>
<script>
(function () {
  var shell = document.getElementById('shell')
  if (document.documentElement.classList.contains('side-collapsed')) shell.classList.add('collapsed')
  document.getElementById('collapse').addEventListener('click', function () {
    shell.classList.toggle('collapsed')
    try { localStorage.setItem('fpSide', shell.classList.contains('collapsed') ? 'collapsed' : 'open') } catch (e) {}
  })
  document.getElementById('menu').addEventListener('click', function () { shell.classList.toggle('open') })
})()
</script>
@stack('scripts')
</body>
</html>
