@extends('admin.layout')
@section('title', $f->home->name.' v '.$f->away->name)
@section('content')
@php($started = $f->kickoff_at->isPast())
@php($odds = $f->odds->groupBy('market')->map(fn ($c) => $c->pluck('odds', 'selection')))
<p class="lead"><span class="code">{{ $f->league->code }}</span> {{ $f->league->name }} · {{ lagos($f->kickoff_at, 'l j F, H:i') }} WAT @if ($f->matchday) · Round {{ $f->matchday }} @endif ·
  <a href="{{ rtrim(config('footballpredict.site_url'), '/').$f->path() }}" target="_blank" rel="noopener">See it on the site ↗</a></p>
<div class="grid two">
  <section class="card pad">
    <h2>Tips</h2>
    @if ($p->get('MAIN'))
      <p class="lead">Engine: {{ $f->home->name }} {{ number_format($p['MAIN']->home_ppg, 2) }} points per game, {{ $f->away->name }} {{ number_format($p['MAIN']->away_ppg, 2) }} (last six) · gap {{ number_format($p['MAIN']->gap, 2) }} · {{ $p['MAIN']->model_version }}</p>
    @else
      <p class="lead">The engine has no tip for this match yet (fewer than two games in this competition, or game week 1–2).</p>
    @endif
    @if ($started)<p class="issue">This match has kicked off, so its tips can't change. Fix a wrong result in <a href="{{ route('admin.grading.show', $f) }}">Grading</a>.</p>@endif
    <form method="post" action="{{ route('admin.tips.edit', $f) }}">
      @csrf
      <div class="grid" style="grid-template-columns:repeat(2,minmax(0,1fr));margin-top:4px">
        @foreach (['MAIN' => 'Main tip (1X2)', 'DC' => 'Double chance', 'OU25' => 'Over/Under 2.5', 'BTTS' => 'GG / NG'] as $market => $label)
          <label class="f"><span>{{ $label }}</span>
            <select class="i" name="{{ $market }}" @disabled($started)>
              <option value="">{{ $p->get($market) ? 'Keep '.tip_text($market, $p[$market]->selection) : '– no tip –' }}</option>
              @foreach ($options[$market] as $opt)
                @php($m = $market === 'MAIN' ? (strlen($opt) === 2 ? 'DC' : '1X2') : $market)
                <option value="{{ $opt }}" @selected(old($market) === $opt)>{{ tip_text($market, $opt) }}{{ isset($odds[$m][$opt]) ? ' · '.number_format($odds[$m][$opt], 2) : '' }}</option>
              @endforeach
            </select>
          </label>
        @endforeach
      </div>
      <label class="f"><span>Predicted score (home-away)</span><input class="i" name="score" value="{{ old('score', $p->get('MAIN')?->predicted_score) }}" placeholder="2-1" @disabled($started)></label>
      <label class="f"><span>Team news or analyst note (shown with the tip)</span><textarea class="i" name="note" maxlength="400" @disabled($started)>{{ old('note', $p->get('MAIN')?->note) }}</textarea></label>
      <label class="check"><input type="checkbox" name="checked" value="1" @checked($p->get('MAIN')?->checked_by) @disabled($started)> I checked this tip (shows "Checked by {{ $me->name }}" and can make it a desk pick)</label>
      @if ($p->get('MAIN')?->is_locked)
        <label class="check"><input type="checkbox" name="unlock" value="1" @disabled($started)> Unlock: let the engine update these tips again</label>
      @endif
      <div class="row" style="margin-top:16px"><button class="btn" type="submit" @disabled($started)>Save and lock</button><a class="btn line" href="{{ route('admin.tips', ['date' => lagos($f->kickoff_at, 'Y-m-d')]) }}">Back to the list</a></div>
    </form>
  </section>
  <section class="card pad">
    <h2>Current picks</h2>
    <table class="t">
      <tbody>
        @foreach (['MAIN' => 'Main tip', 'DC' => 'Double chance', 'OU25' => 'O/U 2.5', 'BTTS' => 'GG / NG', 'CS' => 'Score', 'FAV' => 'Homepage 1X2'] as $market => $label)
          <tr><td>{{ $label }}</td><td>@if ($p->get($market))<span class="tip {{ $p[$market]->result }}">{{ tip_text($market, $p[$market]->selection) }}</span>@else – @endif</td>
            <td class="n">{{ $p->get($market)?->odds ? number_format($p[$market]->odds, 2) : '–' }}</td><td>@if ($p->get($market)?->is_locked)<span class="lock">Locked</span>@endif</td></tr>
        @endforeach
      </tbody>
    </table>
    <h2 style="margin-top:18px">Edit history</h2>
    @forelse ($history as $h)
      <div class="log"><span class="who">{{ $h->edited_by ?? 'system' }}</span><span class="txt">{{ $h->before['selection'] ?? '–' }} → {{ $h->after['selection'] ?? '–' }}{{ ! empty($h->after['note']) ? ' · note' : '' }}</span><span class="when">{{ lagos($h->created_at, 'j M H:i') }}</span></div>
    @empty
      <p class="ok-line">No edits. These are the engine's tips.</p>
    @endforelse
  </section>
</div>
@endsection
