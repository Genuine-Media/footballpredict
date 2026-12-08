@extends('admin.layout')
@section('eyebrow', 'Administration')
@section('title', 'My Profile')
@section('desc', 'Your administrator identity, password and recent sign-ins.')
@section('aside')<div class="who-card" style="background:var(--brand-soft);border-color:#F1DB8C"><span style="font-size:10px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--brand-ink)">Access level</span><b>{{ $me->roleName() }}</b></div>@endsection
@section('content')
<section class="card pad" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
  <span style="width:64px;height:64px;border-radius:16px;background:var(--navy2);color:var(--brand);display:grid;place-items:center;font-size:24px;font-weight:800">{{ $me->initials() }}</span>
  <div style="flex:1;min-width:200px"><h2 style="font-size:22px">{{ $me->name }}</h2><p class="muted" style="margin:2px 0 8px">{{ $me->email }}</p><span class="pill gold">{{ $me->roleName() }}</span> <span class="pill">Admin ID #{{ $me->id }}</span></div>
  <div class="grid g2" style="min-width:320px">
    <div class="fact"><span class="k">Last login</span><b>{{ lagos($me->last_login_at, 'd/m/Y, H:i') }}</b></div>
    <div class="fact"><span class="k">Last activity</span><b>{{ lagos($lastActivity, 'd/m/Y, H:i') }}</b></div>
  </div>
</section>
<div class="grid g2" style="margin-top:18px;align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Identity</p><h2>Profile information</h2></div></div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.profile') }}" class="stack">
        @csrf
        <label class="field"><span>Full name</span><input class="in" name="name" value="{{ old('name', $me->name) }}" required maxlength="80"></label>
        <label class="field"><span>Email</span><input class="in" value="{{ $me->email }}" disabled><small>A super admin can change sign-in emails.</small></label>
        <div><button class="btn primary" type="submit">Save profile</button></div>
      </form>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Security</p><h2>Change password</h2></div></div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.profile.password') }}" class="stack">
        @csrf
        <label class="field"><span>Current password</span><input class="in" type="password" name="current" autocomplete="current-password" required></label>
        <label class="field"><span>New password</span><input class="in" type="password" name="password" autocomplete="new-password" minlength="10" required><small>At least 10 characters.</small></label>
        <label class="field"><span>New password again</span><input class="in" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required></label>
        <div><button class="btn primary" type="submit">Change password</button></div>
      </form>
    </div>
  </section>
</div>
<section class="card" style="margin-top:18px">
  <div class="card-h"><div><p class="eyebrow">Sign-ins</p><h2>Your recent sign-ins</h2></div></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Time</th><th>Result</th><th>IP address</th><th>Device</th></tr></thead>
    <tbody>
      @forelse ($logins as $l)
        <tr><td>{{ lagos($l->created_at, 'd/m/Y, H:i') }}</td><td><span class="pill {{ $l->success ? 'green' : 'red' }}">{{ $l->success ? 'Signed in' : 'Failed' }}</span></td><td>{{ $l->ip }}</td><td class="muted" style="font-size:12px">{{ \Illuminate\Support\Str::limit($l->user_agent, 80) }}</td></tr>
      @empty
        <tr><td colspan="4"><div class="empty">No sign-ins yet.</div></td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>
@endsection
