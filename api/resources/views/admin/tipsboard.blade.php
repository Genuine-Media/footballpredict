@extends('admin.layout')
@section('eyebrow', 'Prediction operations')
@section('eyebrow-class', 'blue')
@section('title', 'Tips Dashboard')
@section('desc', 'Tips straight from the bookmaker odds (margin removed), with how often tips of the same strength won over the past year. Choose picks here, then set them in Predictions or Homepage.')
@section('aside')
  <div class="date-card"><span class="muted" style="font-size:12px">History {{ lagos($historyAt, 'j M, H:i') }}</span><a class="btn ghost sm" href="{{ route('admin.tipsboard', ['tab' => $tab, 'market' => $mode, 'refresh' => 1]) }}">Refresh</a></div>
@endsection
@section('content')
<nav class="tabs" aria-label="Tips dashboard">
  @foreach (['upcoming' => 'Upcoming tips', 'weekly' => 'Weekly report', 'strength' => 'Win rate by strength'] as $k => $label)
    <a href="{{ route('admin.tipsboard', ['tab' => $k, 'market' => $mode]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $label }}</a>
  @endforeach
</nav>

@if ($tab === 'upcoming')
  <section class="card pad">
    <p class="muted" style="margin:0 0 14px">{{ $up['total'] }} matches in the next 3 days · {{ $up['total'] - $up['no_odds'] }} with odds · {{ $up['no_odds'] }} without odds · {{ $up['admin'] }} {{ $up['admin'] === 1 ? 'already has' : 'already have' }} an admin pick</p>
    <form method="get" action="{{ route('admin.tipsboard') }}" class="filters">
      <label class="field"><span>Market</span><select class="sel" name="market">@foreach (\App\Services\TipsDashboard::MODES as $k => $label)<option value="{{ $k }}" @selected($mode === $k)>{{ $label }}</option>@endforeach</select></label>
      <label class="field"><span>Day</span><select class="sel" name="day"><option value="">All days</option>@foreach ([0 => 'Today', 1 => 'Tomorrow', 2 => 'In 2 days', 3 => 'In 3 days'] as $k => $label)<option value="{{ $k }}" @selected($day === $k)>{{ $label }}</option>@endforeach</select></label>
      <label class="field"><span>Past-year win rate at least</span><select class="sel" name="min"><option value="">any</option>@foreach ([50, 60, 70, 80, 90] as $v)<option value="{{ $v }}" @selected($min === $v)>{{ $v }}%</option>@endforeach</select></label>
      <label class="field"><span>Sort</span><select class="sel" name="sort"><option value="past">Best past-year win rate</option><option value="chance" @selected($sort === 'chance')>Highest chance</option><option value="time" @selected($sort === 'time')>Kick-off</option></select></label>
      <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $search }}" placeholder="Team or league"></label>
      <label class="check" style="min-height:44px"><input type="checkbox" name="hide_admin" value="1" @checked($hideAdmin)> Hide matches with an admin pick</label>
      <button class="btn dark" type="submit">Apply</button>
    </form>
  </section>
  <section class="card">
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Kick-off</th><th>Match</th><th>Tip</th><th class="num">Odds</th><th class="num">Chance</th><th>Same strength, past year</th><th>League</th><th></th></tr></thead>
        <tbody>
          @forelse ($rows as $x)
            @php($f = $x['f'])
            <tr>
              <td>{{ lagos($f->kickoff_at, 'D H:i') }}</td>
              <td><b>{{ $f->home->name }} v {{ $f->away->name }}</b><span class="sub">{{ $f->league->name }}</span></td>
              <td><span class="pill gold">{{ $x['tip']['market'] === 'OU25' ? tip_text('OU25', $x['tip']['selection']) : $x['tip']['selection'] }}</span></td>
              <td class="num">{{ odds_fmt($x['tip']['odds']) }}</td>
              <td class="num"><b>{{ round($x['tip']['chance']) }}%</b></td>
              <td>@if ($x['past'][1])<span class="{{ $x['past_rate'] >= 80 ? 'won' : ($x['past_rate'] < 60 ? 'lost' : '') }}">{{ $x['past_rate'] }}%</span> <span class="muted">({{ $x['past'][0] }}/{{ $x['past'][1] }})</span>@else<span class="muted">no history</span>@endif</td>
              <td>@if ($x['league'][1]){{ $x['league'][0] }}/{{ $x['league'][1] }} <span class="muted">({{ $x['league_rate'] }}%)</span>@else<span class="muted">–</span>@endif</td>
              <td style="white-space:nowrap">@if ($x['admin'])<span class="pill blue">Admin pick</span> @endif<a class="btn ghost sm" href="{{ route('admin.predictions.edit', $f) }}">Set tip</a></td>
            </tr>
          @empty
            <tr><td colspan="8"><div class="empty"><b>No tips</b>No upcoming match with odds matches these filters.</div></td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@elseif ($tab === 'weekly')
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Last 8 weeks</p><h2>Weekly report</h2><p>Our main tips (settled) next to the plain odds favourites (1X2 at 65%+, else double chance).</p></div></div>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Week of</th><th class="num">Main tips settled</th><th class="num">Won</th><th class="num">Win rate</th><th class="num">Odds favourites</th><th class="num">Win rate</th></tr></thead>
        <tbody>
          @foreach ($weeks as $w)
            <tr><td><b>{{ \Illuminate\Support\Carbon::parse($w['week'])->format('j M Y') }}</b></td><td class="num">{{ $w['settled'] }}</td><td class="num">{{ $w['won'] }}</td><td class="num">{{ $w['rate'] !== null ? $w['rate'].'%' : '–' }}</td><td class="num">{{ $w['fav_won'] }}/{{ $w['fav_total'] }}</td><td class="num">{{ $w['fav_rate'] !== null ? $w['fav_rate'].'%' : '–' }}</td></tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
@else
  <section class="card pad">
    <form method="get" action="{{ route('admin.tipsboard') }}" class="filters"><input type="hidden" name="tab" value="strength">
      <label class="field"><span>Market</span><select class="sel" name="market" onchange="this.form.submit()">@foreach (\App\Services\TipsDashboard::MODES as $k => $label)<option value="{{ $k }}" @selected($mode === $k)>{{ $label }}</option>@endforeach</select></label>
    </form>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Past year</p><h2>Win rate by strength</h2><p>Every finished match in the leagues we import, grouped by the favourite's chance (margin removed).</p></div></div>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Chance</th><th class="num">Tips</th><th class="num">Won</th><th class="num">Win rate</th><th>Fair odds</th></tr></thead>
        <tbody>
          @forelse ($bands as $b)
            <tr><td><b>{{ $b['band'] }}–{{ $b['band'] + 5 }}%</b></td><td class="num">{{ $b['total'] }}</td><td class="num">{{ $b['won'] }}</td><td class="num"><span class="{{ $b['rate'] >= $b['band'] ? 'won' : 'lost' }}">{{ $b['rate'] }}%</span></td><td class="muted">{{ number_format(100 / ($b['band'] + 2.5), 2) }}</td></tr>
          @empty
            <tr><td colspan="5"><div class="empty"><b>No history yet</b>Run a full import with past seasons (fp:import --full --backfill=1).</div></td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endif
@endsection
