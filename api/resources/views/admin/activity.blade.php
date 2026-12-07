@extends('admin.layout')
@section('title', 'Activity log')
@section('content')
<p class="lead">Every admin action, with who made it and when.</p>
<section class="card pad" style="margin-top:14px">
  @forelse ($rows as $a)
    <div class="log"><span class="who">{{ $a->user_name }}</span><span class="txt">{{ $a->summary }}</span><span class="when">{{ lagos($a->created_at, 'j M Y, H:i') }}</span></div>
  @empty
    <p class="ok-line">No admin actions yet.</p>
  @endforelse
</section>
<div class="pager">
  @if ($rows->previousPageUrl())<a class="btn small line" href="{{ $rows->previousPageUrl() }}">Newer</a>@endif
  @if ($rows->nextPageUrl())<a class="btn small line" href="{{ $rows->nextPageUrl() }}">Older</a>@endif
</div>
@endsection
