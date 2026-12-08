@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<div class="grid kpis">
  @foreach ($kpis as [$label, $value, $note])
    <div class="card pad kpi"><span>{{ $label }}</span><b>{{ $value }}</b><small>{{ $note }}</small></div>
  @endforeach
</div>
<div class="grid two">
  <section class="card pad" aria-labelledby="att-h">
    <h2 id="att-h">Needs attention</h2>
    @forelse ($attention as $a)
      <a class="att" href="{{ $a['href'] }}"><span><b>{{ $a['title'] }}</b><span>{{ $a['note'] }}</span></span></a>
    @empty
      <p class="ok-line">Nothing waiting. Results are graded, slips have their codes and the data feeds are running.</p>
    @endforelse
  </section>
  <div style="display:flex;flex-direction:column;gap:14px">
    <section class="card pad" aria-labelledby="act-h">
      <h2 id="act-h">Recent admin activity</h2>
      @forelse ($activity as $a)
        <div class="log"><span class="who">{{ $a->user_name }}</span><span class="txt">{{ $a->summary }}</span><span class="when">{{ lagos($a->created_at, 'j M H:i') }}</span></div>
      @empty
        <p class="ok-line">No admin actions yet.</p>
      @endforelse
      <p><a href="{{ route('admin.activity') }}">Full activity log</a></p>
    </section>
    <section class="card pad" aria-labelledby="in-h">
      <h2 id="in-h">Recent sign-ins</h2>
      @foreach ($logins as $l)
        <div class="log"><span class="txt"><b>{{ $l->email }}</b><span class="sub">{{ $l->success ? 'Signed in' : 'Failed' }} · {{ $l->reason }} · {{ $l->ip }}</span></span><span class="when">{{ lagos($l->created_at, 'j M H:i') }}</span></div>
      @endforeach
    </section>
  </div>
</div>
@endsection
