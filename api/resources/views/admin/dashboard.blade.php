@extends('admin.layout')
@section('title', 'Admin Overview')
@section('desc', 'Today at a glance, what needs a person, and quick access to every module.')
@section('content')
<div class="stats c4">
  @foreach ($stats as [$k, $v, $s, $href])
    <a class="stat {{ $k === 'Needs a decision' && $v ? 'warn' : '' }}" href="{{ $href }}"><div class="k">{{ $k }}</div><div class="v">{{ $v }}</div><div class="s">{{ $s }}</div></a>
  @endforeach
</div>

<div class="grid g2">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Today</p><h2>Needs attention</h2></div></div>
    @forelse ($attention as $a)
      <a class="attn" href="{{ $a['href'] }}"><i aria-hidden="true"></i><span><b>{{ $a['title'] }}</b><span>{{ $a['note'] }}</span></span></a>
    @empty
      <div class="empty"><b>All clear</b>Nothing is waiting for a person right now.</div>
    @endforelse
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Audit</p><h2>Recent activity</h2></div>@if ($me->can_('team'))<a class="btn ghost sm" href="{{ route('admin.audit') }}">Audit Logs →</a>@endif</div>
    @forelse ($activity as $a)
      <div class="log-row"><time>{{ lagos($a->created_at, 'j M, H:i') }}</time><span><b>{{ $a->user_name }}</b> · {{ $a->summary }}</span></div>
    @empty
      <div class="empty"><b>No activity yet</b>Saves, codes and grading decisions show here.</div>
    @endforelse
  </section>
</div>

<section class="card" style="margin-top:18px">
  <div class="card-h"><div><p class="eyebrow">Modules</p><h2>Quick access</h2></div></div>
  <div class="card-b">
    <div class="modules">
      @foreach ($modules as [$group, $label, $route, $perm])
        @if ($me->can_($perm))
          <a class="module" href="{{ route($route) }}"><span class="k">{{ $group }}</span><b>{{ $label }}</b><span>Open module →</span></a>
        @endif
      @endforeach
    </div>
  </div>
</section>
@endsection
