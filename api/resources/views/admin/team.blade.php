@extends('admin.layout')
@section('title', 'Admin team')
@section('content')
<p class="lead">Admins sign in at this site with a work email (&#64;{{ config('footballpredict.admin_email_domain') }}) and a two-step code. Member accounts can't reach it.</p>
@if (session('invite_link'))
  <div class="card pad" style="margin-top:14px"><h2>Invite link</h2><p class="lead">Send this to the new admin (WhatsApp or email). It works once and expires in 48 hours.</p>
    <input class="i mono" style="width:100%" readonly value="{{ session('invite_link') }}" onclick="this.select()"></div>
@endif
<div class="grid two">
  <section class="card scroll" aria-label="Admins">
    <table class="t">
      <thead><tr><th>Admin</th><th>Role</th><th>Two-step</th><th class="hide-m">Last sign-in</th><th></th></tr></thead>
      <tbody>
      @foreach ($admins as $a)
        <tr>
          <td><span class="m">{{ $a->name }}</span><span class="sub">{{ $a->email }}{{ $a->is_active ? '' : ' · can\'t sign in' }}</span></td>
          <td>
            <form method="post" action="{{ route('admin.team.role', $a) }}" class="row">@csrf
              <select class="i" name="role" style="min-height:34px" onchange="this.form.submit()" aria-label="Role for {{ $a->name }}">@foreach (\App\Models\User::ROLES as $k => $l)<option value="{{ $k }}" @selected($a->role === $k)>{{ $l }}</option>@endforeach</select>
            </form>
          </td>
          <td>{!! $a->hasTwoStep() ? '<span class="st good">On</span>' : '<span class="st warn">Not set up</span>' !!}</td>
          <td class="hide-m">{{ $a->last_login_at ? lagos($a->last_login_at, 'j M H:i') : 'Never' }}</td>
          <td class="row">
            @if ($a->id !== $me->id)
              <form method="post" action="{{ route('admin.team.toggle', $a) }}" class="inline">@csrf<button class="btn small {{ $a->is_active ? 'danger' : 'line' }}" type="submit">{{ $a->is_active ? 'Turn off' : 'Turn on' }}</button></form>
              @if ($a->hasTwoStep())<form method="post" action="{{ route('admin.team.reset', $a) }}" class="inline" onsubmit="return confirm('Reset two-step sign-in for {{ $a->name }}? They will scan a new code at their next sign-in.')">@csrf<button class="btn small line" type="submit">Reset two-step</button></form>@endif
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </section>
  <section class="card pad" aria-labelledby="inv-h">
    <h2 id="inv-h">Invite an admin</h2>
    <form method="post" action="{{ route('admin.team.invite') }}">
      @csrf
      <label class="f"><span>Work email</span><input class="i" type="email" name="email" value="{{ old('email') }}" placeholder="name@{{ config('footballpredict.admin_email_domain') }}" required></label>
      <label class="f"><span>Role</span><select class="i" name="role">@foreach (\App\Models\User::ROLES as $k => $l)<option value="{{ $k }}" @selected($k === 'analyst')>{{ $l }}</option>@endforeach</select></label>
      <button class="btn" type="submit" style="margin-top:14px">Make invite link</button>
    </form>
    @if ($invites->count())
      <h2 style="margin-top:18px">Open invites</h2>
      @foreach ($invites as $i)<div class="log"><span class="txt">{{ $i->email }} · {{ \App\Models\User::ROLES[$i->role] ?? $i->role }}</span><span class="when">expires {{ lagos($i->expires_at, 'j M H:i') }}</span></div>@endforeach
    @endif
  </section>
</div>
<section class="card scroll" style="margin-top:14px" aria-labelledby="perm-h">
  <div class="pad" style="padding-bottom:0"><h2 id="perm-h">What each role can do</h2></div>
  <table class="t perm">
    <thead><tr><th>Permission</th>@foreach (\App\Models\User::ROLES as $l)<th>{{ $l }}</th>@endforeach</tr></thead>
    <tbody>
      @foreach (\App\Models\User::PERMISSIONS as $p)
        <tr><td>{{ $p['label'] }}</td>@foreach (array_keys(\App\Models\User::ROLES) as $r)<td>{!! in_array($r, $p['roles']) ? '<span class="yes" aria-label="Yes">✓</span>' : '<span class="no" aria-label="No">–</span>' !!}</td>@endforeach</tr>
      @endforeach
    </tbody>
  </table>
</section>
<section class="card pad" style="margin-top:14px" aria-labelledby="log-h">
  <h2 id="log-h">Sign-ins</h2>
  @foreach ($logins as $l)
    <div class="log"><span class="who">{{ $l->email }}</span><span class="txt">{!! $l->success ? '<span class="st good">OK</span>' : '<span class="st bad">Failed</span>' !!} {{ $l->reason }} · {{ $l->ip }} · {{ \Illuminate\Support\Str::limit($l->user_agent, 60) }}</span><span class="when">{{ lagos($l->created_at, 'j M H:i') }}</span></div>
  @endforeach
</section>
@endsection
