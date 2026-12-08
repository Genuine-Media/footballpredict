@extends('admin.layout')
@section('eyebrow', 'Prediction operations')
@section('eyebrow-class', 'blue')
@section('title', 'Prediction Control Centre')
@section('desc', 'Every fixture of the day with the engine\'s tips, bookmaker prices, and whether a person set or locked them.')
@section('aside')
  <div class="who-card"><span>Prediction engine</span><b>{{ config('footballpredict.model_version') }}</b></div>
@endsection
@section('content')
@php($q = fn ($over) => route('admin.predictions', array_filter(array_merge(['date' => $date, 'q' => $search, 'market' => $market, 'sort' => $sort, 'group' => $group, 'show' => $show], $over), fn ($v) => $v !== '' && $v !== null && $v !== 'all' && $v !== 'none' && $v !== 'time')))
<section class="card pad">
  <form method="get" action="{{ route('admin.predictions') }}" class="filters">
    <label class="field"><span>Match date</span><input class="in" type="date" name="date" value="{{ $date }}" onchange="this.form.submit()"></label>
    <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $search }}" placeholder="Team or competition"></label>
    <label class="field"><span>Market</span>
      <select class="sel" name="market" onchange="this.form.submit()">
        <option value="">All markets</option>
        @foreach (\App\Services\ManualTips::MARKETS as $k => $label)<option value="{{ $k }}" @selected($market === $k)>{{ $label }}</option>@endforeach
      </select>
    </label>
    <input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="group" value="{{ $group }}"><input type="hidden" name="show" value="{{ $show }}">
    <div class="field"><span>Sort</span>
      <div class="seg">
        @foreach (['time' => 'Time', 'league' => 'League', 'rating' => 'Rating'] as $k => $label)<a href="{{ $q(['sort' => $k]) }}" aria-current="{{ $sort === $k ? 'true' : 'false' }}">{{ $label }}</a>@endforeach
      </div>
    </div>
    <button class="btn dark" type="submit">Search</button>
  </form>
</section>

<div class="stats c6" style="margin-top:18px">
  @foreach (\App\Http\Controllers\Admin\PredictionsController::SHOW as $k => $label)
    <a class="stat {{ $show === $k ? 'on' : '' }} {{ $k === 'decide' && $counts[$k] ? 'warn' : '' }}" href="{{ $q(['show' => $k]) }}"><div class="k">{{ $label }}</div><div class="v">{{ $counts[$k] }}</div></a>
  @endforeach
</div>

<section class="card">
  <div class="card-h">
    <div><h2>{{ $fixtures->count() }} {{ $fixtures->count() === 1 ? 'match' : 'matches' }}</h2><p>{{ lagos($date, 'l j F Y') }} · times in WAT</p></div>
    <div class="seg"><a href="{{ $q(['group' => 'none']) }}" aria-current="{{ $group === 'none' ? 'true' : 'false' }}">No groups</a><a href="{{ $q(['group' => 'league']) }}" aria-current="{{ $group === 'league' ? 'true' : 'false' }}">By league</a></div>
  </div>
  @if ($fixtures->isEmpty())
    <div class="empty"><b>No matches</b>Nothing in the leagues we cover matches these filters on this date.</div>
  @endif
  @foreach ($fixtures->isEmpty() ? [] : $groups as $name => $list)
    @if ($name !== '')<div class="sec" style="color:var(--muted);margin:16px 20px 6px">{{ $name }}</div>@endif
    @foreach ($list as $f)
      @php($p = $f->predictions->keyBy('market'))
      @php($tip = $p->get($market ?: 'MAIN'))
      @php($manual = \App\Http\Controllers\Admin\PredictionsController::isManual($f))
      <details class="mrow">
        <summary>
          <span class="when">{{ lagos($f->kickoff_at, 'D j M') }}<br>{{ lagos($f->kickoff_at, 'H:i') }}</span>
          <span class="mt">{{ $f->home->name }} vs {{ $f->away->name }}<small>{{ $f->league->name }}@if ($f->matchday) · Round {{ $f->matchday }}@endif</small></span>
          <span class="rt">
            @if ($tip)<span class="pill gold">{{ \App\Services\ManualTips::MARKETS[$tip->market] ?? $tip->market }} · {{ tip_text($tip->market, $tip->selection) }}</span>@else<span class="pill">No prediction</span>@endif
            @if ($manual)<span class="pill blue">Manual</span>@endif
            @if ($f->status === 'finished')<span class="pill">FT {{ $f->ft_home }}-{{ $f->ft_away }}</span>@elseif ($f->kickoff_at->isPast())<span class="pill amber">Started</span>@endif
          </span>
        </summary>
        <div class="mbody">
          <div class="facts">
            <div class="fact"><span class="k">Status</span><b>{{ $p->has('MAIN') ? ($f->kickoff_at->isPast() ? 'Published · locked' : 'Published') : 'Prediction unavailable' }}</b></div>
            <div class="fact"><span class="k">Source</span><b>{{ $manual ? 'Manual'.($p->get('MAIN')?->checked_by ? ' · '.$p['MAIN']->checked_by : '') : 'Auto (engine)' }}</b></div>
            <div class="fact hl"><span class="k">Best tip</span><b>{{ $p->get('MAIN') ? tip_text('MAIN', $p['MAIN']->selection).' @ '.odds_fmt($p['MAIN']->odds) : '–' }}</b></div>
            <div class="fact"><span class="k">Rating</span><b>{{ rating_name($p->get('MAIN')?->rating) }}</b></div>
          </div>
          @include('admin.partials.markets', ['f' => $f, 'odds' => \App\Http\Controllers\Admin\PredictionsController::oddsGrid($f)])
          <div class="mfoot">
            <span class="muted">
              @if ($p->get('CS'))Predicted score {{ $p['CS']->selection }} · @endif
              @if ($p->get('MAIN'))PPG {{ number_format((float) $p['MAIN']->home_ppg, 2) }} v {{ number_format((float) $p['MAIN']->away_ppg, 2) }} · gap {{ number_format((float) $p['MAIN']->gap, 2) }}@else Fewer than two games in this competition, or game week 1–2.@endif
            </span>
            <a class="btn ghost sm" href="{{ rtrim(config('footballpredict.site_url'), '/').$f->path() }}" target="_blank" rel="noopener">View ↗</a>
            <a class="btn primary sm" href="{{ route('admin.predictions.edit', $f) }}">Edit</a>
          </div>
        </div>
      </details>
    @endforeach
  @endforeach
</section>
@endsection
