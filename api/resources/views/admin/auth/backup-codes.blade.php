@extends('admin.auth.layout')
@section('title', 'Backup codes')
@section('content')
<h1>{{ $first ? 'Two-step sign-in is on' : 'New backup codes' }}</h1>
<p class="lead">Keep these ten backup codes somewhere safe, away from your phone. Each one works once if you lose your phone. They are shown only now{{ $first ? '' : ', and your old codes no longer work' }}.</p>
<div class="backup">@foreach ($codes as $c)<code class="mono">{{ $c }}</code>@endforeach</div>
<a class="btn" href="{{ route('admin.dashboard') }}">I've saved them – open the admin console</a>
@endsection
