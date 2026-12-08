@extends('admin.layout')
@section('eyebrow', 'Prediction operations')
@section('eyebrow-class', 'blue')
@section('title', $f->home->name.' vs '.$f->away->name)
@section('desc'){{ $f->league->name }} · {{ lagos($f->kickoff_at, 'l j F, H:i') }} WAT{{ $f->matchday ? ' · Round '.$f->matchday : '' }}@endsection
@section('aside')
  <div style="display:flex;gap:8px"><a class="btn ghost" href="{{ route('admin.predictions', ['date' => lagos($f->kickoff_at, 'Y-m-d')]) }}">← All predictions</a><a class="btn ghost" href="{{ rtrim(config('footballpredict.site_url'), '/').$f->path() }}" target="_blank" rel="noopener">View on site ↗</a></div>
@endsection
@section('content')
@php($started = $f->kickoff_at->isPast())
@php($main = $p->get('MAIN'))
<div class="grid g2" style="align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Manual tip</p><h2>Set the tips</h2>
      <p>@if ($main)Engine: {{ $f->home->name }} {{ number_format((float) $main->home_ppg, 2) }} points per game, {{ $f->away->name }} {{ number_format((float) $main->away_ppg, 2) }} (last six) · gap {{ number_format((float) $main->gap, 2) }}.@else The engine has no tip for this match (fewer than two games in this competition, or game week 1–2).@endif</p></div></div>
    <div class="card-b">
      @if ($started)<p class="toast err">This match has kicked off, so its tips can't change. Fix a wrong result in <a href="{{ route('admin.grading.show', $f) }}">Grading</a>.</p>@endif
      <form method="post" action="{{ route('admin.predictions.edit', $f) }}">
        @csrf
        <div class="grid g2">
          @foreach (['MAIN' => '1X2 (main tip)', 'DC' => 'Double Chance', 'OU25' => 'Over/Under 2.5', 'BTTS' => 'BTTS'] as $market => $label)
            <label class="field"><span>{{ $label }}</span>
              <select class="sel" name="{{ $market }}" @disabled($started)>
                <option value="">{{ $p->get($market) ? 'Keep '.tip_text($market, $p[$market]->selection) : '– no tip –' }}</option>
                @foreach ($options[$market] as $opt)
                  @php($m = $market === 'MAIN' ? (strlen($opt) === 2 ? 'DC' : '1X2') : $market)
                  <option value="{{ $opt }}" @selected(old($market) === $opt)>{{ tip_text($market, $opt) }}{{ isset($odds[$m][$opt]) ? ' · '.odds_fmt($odds[$m][$opt]) : '' }}</option>
                @endforeach
              </select>
            </label>
          @endforeach
          <label class="field"><span>Rating</span>
            <select class="sel" name="rating" @disabled($started)>
              <option value="">{{ $main?->rating ? 'Keep '.rating_name($main->rating) : '– choose –' }}</option>
              @foreach (\App\Services\ManualTips::RATINGS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
          </label>
          <label class="field"><span>Predicted score (home-away)</span><input class="in" name="score" value="{{ old('score', $p->get('CS')?->selection ?? $main?->predicted_score) }}" placeholder="2-1" @disabled($started)></label>
        </div>
        <label class="field" style="margin-top:14px"><span>Analyst note (shown with the tip on the match page)</span><textarea class="in" name="note" maxlength="400" @disabled($started)>{{ old('note', $main?->note) }}</textarea></label>
        <div class="row-actions">
          <button class="btn primary" type="submit" @disabled($started)>Save and lock</button>
          @if ($main?->is_locked && ! $started)<label class="check"><input type="checkbox" name="unlock" value="1"> Unlock: hand these tips back to the engine</label>@endif
        </div>
        <p class="muted" style="margin:12px 0 0;font-size:12px">Saving puts "Checked by {{ $me->name }}" on the match page. Ratings stay in the admin; the site never shows them.</p>
      </form>
    </div>
  </section>
  <div class="stack">
    <section class="card">
      <div class="card-h"><div><p class="eyebrow">Bookmaker prices</p><h2>Markets</h2></div></div>
      <div class="card-b">@include('admin.partials.markets', ['f' => $f, 'odds' => $odds])</div>
    </section>
    <section class="card">
      <div class="card-h"><div><p class="eyebrow">History</p><h2>Edits</h2></div></div>
      @forelse ($history as $h)
        <div class="log-row"><time>{{ lagos($h->created_at, 'j M, H:i') }}</time><span><b>{{ $h->edited_by ?? 'system' }}</b> · {{ tip_text(null, $h->before['selection'] ?? null) }} → {{ tip_text(null, $h->after['selection'] ?? null) }}{{ ! empty($h->after['rating']) ? ' · '.rating_name($h->after['rating']) : '' }}{{ ! empty($h->after['note']) ? ' · note' : '' }}</span></div>
      @empty
        <div class="empty"><b>No edits</b>These are the engine's tips.</div>
      @endforelse
    </section>
  </div>
</div>
@endsection
