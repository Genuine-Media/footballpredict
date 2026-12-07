@extends('admin.layout')
@section('title', 'My account')
@section('content')
<div class="grid two">
  <section class="card pad">
    <h2>{{ $me->name }}</h2>
    <p class="lead">{{ $me->email }} · {{ $me->roleName() }} · two-step sign-in on · {{ count($me->backup_codes ?? []) }} backup codes left</p>
    <h2 style="margin-top:18px">Change password</h2>
    <form method="post" action="{{ route('admin.account.password') }}">
      @csrf
      <label class="f"><span>Current password</span><input class="i" type="password" name="current" autocomplete="current-password" required></label>
      <label class="f"><span>New password (10 characters or more)</span><input class="i" type="password" name="password" autocomplete="new-password" required></label>
      <label class="f"><span>New password again</span><input class="i" type="password" name="password_confirmation" autocomplete="new-password" required></label>
      <button class="btn" type="submit" style="margin-top:14px">Change password</button>
    </form>
  </section>
  <section class="card pad">
    <h2>Backup codes</h2>
    <p class="lead">Make new codes if you've used most of them or lost the list. Your old codes stop working.</p>
    <form method="post" action="{{ route('admin.account.codes') }}">@csrf<button class="btn line" type="submit">Make new backup codes</button></form>
    <h2 style="margin-top:18px">Trusted browsers</h2>
    @forelse ($devices as $d)
      <div class="log"><span class="txt">{{ \Illuminate\Support\Str::limit($d->user_agent, 70) }}</span><span class="when">until {{ lagos($d->expires_at, 'j M') }}</span></div>
    @empty
      <p class="ok-line">None. Every sign-in asks for a code.</p>
    @endforelse
    @if ($devices->count())<form method="post" action="{{ route('admin.account.browsers') }}" style="margin-top:10px">@csrf<button class="btn small danger" type="submit">Forget all browsers</button></form>@endif
  </section>
</div>
@endsection
