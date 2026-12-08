@extends('admin.layout')
@section('title', 'Slips & Booking Codes')
@section('desc', 'The engine builds each slip at 07:00 (Lagos). Check the picks and add SportyBet, Bet9ja and 1xBet codes. A slip locks one hour before its first kick-off.')
@section('aside')
  <div class="seg"><a href="{{ route('admin.slips') }}" aria-current="{{ $day === 'today' ? 'true' : 'false' }}">Today</a><a href="{{ route('admin.slips', ['day' => 'tomorrow']) }}" aria-current="{{ $day === 'tomorrow' ? 'true' : 'false' }}">Tomorrow</a></div>
@endsection
@section('content')
@php($built = $rows->filter(fn ($r) => $r['slip']))
<div class="stats">
  <div class="stat"><div class="k">Slips</div><div class="v">{{ $built->count() }}</div><div class="s">of {{ $rows->count() }} slip pages, {{ lagos($date, 'j M') }}</div></div>
  <div class="stat {{ $built->filter(fn ($r) => $r['slip']->codes->isEmpty() && $r['slip']->status === 'published')->count() ? 'amber' : '' }}"><div class="k">Without codes</div><div class="v">{{ $built->filter(fn ($r) => $r['slip']->codes->isEmpty())->count() }}</div><div class="s">Hidden code box on the site</div></div>
  <div class="stat"><div class="k">Ready</div><div class="v">{{ $built->filter(fn ($r) => $r['slip']->codes->count() >= count(config('footballpredict.bookmakers')))->count() }}</div><div class="s">All three bookmakers</div></div>
  <div class="stat"><div class="k">Locked</div><div class="v">{{ $built->filter(fn ($r) => \App\Services\SlipService::locked($r['slip']))->count() }}</div><div class="s">A leg kicks off within the hour</div></div>
</div>
<section class="card">
  <div class="card-h"><div><p class="eyebrow">{{ lagos($date, 'l j F') }}</p><h2>Slip packages</h2></div>
    <form method="post" action="{{ route('admin.slips.build') }}">@csrf <input type="hidden" name="day" value="{{ $day }}"><button class="btn ghost sm" type="submit">Build missing slips</button></form>
  </div>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Slip</th><th class="num">Total odds</th><th class="num">Picks</th><th>Booking codes</th><th>Status</th><th></th></tr></thead>
      <tbody>
      @foreach ($rows as $r)
        @php($s = $r['slip'])
        <tr>
          <td><b>{{ $r['name'] }}</b><span class="sub">{{ \App\Services\SlipService::pagePath($r['type']) }}</span></td>
          <td class="num"><b>{{ $s ? number_format($s->total_odds, 2) : '–' }}</b></td>
          <td class="num">{{ $s ? $s->legs->count() : '–' }}</td>
          <td>@if ($s)@forelse ($s->codes as $c)<span class="code">{{ config('footballpredict.bookmakers')[$c->bookmaker] ?? $c->bookmaker }} {{ $c->code }}</span> @empty<span class="muted">None yet</span>@endforelse @else<span class="muted">–</span>@endif</td>
          <td>
            @if (! $s) <span class="pill">Not built</span>
            @elseif ($s->status !== 'published') <span class="pill {{ $s->status === 'won' ? 'green' : 'red' }}">Settled · {{ $s->status }}</span>
            @elseif (\App\Services\SlipService::locked($s)) <span class="pill">Live · locked</span>
            @elseif ($s->codes->isEmpty()) <span class="pill amber">Live · no codes</span>
            @elseif ($s->codes->count() < count(config('footballpredict.bookmakers'))) <span class="pill blue">Codes {{ $s->codes->count() }}/{{ count(config('footballpredict.bookmakers')) }}</span>
            @else <span class="pill green">Ready</span>
            @endif
          </td>
          <td style="text-align:right">@if ($s)<a class="btn primary sm" href="{{ route('admin.slips.show', $s) }}">Manage</a>@else<span class="muted" style="font-size:12px">No mix of the strongest picks fits</span>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</section>
@endsection
