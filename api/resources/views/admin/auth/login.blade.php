@extends('admin.auth.layout')
@section('title', 'Sign in')
@section('content')
<h1>Sign in to admin</h1>
<p class="lead">{{ request()->getHost() }}</p>
<form method="post" action="{{ route('admin.login') }}" novalidate>
  @csrf
  <label class="f"><span>Work email</span>
    <input class="i" type="email" name="email" value="{{ old('email') }}" autocomplete="username" placeholder="name@{{ config('footballpredict.admin_email_domain') }}" required aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" autofocus>
  </label>
  <label class="f"><span>Password</span>
    <input class="i" type="password" name="password" autocomplete="current-password" required>
  </label>
  @error('email')<p class="err" role="alert">{{ $message }}</p>@enderror
  <button class="btn" type="submit">Continue</button>
</form>
@endsection
