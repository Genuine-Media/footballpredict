@extends('admin.layout')
@section('eyebrow', 'Manual early season')
@section('eyebrow-class', 'blue')
@section('title', 'Game 1–2 Predictions')
@section('desc', 'Game weeks 1 and 2 are manual only. FootyStats supplies the bookmaker prices; you choose the tip and rating. Publishing locks the tip.')
@section('content')
<section class="card pad">
  <form method="get" action="{{ route('admin.game12') }}" class="filters">
    <label class="field"><span>Game</span>
      <select class="sel" name="game"><option value="">Game 1 + Game 2</option><option value="1" @selected($game === 1)>Game 1</option><option value="2" @selected($game === 2)>Game 2</option></select>
    </label>
    <label class="field"><span>Status</span>
      <select class="sel" name="status"><option value="pending">Pending</option><option value="published" @selected($status === 'published')>Published</option></select>
    </label>
    <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $search }}" placeholder="Team or competition"></label>
    <button class="btn primary" type="submit">Load fixtures</button>
  </form>
  <p class="muted" style="margin:10px 0 0;font-size:12px">Matches kicking off in the next 7 days.</p>
</section>

<div class="stats" style="margin-top:18px">
  @foreach ($counts as $k => $v)<div class="stat {{ $k === 'Queue' && $v ? 'amber' : '' }}"><div class="k">{{ $k }}</div><div class="v">{{ $v }}</div></div>@endforeach
</div>

@if ($fixtures->isEmpty())
  <section class="card"><div class="empty"><b>{{ $status === 'pending' ? 'Nothing waiting' : 'Nothing published yet' }}</b>{{ $status === 'pending' ? 'No game week 1–2 match in the next 7 days needs a tip by hand.' : 'Tips you publish here show in this list until kick-off.' }}</div></section>
@else
  <div class="g12">
    @foreach ($fixtures as $f)
      @php($odds = \App\Http\Controllers\Admin\PredictionsController::oddsGrid($f))
      @php($main = $f->predictions->firstWhere('market', 'MAIN'))
      <form class="mcard" method="post" action="{{ route('admin.game12.publish', $f) }}">
        @csrf
        <div class="top"><span>{{ lagos($f->kickoff_at, 'D j M, H:i') }} · <span class="gw">Game {{ $f->matchday }}</span></span><span>#{{ $f->id }}</span></div>
        <div class="vs"><b>{{ $f->home->name }}</b><span>VS</span><b>{{ $f->away->name }}</b></div>
        <p class="muted" style="margin:0 0 12px;font-size:12px"><b style="color:var(--ink)">{{ $f->league->name }}</b>@if ($f->season) · Season {{ $f->season->label }}@endif</p>
        @include('admin.partials.markets', ['f' => $f, 'odds' => $odds])
        <div class="grid g3" style="margin-top:12px">
          <label class="field"><span>Tip (1X2)</span>
            <select class="sel sm" name="MAIN" required>
              <option value="">Choose…</option>
              @foreach (\App\Services\ManualTips::OPTIONS['MAIN'] as $opt)
                @php($m = strlen($opt) === 2 ? 'DC' : '1X2')
                <option value="{{ $opt }}" @selected($main?->selection === $opt)>{{ $opt }}{{ isset($odds[$m][$opt]) ? ' · '.odds_fmt($odds[$m][$opt]) : '' }}</option>
              @endforeach
            </select>
          </label>
          <label class="field"><span>Rating</span>
            <select class="sel sm" name="rating" required>
              <option value="">Choose…</option>
              @foreach (\App\Services\ManualTips::RATINGS as $k => $label)<option value="{{ $k }}" @selected($main?->rating === $k)>{{ $label }}</option>@endforeach
            </select>
          </label>
          <label class="field"><span>Score</span><input class="in sm" name="score" placeholder="2-1" value="{{ $f->predictions->firstWhere('market', 'CS')?->selection }}"></label>
          <label class="field"><span>Over/Under 2.5</span>
            <select class="sel sm" name="OU25"><option value="">–</option><option value="O">Over 2.5</option><option value="U">Under 2.5</option></select>
          </label>
          <label class="field"><span>BTTS</span>
            <select class="sel sm" name="BTTS"><option value="">–</option><option value="GG">Yes</option><option value="NG">No</option></select>
          </label>
          <div class="field" style="justify-content:flex-end"><button class="btn primary sm" type="submit">{{ $main ? 'Update' : 'Publish' }}</button></div>
        </div>
      </form>
    @endforeach
  </div>
@endif
@endsection
