{{-- Bookmaker prices for one fixture, the tip highlighted. Needs $f (with predictions) and $odds from PredictionsController::oddsGrid. --}}
@php
  $p = $f->predictions->keyBy('market');
  $main = $p->get('MAIN');
  $cells = [
    ['1X2', $main && strlen($main->selection) === 1 ? $main : null, [['1', '1X2', '1'], ['X', '1X2', 'X'], ['2', '1X2', '2']]],
    ['Double Chance', $p->get('DC') ?? ($main && strlen($main->selection) === 2 ? $main : null), [['1X', 'DC', '1X'], ['12', 'DC', '12'], ['X2', 'DC', 'X2']]],
    ['Over / Under 2.5', $p->get('OU25'), [['Over 2.5', 'OU25', 'O'], ['Under 2.5', 'OU25', 'U']]],
    ['BTTS', $p->get('BTTS'), [['Yes', 'BTTS', 'GG'], ['No', 'BTTS', 'NG']]],
  ];
@endphp
<div class="markets">
  @foreach ($cells as [$title, $tip, $opts])
    <div class="mkt">
      <div class="mkt-h"><span>{{ $title }}</span>@if ($tip?->rating)<span class="pill {{ $tip->rating >= 3 ? 'gold' : '' }}">{{ rating_name($tip->rating) }}</span>@else<span class="muted">–</span>@endif</div>
      <div class="odds-row">
        @foreach ($opts as [$label, $m, $sel])
          <div class="oc {{ $tip && $tip->selection === $sel ? 'tip' : '' }}"><span>{{ $label }}</span><b>{{ odds_fmt($odds[$m][$sel] ?? null) }}</b></div>
        @endforeach
      </div>
    </div>
  @endforeach
</div>
