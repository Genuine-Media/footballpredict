@extends('admin.layout')
@section('title', 'Tips')
@section('content')
<p class="lead">The engine writes every tip. Open a match to change a tip, add an analyst note, mark it checked, or enter a game week 1–2 tip by hand. Edited tips are locked: the engine won't change them.</p>
<form class="row" method="get" action="{{ route('admin.tips') }}" style="margin-top:14px">
  <input class="i" type="date" name="date" value="{{ $date }}" aria-label="Date">
  <select class="i" name="league" aria-label="League"><option value="">All leagues</option>@foreach ($leagues as $l)<option value="{{ $l->code }}" @selected($league === $l->code)>{{ $l->name }}</option>@endforeach</select>
  <input class="i" name="q" value="{{ $search }}" placeholder="Search a team" aria-label="Search a team">
  <button class="btn" type="submit">Show</button>
  <a class="chip {{ $needs ? 'on' : '' }}" href="{{ route('admin.tips', ['needs' => 1]) }}">Needs a hand pick</a>
</form>
<div class="card scroll" style="margin-top:14px">
  <table class="t">
    <thead><tr><th>Kick-off</th><th>Match</th><th>Tip</th><th class="hide-m">DC</th><th class="hide-m">O/U 2.5</th><th class="hide-m">GG/NG</th><th class="hide-m">Score</th><th></th></tr></thead>
    <tbody>
    @forelse ($fixtures as $f)
      @php($p = $f->predictions->keyBy('market'))
      <tr>
        <td class="n">{{ lagos($f->kickoff_at, 'D H:i') }}</td>
        <td><span class="code">{{ $f->league->code }}</span> <span class="m">{{ $f->home->name }} v {{ $f->away->name }}</span>
          <span class="sub">
            @if ($p->get('MAIN')?->checked_by) Checked by {{ $p['MAIN']->checked_by }} · @endif
            @if ($p->get('MAIN')?->is_locked) <span class="lock">Locked</span> @endif
            @if (! $p->get('MAIN') && $f->matchday && $f->matchday <= 2) <span class="st warn">Needs a hand pick</span> @elseif (! $p->get('MAIN')) No tip (fewer than 2 games) @endif
          </span>
        </td>
        <td>@if ($p->get('MAIN'))<span class="tip {{ $p['MAIN']->result }}">{{ $p['MAIN']->selection }}</span> <span class="sub">{{ $p['MAIN']->odds ? number_format($p['MAIN']->odds, 2) : '–' }}</span>@else – @endif</td>
        <td class="hide-m">{{ $p->get('DC')?->selection ?? '–' }}</td>
        <td class="hide-m">{{ tip_text('OU25', $p->get('OU25')?->selection) }}</td>
        <td class="hide-m">{{ $p->get('BTTS')?->selection ?? '–' }}</td>
        <td class="hide-m n">{{ $p->get('MAIN')?->predicted_score ?? '–' }}</td>
        <td><a class="btn small line" href="{{ route('admin.tips.edit', $f) }}">{{ $f->kickoff_at->isPast() ? 'View' : 'Edit' }}</a></td>
      </tr>
    @empty
      <tr><td colspan="8">No matches here.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endsection
