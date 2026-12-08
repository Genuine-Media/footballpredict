@extends('admin.layout')
@section('title', $name)
@section('desc'){{ lagos($slip->date, 'l j F') }} · {{ $slip->status !== 'published' ? 'Settled: '.$slip->status : ($locked ? 'Locked: a leg kicks off within the hour' : 'Live on the site') }}@endsection
@section('aside')
  <div style="display:flex;gap:8px"><a class="btn ghost" href="{{ route('admin.slips') }}">← All slips</a><a class="btn ghost" href="{{ rtrim(config('footballpredict.site_url'), '/').\App\Services\SlipService::pagePath($slip->type) }}" target="_blank" rel="noopener">View on site ↗</a></div>
@endsection
@section('content')
<div class="stats">
  <div class="stat"><div class="k">Total odds</div><div class="v">{{ number_format($slip->total_odds, 2) }}</div></div>
  <div class="stat"><div class="k">Picks</div><div class="v">{{ $slip->legs->count() }}</div></div>
  <div class="stat"><div class="k">Bookmaker chance</div><div class="v">{{ $slip->implied_prob }}%</div></div>
  <div class="stat"><div class="k">Booking codes</div><div class="v">{{ $slip->codes->count() }}/{{ count($books) }}</div></div>
</div>
<div class="grid g2" style="align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Package selections</p><h2>{{ $slip->legs->count() }} {{ $slip->legs->count() === 1 ? 'pick' : 'picks' }}</h2></div>
      @if (! $locked && $slip->status === 'published')
        <form method="post" action="{{ route('admin.slips.rebuild', $slip) }}" onsubmit="return confirm('Rebuild this slip from the latest tips? Its booking codes will be removed.')">@csrf <button class="btn danger sm" type="submit">Rebuild</button></form>
      @endif
    </div>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Kick-off</th><th>Match</th><th>Tip</th><th class="num">Odds</th></tr></thead>
        <tbody>
          @foreach ($slip->legs as $l)
            @php($f = $l->prediction->fixture)
            <tr>
              <td>{{ lagos($f->kickoff_at, 'D H:i') }}</td>
              <td><b>{{ $f->home->name }} v {{ $f->away->name }}</b><span class="sub">{{ $f->league->name }}{{ $f->status === 'finished' ? ' · FT '.$f->ft_home.'-'.$f->ft_away : '' }}</span></td>
              <td><span class="pill {{ $l->result === 'won' ? 'green' : ($l->result === 'lost' ? 'red' : 'gold') }}">{{ \App\Services\ManualTips::MARKETS[$l->prediction->market] ?? $l->prediction->market }} · {{ tip_text($l->prediction->market, $l->prediction->selection) }}</span></td>
              <td class="num"><b>{{ number_format($l->odds_at_publish, 2) }}</b></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Booking codes</p><h2>Bookmakers</h2><p>5 to 12 letters or numbers. A bookmaker without a code is hidden on the slip page.</p></div></div>
    <div class="card-b">
      @if ($me->can_('codes'))
        <form method="post" action="{{ route('admin.slips.codes', $slip) }}">
          @csrf
          <div class="stack">
            @foreach ($books as $key => $label)
              @php($c = $slip->codes->firstWhere('bookmaker', $key))
              <label class="field"><span>{{ $label }}</span>
                <input class="in" name="codes[{{ $key }}]" value="{{ old('codes.'.$key, $c?->code) }}" placeholder="Booking code" autocomplete="off" spellcheck="false" maxlength="12" style="text-transform:uppercase" aria-invalid="{{ $errors->has('codes.'.$key) ? 'true' : 'false' }}">
                @if ($c)<small>Added by {{ $c->added_by ?? '–' }}, {{ lagos($c->added_at, 'j M H:i') }}</small>@endif
              </label>
            @endforeach
          </div>
          <div class="row-actions"><button class="btn primary" type="submit">Save codes</button></div>
        </form>
      @else
        <p class="muted">Your role can't add booking codes. An editor or super admin can.</p>
      @endif
    </div>
  </section>
</div>
@endsection
