@extends('admin.layout')
@section('title', $f->home->name.' v '.$f->away->name)
@section('content')
<p class="lead"><span class="code">{{ $f->league->code }}</span> {{ $f->league->name }} · {{ lagos($f->kickoff_at, 'l j F, H:i') }} WAT · status <b>{{ $f->status }}</b>
  @if ($f->graded_by) · last decided by {{ $f->graded_by }} @endif</p>
@if ($disagree)
  <p class="issue"><strong>The feeds disagree.</strong> FootyStats says {{ $f->ft_home }}-{{ $f->ft_away }}; API-Football ended on {{ $f->live_home }}-{{ $f->live_away }}. Check the real result before saving.</p>
@elseif (in_array($f->status, ['postponed', 'abandoned']))
  <p class="issue"><strong>{{ ucfirst($f->status) }}.</strong> Void it so its picks leave the record, or keep it open if it will be replayed soon.</p>
@endif
<div class="grid two">
  <section class="card pad">
    <h2>Result</h2>
    <form method="post" action="{{ route('admin.grading.show', $f) }}">
      @csrf
      @if ($f->ft_home !== null)
        <label class="choice"><input type="radio" name="choice" value="footystats" checked><span><b>FootyStats score {{ $f->ft_home }}-{{ $f->ft_away }}</b><span>Grade every pick from this score.</span></span></label>
      @endif
      @if ($f->live_home !== null)
        <label class="choice"><input type="radio" name="choice" value="apifootball"><span><b>API-Football score {{ $f->live_home }}-{{ $f->live_away }}</b><span>Use the live feed's final score instead.</span></span></label>
      @endif
      <label class="choice"><input type="radio" name="choice" value="score" @checked($f->ft_home === null && $f->live_home === null)><span><b>Another score</b><span class="row" style="margin-top:6px"><input class="i" name="home" inputmode="numeric" style="width:70px" aria-label="Home goals" placeholder="{{ $f->home->name }}"> – <input class="i" name="away" inputmode="numeric" style="width:70px" aria-label="Away goals" placeholder="{{ $f->away->name }}"></span></span></label>
      <label class="choice"><input type="radio" name="choice" value="void"><span><b>Void</b><span>Postponed or abandoned: picks leave the record; a slip leg counts as odds 1.00.</span></span></label>
      @if (in_array($f->status, ['postponed', 'abandoned', 'scheduled', 'live']))
        <label class="choice"><input type="radio" name="choice" value="open"><span><b>Keep it open</b><span>Wait for a new date or a late result.</span></span></label>
      @endif
      <label class="f"><span>Reason (shown on the Results page)</span><textarea class="i" name="note" maxlength="300" placeholder="e.g. Abandoned at 1-0 after 60 minutes (floodlight failure)">{{ old('note', $f->grading_note) }}</textarea></label>
      <button class="btn" type="submit" style="margin-top:14px">Save result</button>
      <p class="lead">Saving updates the Results page, the slips and our hit rates. Later FootyStats imports won't overwrite it.</p>
    </form>
  </section>
  <section class="card pad">
    <h2>Picks on this match</h2>
    <table class="t"><tbody>
      @foreach ($f->predictions->sortBy(fn ($p) => array_search($p->market, ['MAIN', 'DC', 'OU25', 'BTTS', 'CS', 'FAV'])) as $p)
        <tr><td>{{ ['MAIN' => 'Main tip', 'DC' => 'Double chance', 'OU25' => 'O/U 2.5', 'BTTS' => 'GG / NG', 'CS' => 'Score', 'FAV' => 'Homepage 1X2'][$p->market] ?? $p->market }}</td>
          <td><span class="tip {{ $p->result }}">{{ tip_text($p->market, $p->selection) }}</span></td><td class="n">{{ $p->odds ? number_format($p->odds, 2) : '–' }}</td><td>{{ $p->result ?? 'not settled' }}</td></tr>
      @endforeach
    </tbody></table>
  </section>
</div>
@endsection
