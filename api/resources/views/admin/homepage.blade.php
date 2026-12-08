@extends('admin.layout')
@section('title', 'Homepage Prediction Manager')
@section('desc', 'Choose the Top Match with its expert analysis, the Best Bets and the day\'s Top Predictions. The homepage then fills its list with the day\'s strongest tips at odds 1.15–1.65: 10 matches Monday to Thursday, 15 Friday to Sunday.')
@section('aside')
  <form class="date-card" method="get" action="{{ route('admin.homepage') }}"><label for="hp-date">Date</label><input id="hp-date" class="in" type="date" name="date" value="{{ $date }}" onchange="this.form.submit()"></form>
@endsection
@section('content')
@php($total = ($top ? 1 : 0) + $best->count() + $list->count())
<div class="stats">
  <div class="stat"><div class="k">Fixtures</div><div class="v">{{ $options->count() }}</div><div class="s">{{ lagos($date, 'l j F') }}</div></div>
  <div class="stat"><div class="k">Selected</div><div class="v">{{ $total }}</div><div class="s">{{ $total ? 'Live on the homepage' : 'Engine tips only' }}</div></div>
  <div class="stat"><div class="k">Best Bets</div><div class="v">{{ $best->count() }}</div><div class="s">4–5 recommended</div></div>
  <div class="stat"><div class="k">Top Predictions</div><div class="v">{{ $list->count() }}</div><div class="s">The homepage lists {{ $count }} matches on {{ lagos($date, 'l') }}s</div></div>
</div>

<section class="card">
  <div class="card-h">
    <div><p class="eyebrow">Homepage SEO</p><h2>Search title, intro and footer article</h2>
      <p>The homepage's search title and description, its heading and intro, and the long article at the bottom of the page.
        @if ($seo && ! $seo->isEmpty())Changed here{{ $seo->body ? ', footer article included' : '' }}{{ $seo->updated_by ? ' — last saved by '.$seo->updated_by.', '.lagos($seo->updated_at, 'j M Y, H:i') : '' }}.@else The site's own text is in use.@endif</p></div>
    <a class="btn primary" href="{{ route('admin.seo.edit', ['path' => '/']) }}">Edit homepage SEO &amp; footer article</a>
  </div>
</section>

@if ($options->isEmpty())
  <section class="card"><div class="empty"><b>No fixtures on this date</b>Pick another date, or check the import in Settings.</div></section>
@else
<form method="post" action="{{ route('admin.homepage') }}" id="hp-form">
  @csrf
  <input type="hidden" name="date" value="{{ $date }}">

  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Featured</p><h2>Top Match Prediction</h2><p>The single expert-led featured match for this date. It leads the homepage and its analysis shows on the match page.</p></div></div>
    <div class="card-b">
      @include('admin.partials.pick-row', ['name' => 'top', 'n' => 1, 'pick' => $top, 'options' => $options, 'removable' => false])
      <div class="analysis">
        <div class="card-h"><div><h2 style="font-size:16px">Expert Match Analysis</h2><p>Editorial analysis attached to the Top Match.</p></div><span class="pill {{ $analysis?->isPublished() ? 'green' : ($analysis ? 'amber' : 'gold') }}">{{ $analysis ? ($analysis->isPublished() ? 'Published' : 'Draft') : 'New analysis' }}</span></div>
        <div class="card-b">
          <div class="grid g2">
            <label class="field"><span>Analyst / Tipster</span>
              <select class="sel" name="analysis[analyst]">
                @foreach ($analysts as $u)<option value="{{ $u->id }}" @selected(($analysis?->analyst_id ?? $me->id) === $u->id)>{{ $u->name }} — {{ $u->roleName() }}</option>@endforeach
              </select>
            </label>
            <label class="field"><span>Headline</span><input class="in" name="analysis[headline]" maxlength="160" value="{{ old('analysis.headline', $analysis?->headline) }}" placeholder="e.g. Arsenal backed to edge Crystal Palace"></label>
          </div>
          <label class="field" style="margin-top:14px"><span>Short summary</span><textarea class="in" name="analysis[summary]" rows="2" placeholder="Brief expert overview shown on the homepage">{{ old('analysis.summary', $analysis?->summary) }}</textarea></label>
          <label class="field" style="margin-top:14px"><span>Full expert analysis</span><textarea class="in" name="analysis[body]" rows="6" placeholder="Detailed match analysis, reasoning, form and the prediction explained">{{ old('analysis.body', $analysis?->body) }}</textarea></label>
          <div class="grid g2" style="margin-top:14px">
            @foreach (['key_stats' => ['Key stats', 'The numbers that matter'], 'team_news' => ['Team news', 'Injuries, suspensions, likely line-ups'], 'tactical' => ['Tactical view', 'How the sides are likely to set up'], 'risk_note' => ['Risk note', 'What could make this tip lose']] as $k => [$label, $ph])
              <label class="field"><span>{{ $label }}</span><textarea class="in" name="analysis[{{ $k }}]" rows="3" placeholder="{{ $ph }}">{{ old('analysis.'.$k, $analysis?->{$k}) }}</textarea></label>
            @endforeach
          </div>
          <div class="row-actions"><button class="btn ghost" type="submit" name="action" value="draft">Save draft</button><button class="btn primary" type="submit" name="action" value="publish">Publish analysis</button></div>
        </div>
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Free expert tips</p><h2>Best Bets Today</h2><p>The 4–5 strongest picks for the day. They replace the automatic "Free Expert Tips" cards.</p></div><button class="btn ghost sm" type="button" data-add="best">Add Best Bet</button></div>
    <div class="card-b" data-list="best" data-max="{{ \App\Models\HomepagePick::LIMITS['best'] }}">
      @foreach ($best as $i => $p)@include('admin.partials.pick-row', ['name' => "best[{$i}]", 'n' => $i + 1, 'pick' => $p, 'options' => $options, 'removable' => true])@endforeach
    </div>
  </section>

  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Homepage list</p><h2>Today's Top Predictions</h2><p>Shown first on the homepage, in this order. The day's strongest other tips at odds 1.15–1.65 follow them, up to {{ $count }} matches in all.</p></div><button class="btn ghost sm" type="button" data-add="pick">Add Prediction</button></div>
    <div class="card-b" data-list="pick" data-max="{{ \App\Models\HomepagePick::LIMITS['pick'] }}">
      @foreach ($list as $i => $p)@include('admin.partials.pick-row', ['name' => "pick[{$i}]", 'n' => $i + 1, 'pick' => $p, 'options' => $options, 'removable' => true])@endforeach
    </div>
  </section>

  <div class="savebar"><b>{{ lagos($date, 'D j M Y') }}</b><span class="muted">Saves every homepage selection for this date and puts it live. Picks become the match's tip, locked and marked "Checked by {{ $me->name }}".</span><button class="btn primary" type="submit" name="action" value="publish">Save &amp; Publish</button></div>
