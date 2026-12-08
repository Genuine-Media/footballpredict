@extends('admin.layout')
@section('title', 'Grading')
@section('desc', 'Matches are graded at the final whistle from API-Football\'s score, then FootyStats confirms it. A match needs a decision when the two disagree, or when it is postponed or abandoned. Last 7 days.')
@section('content')
<div class="stats">
  @foreach (['decide' => 'Needs a decision', 'graded' => 'Graded', 'open' => 'Not finished', 'all' => 'All'] as $k => $label)
    <a class="stat {{ $filter === $k ? 'on' : '' }} {{ $k === 'decide' && $counts[$k] ? 'warn' : '' }}" href="{{ route('admin.grading', ['filter' => $k]) }}"><div class="k">{{ $label }}</div><div class="v">{{ $counts[$k] }}</div></a>
  @endforeach
</div>
<section class="card">
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Match</th><th class="num">Score</th><th>Main tip</th><th>Result</th><th></th></tr></thead>
      <tbody>
      @forelse ($fixtures as $f)
        @php($main = $f->predictions->firstWhere('market', 'MAIN'))
        @php($kind = \App\Services\GradingQueue::kind($f))
        <tr>
          <td><b>{{ $f->home->name }} v {{ $f->away->name }}</b>
            <span class="sub">{{ $f->league->name }} · {{ lagos($f->kickoff_at, 'D j M H:i') }}
              @if (\App\Services\GradingQueue::disagree($f)) · FootyStats {{ $f->ft_home }}-{{ $f->ft_away }}, API-Football {{ $f->live_home }}-{{ $f->live_away }} @endif
              @if (in_array($f->status, ['postponed', 'abandoned'])) · {{ ucfirst($f->status) }} @endif
              @if ($f->graded_by) · decided by {{ $f->graded_by }} @endif
            </span></td>
          <td class="num"><b>{{ $f->ft_home !== null ? $f->ft_home.'-'.$f->ft_away : ($f->live_home !== null ? $f->live_home.'-'.$f->live_away : '–') }}</b>@if ($f->ft_home === null && $f->live_home !== null)<span class="sub">live feed</span>@elseif ($f->grading_status === 'decided')<span class="sub">admin</span>@elseif ($f->result_source === 'live')<span class="sub">at the whistle · FootyStats to confirm</span>@elseif ($f->result_source === 'footystats')<span class="sub">FootyStats</span>@endif</td>
          <td>@if ($main)<span class="pill gold">{{ tip_text('MAIN', $main->selection) }}</span>@else<span class="muted">–</span>@endif</td>
          <td>
            @if ($kind === 'decide') <span class="pill red">Needs a decision</span>
            @elseif ($kind === 'open') <span class="pill">{{ $f->grading_status === 'open' ? 'Kept open' : 'Not finished' }}</span>
            @elseif ($main?->result) <span class="pill {{ $main->result === 'won' ? 'green' : ($main->result === 'lost' ? 'red' : '') }}">{{ ucfirst($main->result) }}</span>
            @else <span class="pill">Graded</span> @endif
          </td>
          <td style="text-align:right"><a class="btn {{ $kind === 'decide' ? 'primary' : 'ghost' }} sm" href="{{ route('admin.grading.show', $f) }}">{{ $kind === 'decide' ? 'Decide' : 'Open' }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5"><div class="empty"><b>{{ $filter === 'decide' ? 'Nothing needs a decision' : 'No matches here' }}</b>{{ $filter === 'decide' ? 'Every finished match agrees across both feeds.' : 'Nothing in the last 7 days.' }}</div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>
@endsection
