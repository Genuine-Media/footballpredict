@extends('admin.auth.layout')
@section('title', 'Join the admin team')
@section('content')
@if (! $invite)
  <h1>This invite has expired</h1>
  <p class="lead">Invites work once and last 48 hours. Ask a super admin for a new one.</p>
@else
  <h1>Join the admin team</h1>
  <p class="lead">{{ $invite->email }} · {{ \App\Models\User::ROLES[$invite->role] ?? $invite->role }}</p>
  <form method="post" action="{{ route('admin.invite', $token) }}" novalidate>
    @csrf
    <label class="f"><span>Your name</span><input class="i" name="name" value="{{ old('name') }}" required autocomplete="name"></label>
    <label class="f"><span>Password (10 characters or more)</span><input class="i" type="password" name="password" required autocomplete="new-password"></label>
    <label class="f"><span>Password again</span><input class="i" type="password" name="password_confirmation" required autocomplete="new-password"></label>
    @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
    <button class="btn" type="submit">Create my admin account</button>
  </form>
  <p class="lead" style="margin-top:12px">Next you'll link an authenticator app for two-step sign-in.</p>
@endif
@endsection
