@extends('admin.auth.layout')
@section('title', 'Two-step check')
@section('content')
<h1>Two-step check</h1>
<p class="lead">Signing in as {{ $email }}</p>
<form method="post" action="{{ route('admin.code') }}" novalidate>
  @csrf
  @if ($backup)
    <input type="hidden" name="backup" value="1">
    <label class="f"><span>One of your backup codes</span>
      <input class="i mono" name="code" autocomplete="one-time-code" placeholder="XXXX-XXXX" required autofocus aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}">
    </label>
  @else
    <label class="f"><span>6-digit code from your authenticator app</span>
      <input class="i mono" name="code" autocomplete="one-time-code" inputmode="numeric" maxlength="6" placeholder="••••••" required autofocus aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}">
    </label>
  @endif
  <label class="check"><input type="checkbox" name="trust" value="1"> Trust this browser for 30 days</label>
  @error('code')<p class="err" role="alert">{{ $message }}</p>@enderror
  <button class="btn" type="submit">Verify and sign in</button>
</form>
@if ($backup)
  <a class="linkbtn" href="{{ route('admin.code') }}">Use my authenticator app instead</a>
@else
  <a class="linkbtn" href="{{ route('admin.code', ['backup' => 1]) }}">Lost your phone? Use a backup code</a>
@endif
<form method="post" action="{{ route('admin.logout') }}">@csrf<button class="linkbtn" type="submit">Sign in as someone else</button></form>
@endsection
