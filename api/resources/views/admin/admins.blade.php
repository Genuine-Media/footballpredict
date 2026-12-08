@extends('admin.layout')
@section('eyebrow', 'Administration')
@section('title', 'Admin Management Centre')
@section('desc', 'Create administrators, set access levels, reset passwords and sign people out.')
@section('content')
@if ($t = session('temp'))
  <div class="toast" role="status"><b>Temporary password for {{ $t['name'] }} ({{ $t['email'] }})</b>
    <pre style="font-size:18px;font-weight:800;letter-spacing:.04em">{{ $t['password'] }}</pre>
    Shown once. Give it to them directly; they sign in at {{ request()->getSchemeAndHttpHost() }} and change it under My Profile.</div>
@endif
<div class="stats">
  <div class="stat"><div class="k">Administrators</div><div class="v">{{ $admins->where('is_active', true)->count() }}</div><div class="s">{{ $admins->where('is_active', false)->count() }} turned off</div></div>
  <div class="stat"><div class="k">Super Admins</div><div class="v">{{ $admins->where('is_active', true)->where('role', 'super_admin')->count() }}</div></div>
  <div class="stat"><div class="k">Editors &amp; analysts</div><div class="v">{{ $admins->where('is_active', true)->whereIn('role', ['editor', 'analyst'])->count() }}</div></div>
  <div class="stat"><div class="k">Support</div><div class="v">{{ $admins->where('is_active', true)->where('role', 'support')->count() }}</div></div>
</div>

<section class="card">
  <div class="card-h"><div><p class="eyebrow">Admin users</p><h2>Administrator accounts</h2></div></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>User</th><th>Role</th><th>Last login</th><th>Last activity</th><th>Status</th><th></th></tr></thead>
    <tbody>
      @foreach ($admins as $u)
        <tr>
          <td><b>{{ $u->name }}</b><span class="sub">{{ $u->email }}</span></td>
          <td><span class="pill {{ $u->role === 'super_admin' ? 'gold' : '' }}">{{ $u->roleName() }}</span></td>
          <td>{{ $u->last_login_at ? lagos($u->last_login_at, 'd/m/Y, H:i') : 'Never' }}</td>
          <td>{{ isset($lastActivity[$u->id]) ? lagos($lastActivity[$u->id], 'd/m/Y, H:i') : 'Never' }}</td>
          <td><span class="pill {{ $u->is_active ? 'green' : 'red' }}">{{ $u->is_active ? 'Active' : 'Off' }}</span></td>
          <td style="text-align:right">
            <details style="display:inline-block;text-align:left;position:relative">
              <summary class="btn ghost sm" style="list-style:none">Manage</summary>
              <div class="card" style="margin-top:8px;width:280px;padding:14px;box-shadow:0 12px 30px rgb(16 24 40 / .12)">
                <form method="post" action="{{ route('admin.admins.role', $u) }}" class="field">@csrf
                  <span>Role</span>
                  <span style="display:flex;gap:6px"><select class="sel sm" name="role">@foreach (\App\Models\User::ROLES as $k => $label)<option value="{{ $k }}" @selected($u->role === $k)>{{ $label }}</option>@endforeach</select><button class="btn primary sm" type="submit">Save</button></span>
                </form>
                @if ($u->id !== $me->id)
                  <div style="display:flex;flex-direction:column;gap:8px;margin-top:12px">
                    <form method="post" action="{{ route('admin.admins.password', $u) }}">@csrf<button class="btn ghost sm" style="width:100%" type="submit">Reset password</button></form>
                    <form method="post" action="{{ route('admin.admins.sessions', $u) }}">@csrf<button class="btn ghost sm" style="width:100%" type="submit">Sign out everywhere</button></form>
                    <form method="post" action="{{ route('admin.admins.toggle', $u) }}">@csrf<button class="btn {{ $u->is_active ? 'danger' : 'ghost' }} sm" style="width:100%" type="submit">{{ $u->is_active ? 'Turn off access' : 'Turn access back on' }}</button></form>
                  </div>
                @endif
              </div>
            </details>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table></div>
</section>

<div class="grid g2" style="margin-top:18px;align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">New administrator</p><h2>Create an account</h2><p>They get a temporary password to change at their first sign-in.</p></div></div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.admins') }}" class="stack">
        @csrf
        <label class="field"><span>Full name</span><input class="in" name="name" value="{{ old('name') }}" required maxlength="80"></label>
        <label class="field"><span>Email</span><input class="in" type="email" name="email" value="{{ old('email') }}" required placeholder="{{ 'name@'.config('footballpredict.admin_email_domain') }}"></label>
        <label class="field"><span>Access level</span><select class="sel" name="role">@foreach (\App\Models\User::ROLES as $k => $label)<option value="{{ $k }}" @selected(old('role', 'editor') === $k)>{{ $label }}</option>@endforeach</select></label>
        <div><button class="btn primary" type="submit">Create administrator</button></div>
      </form>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Access levels</p><h2>Who can do what</h2></div></div>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Permission</th>@foreach (\App\Models\User::ROLES as $label)<th style="text-align:center">{{ $label }}</th>@endforeach</tr></thead>
      <tbody>
        @foreach (\App\Models\User::PERMISSIONS as $perm)
          @continue(in_array($perm['label'], ['Review and publish previews', 'Write blog posts', 'See and help members', 'Suspend or delete members'], true))
          <tr><td>{{ $perm['label'] }}</td>@foreach (array_keys(\App\Models\User::ROLES) as $role)<td style="text-align:center">{!! in_array($role, $perm['roles'], true) ? '<span class="won">✓</span>' : '<span class="muted">–</span>' !!}</td>@endforeach</tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
</div>

<section class="card" style="margin-top:18px">
  <div class="card-h"><div><p class="eyebrow">Security</p><h2>Recent sign-ins</h2></div></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Time</th><th>Email</th><th>Result</th><th>IP address</th><th>Device</th></tr></thead>
    <tbody>
      @forelse ($logins as $l)
        <tr><td>{{ lagos($l->created_at, 'd/m/Y, H:i') }}</td><td>{{ $l->email }}</td><td><span class="pill {{ $l->success ? 'green' : 'red' }}">{{ $l->success ? 'Signed in' : 'Failed: '.$l->reason }}</span></td><td>{{ $l->ip }}</td><td class="muted" style="font-size:12px">{{ \Illuminate\Support\Str::limit($l->user_agent, 60) }}</td></tr>
      @empty
        <tr><td colspan="5"><div class="empty">No sign-ins yet.</div></td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>
@endsection