</form>

<template id="row-tpl">@include('admin.partials.pick-row', ['name' => '__NAME__', 'n' => '__N__', 'pick' => null, 'options' => $options, 'removable' => true])</template>
@endif
@endsection

@push('scripts')
<script>
(function () {
  var FIX = {!! json_encode($options->keyBy('id')->map(fn ($o) => ['odds' => $o['odds'], 'tip' => $o['tip']])) !!}
  var TIPS = { MAIN: [['1', '1'], ['X', 'X'], ['2', '2']], DC: [['1X', '1X'], ['12', '12'], ['X2', 'X2']], OU25: [['O', 'Over 2.5'], ['U', 'Under 2.5']], BTTS: [['GG', 'Yes'], ['NG', 'No']] }
  var BOOK = { MAIN: '1X2', DC: 'DC', OU25: 'OU25', BTTS: 'BTTS' }
  function price(row) {
    var f = FIX[row.querySelector('[data-fixture]').value], m = row.querySelector('[data-market]').value, s = row.querySelector('[data-tip]').value
    var o = f && f.odds && f.odds[BOOK[m]] && f.odds[BOOK[m]][s]
    if (o) row.querySelector('[data-odds]').value = Number(o).toFixed(2)
  }
  function fillTips(row, keep) {
    var m = row.querySelector('[data-market]').value, sel = row.querySelector('[data-tip]'), score = row.querySelector('[data-score]')
    var cs = m === 'CS'
    sel.disabled = cs; sel.hidden = cs; score.disabled = !cs; score.hidden = !cs
    var cur = keep ? sel.getAttribute('data-current') : sel.value
    sel.innerHTML = ''
    ;(TIPS[m] || []).forEach(function (t) { var o = document.createElement('option'); o.value = t[0]; o.textContent = t[1]; if (t[0] === cur) o.selected = true; sel.appendChild(o) })
  }
  function init(row) {
    fillTips(row, true)
    row.querySelector('[data-fixture]').addEventListener('change', function () {
      var f = FIX[this.value]
      if (f && f.tip) {
        row.querySelector('[data-market]').value = f.tip.market
        row.querySelector('[data-tip]').setAttribute('data-current', f.tip.selection)
        fillTips(row, true)
        if (f.tip.rating) row.querySelector('[data-rating]').value = f.tip.rating
      }
      price(row)
    })
    row.querySelector('[data-market]').addEventListener('change', function () { fillTips(row, false); price(row) })
    row.querySelector('[data-tip]').addEventListener('change', function () { price(row) })
    var rm = row.querySelector('[data-remove]')
    if (rm) rm.addEventListener('click', function () { var list = row.parentNode; row.remove(); renumber(list) })
  }
  function renumber(list) {
    var slot = list.getAttribute('data-list')
    list.querySelectorAll('[data-row]').forEach(function (row, i) {
      row.querySelector('[data-n]').textContent = i + 1
      row.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/^\w+\[\d+\]/, slot + '[' + i + ']') })
    })
  }
  document.querySelectorAll('[data-row]').forEach(init)
  document.querySelectorAll('[data-add]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var slot = btn.getAttribute('data-add'), list = document.querySelector('[data-list="' + slot + '"]')
      var n = list.querySelectorAll('[data-row]').length
      if (n >= Number(list.getAttribute('data-max'))) { btn.textContent = 'List full'; return }
      var html = document.getElementById('row-tpl').innerHTML.replace(/__NAME__/g, slot + '[' + n + ']').replace(/__N__/g, n + 1)
      var tmp = document.createElement('div'); tmp.innerHTML = html.trim()
      var row = tmp.firstElementChild; list.appendChild(row); init(row)
    })
  })
})()
</script>
@endpush
