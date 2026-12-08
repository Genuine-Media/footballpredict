@extends('admin.layout')
@section('title', $f->home->name.' v '.$f->away->name)
@section('desc'){{ $f->league->name }} · {{ lagos($f->kickoff_at, 'l j F, H:i') }} WAT · status {{ $f->status }}{{ $f->graded_by ? ' · last decided by '.$f->graded_by : '' }}@endsection
@section('aside')<a class="btn ghost" href="{{ route('admin.grading') }}">← Grading</a>@endsection
@section('content')
@if ($disagree)
  <p class="toast err"><b>The feeds disagree.</b> FootyStats says {{ $f->ft_home }}-{{ $f->ft_away }}; API-Football ended on {{ $f->live_home }}-{{ $f->live_away }}. Check the real result before saving.</p>
@elseif (in_array($f->status, ['postponed', 'abandoned']))
  <p class="toast err"><b>{{ ucfirst($f->status) }}.</b> Void it so its picks leave the record, or keep it open if it will be replayed soon.</p>
@endif
<div class="grid g2" style="align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Decision</p><h2>Result</h2></div></div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.grading.show', $f) }}" class="stack">
        @csrf
        @if ($f->ft_home !== null)
          <label class="check"><input type="radio" name="choice" value="footystats" checked> <span><b>FootyStats score {{ $f->ft_home }}-{{ $f->ft_away }}</b> · grade every pick from this score</span></label>
        @endif
        @if ($f->live_home !== null)
          <label class="check"><input type="radio" name="choice" value="apifootball"> <span><b>API-Football score {{ $f->live_home }}-{{ $f->live_away }}</b> · use the live feed's final score</span></label>
        @endif
        <div class="check" style="flex-wrap:wrap"><input type="radio" name="choice" value="score" id="ch-score" @checked($f->ft_home === null && $f->live_home === null)> <label for="ch-score"><b>Another score</b></label>
          <input class="in sm" name="home" inputmode="numeric" style="width:70px" aria-label="{{ $f->home->name }} goals" placeholder="Home"> – <input class="in sm" name="away" inputmode="numeric" style="width:70px" aria-label="{{ $f->away->name }} goals" placeholder="Away"></div>
        <label class="check"><input type="radio" name="choice" value="void"> <span><b>Void</b> · postponed or abandoned: picks leave the record; a slip leg counts as odds 1.00</span></label>
        @if (in_array($f->status, ['postponed', 'abandoned', 'scheduled', 'live']))
          <label class="check"><input type="radio" name="choice" value="open"> <span><b>Keep it open</b> · wait for a new date or a late result</span></label>
        @endif
        <label class="field"><span>Reason (shown on the match page and Results)</span><textarea class="in" name="note" maxlength="300" placeholder="e.g. Abandoned at 1-0 after 60 minutes (floodlight failure)">{{ old('note', $f->grading_note) }}</textarea></label>
        <div><button class="btn primary" type="submit">Save result</button></div>
        <p class="muted" style="margin:0;font-size:12px">Saving updates the Results page, the slips and our hit rates. Later FootyStats imports won't overwrite it.</p>
      </form>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Picks</p><h2>On this match</h2></div></div>
    <div class="tbl-wrap"><table class="tbl"><tbody>
      @foreach ($f->predictions->sortBy(fn ($p) => array_search($p->market, ['MAIN', 'DC', 'OU25', 'BTTS', 'CS', 'FAV'])) as $p)
        <tr><td>{{ ['MAIN' => 'Main tip', 'DC' => 'Double Chance', 'OU25' => 'Over/Under 2.5', 'BTTS' => 'BTTS', 'CS' => 'Correct Score', 'FAV' => 'Homepage 1X2'][$p->market] ?? $p->market }}</td>
          <td><span class="pill {{ $p->result === 'won' ? 'green' : ($p->result === 'lost' ? 'red' : 'gold') }}">{{ tip_text($p->market, $p->selection) }}</span></td><td class="num">{{ odds_fmt($p->odds) }}</td><td class="muted">{{ $p->result ?? 'not settled' }}</td></tr>
      @endforeach
    </tbody></table></div>
  </section>
</div>
@endsection
