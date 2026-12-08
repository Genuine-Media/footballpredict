@extends('admin.layout')
@section('title', 'Slips & booking codes')
@section('content')
<div class="chips">
  <a class="chip" href="{{ route('admin.slips') }}" @if ($day === 'today') aria-current="page" @endif>Today</a>
  <a class="chip" href="{{ route('admin.slips', ['day' => 'tomorrow']) }}" @if ($day === 'tomorrow') aria-current="page" @endif>Tomorrow</a>
</div>
<p class="lead">The engine builds each slip at 07:00 (Lagos). You check the picks and add the booking codes. A slip's legs lock one hour before its first kick-off.</p>
<div class="card scroll" style="margin-top:14px">
  <table class="t">
    <thead><tr><th>Slip</th><th>Odds</th><th>Codes</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
      @php($s = $r['slip'])
      <tr>
        <td><span class="m">{{ $r['name'] }}</span><span class="sub">{{ $s ? $s->legs->count().' '.($s->legs->count() === 1 ? 'pick' : 'picks') : 'Not built: no mix of the strongest picks fits' }}</span></td>
        <td class="n">{{ $s ? number_format($s->total_odds, 2) : '–' }}</td>
        <td class="n">{{ $s ? $s->codes->count().' of 3' : '–' }}</td>
        <td>
          @if (! $s) <span class="st">None</span>
          @elseif ($s->status !== 'published') <span class="st {{ $s->status === 'won' ? 'good' : 'bad' }}">Settled · {{ $s->status }}</span>
          @elseif (\App\Services\SlipService::locked($s)) <span class="st dark">Live · locked</span>
          @elseif ($s->codes->count() === 0) <span class="st warn">Live · no codes</span>
          @elseif ($s->codes->count() < 3) <span class="st">Live · codes {{ $s->codes->count() }}/3</span>
          @else <span class="st good">Ready</span>
          @endif
        </td>
        <td>@if ($s)<a class="btn small line" href="{{ route('admin.slips.show', $s) }}">Open</a>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
<form method="post" action="{{ route('admin.slips.build') }}" style="margin-top:14px">
  @csrf <input type="hidden" name="day" value="{{ $day }}">
  <button class="btn line" type="submit">Build {{ $day }}'s missing slips now</button>
  <span class="lead">Uses the latest tips. Slips that already exist are kept.</span>
</form>
@endsection
