{{-- One homepage pick row. $name = form name prefix (e.g. best[0]), $n = number shown, $pick = HomepagePick|null, $options = fixtures, $removable --}}
@php
  $fx = $pick?->fixture_id;
  $mk = $pick?->market ?? 'MAIN';
  $sel = $pick?->selection;
@endphp
<div class="pick-row" data-row>
  <span class="n" data-n>{{ $n }}</span>
  <select class="sel sm" name="{{ $name }}[fixture]" data-fixture aria-label="Match">
    <option value="">Select match…</option>
    @foreach ($options->groupBy('league') as $league => $list)
      <optgroup label="{{ $league }}">
        @foreach ($list as $o)<option value="{{ $o['id'] }}" @selected($fx === $o['id'])>{{ $o['label'] }}{{ $o['started'] ? ' (started)' : '' }}</option>@endforeach
      </optgroup>
    @endforeach
  </select>
  <select class="sel sm" name="{{ $name }}[market]" data-market aria-label="Market">
    @foreach (\App\Services\ManualTips::MARKETS as $k => $label)<option value="{{ $k }}" @selected($mk === $k)>{{ $label }}</option>@endforeach
  </select>
  <span data-tipwrap>
    <select class="sel sm" name="{{ $name }}[selection]" data-tip data-current="{{ $sel }}" aria-label="Tip" @disabled($mk === 'CS')></select>
    <input class="in sm" name="{{ $name }}[selection]" data-score placeholder="2-1" value="{{ $mk === 'CS' ? $sel : '' }}" aria-label="Score" @disabled($mk !== 'CS') @if ($mk !== 'CS') hidden @endif>
  </span>
  <input class="in sm" name="{{ $name }}[odds]" data-odds value="{{ $pick?->odds ? number_format($pick->odds, 2) : '' }}" placeholder="Odds" inputmode="decimal" aria-label="Odds">
  <select class="sel sm" name="{{ $name }}[rating]" data-rating aria-label="Rating">
    <option value="">Rating…</option>
    @foreach (\App\Services\ManualTips::RATINGS as $k => $label)<option value="{{ $k }}" @selected($pick?->rating === $k)>{{ $label }}</option>@endforeach
  </select>
  @if ($removable)<button class="btn danger sm" type="button" data-remove>Remove</button>@else<span></span>@endif
</div>
