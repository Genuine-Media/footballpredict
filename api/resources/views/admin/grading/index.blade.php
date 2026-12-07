@extends('admin.layout')
@section('title', 'Grading results')
@section('content')
<p class="lead">Full-time scores come from FootyStats and are checked against API-Football. A match lands in "Needs a decision" when the two disagree, or when it is postponed or abandoned. Last 7 days.</p>
<div class="chips">
  @foreach (['decide' => 'Needs a decision', 'graded' => 'Graded', 'open' => 'Not finished', 'all' => 'All'] as $k => $label)
    <a class="chip" href="{{ route('admin.grading', ['filter' => $k]) }}" @if ($filter === $k) aria-current="page" @endif>{{ $label }} <span>{{ $counts[$k] }}</span></a>
  @endforeach
</div>
<div class="card scroll" style="margin-top:14px">
  <table class="t">
    <thead><tr><th>Match</th><th>Score</th><th>Tip</th><th>Result</th><th></th></tr></thead>
    <tbody>
    @forelse ($fixtures as $f)
      @php($main = $f->predictions->firstWhere('market', 'MAIN'))
      @php($kind = \App\Services\GradingQueue::kind($f))
      <tr>
        <td><span class="code">{{ $f->league->code }}</span> <span class="m">{{ $f->home->name }} v {{ $f->away->name }}</span>
          <span class="sub">{{ lagos($f->kickoff_at, 'D j M H:i') }}
            @if (\App\Services\GradingQueue::disagree($f)) · FootyStats {{ $f->ft_home }}-{{ $f->ft_away }}, API-Football {{ $f->live_home }}-{{ $f->live_away }} @endif
            @if (in_array($f->status, ['postponed', 'abandoned'])) · {{ ucfirst($f->status) }} @endif
            @if ($f->graded_by) · decided by {{ $f->graded_by }} @endif
          </span></td>
        <td class="n">{{ $f->ft_home !== null ? $f->ft_home.'-'.$f->ft_away : ($f->live_home !== null ? $f->live_home.'-'.$f->live_away.' (live feed)' : '–') }}</td>
        <td>@if ($main)<span class="tip {{ $main->result }}">{{ $main->selection }}</span>@else – @endif</td>
        <td>
          @if ($kind === 'decide') <span class="st warn">Needs a decision</span>
          @elseif ($kind === 'open') <span class="st">{{ $f->grading_status === 'open' ? 'Kept open' : 'Not finished' }}</span>
          @elseif ($main?->result) <span class="st {{ $main->result === 'won' ? 'good' : ($main->result === 'lost' ? 'bad' : '') }}">{{ ucfirst($main->result) }}</span>
          @else <span class="st">Graded</span> @endif
        </td>
        <td><a class="btn small {{ $kind === 'decide' ? '' : 'line' }}" href="{{ route('admin.grading.show', $f) }}">{{ $kind === 'decide' ? 'Decide' : 'Open' }}</a></td>
      </tr>
    @empty
      <tr><td colspan="5">{{ $filter === 'decide' ? 'Nothing needs a decision. Every finished match agrees across both feeds.' : 'No matches here.' }}</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endsection
