@extends('admin.layout')
@section('title', $name)
@section('content')
<p class="lead">{{ lagos($slip->date, 'l j F') }} · total odds <b>{{ number_format($slip->total_odds, 2) }}</b> · bookmaker chance {{ $slip->implied_prob }}% ·
  @if ($slip->status !== 'published') settled: <b>{{ $slip->status }}</b> @elseif ($locked) locked (a leg kicks off within the hour) @else live on the site @endif
</p>
<div class="grid two">
  <section class="card pad">
    <h2>Picks</h2>
    <ol class="legs">
      @foreach ($slip->legs as $l)
        @php($f = $l->prediction->fixture)
        <li>
          <span class="ko">{{ lagos($f->kickoff_at, 'D H:i') }}</span>
          <span class="bd"><span class="m">{{ $f->home->name }} v {{ $f->away->name }}</span><span class="sub"><span class="code">{{ $f->league->code }}</span> {{ $l->prediction->market === 'MAIN' ? 'Main tip' : $l->prediction->market }}{{ $f->status === 'finished' ? ' · FT '.$f->ft_home.'-'.$f->ft_away : '' }}</span></span>
          <span class="tip {{ $l->result }}">{{ tip_text($l->prediction->market, $l->prediction->selection) }}</span>
          <span class="od">{{ number_format($l->odds_at_publish, 2) }}</span>
        </li>
      @endforeach
    </ol>
    @if (! $locked && $slip->status === 'published')
      <form method="post" action="{{ route('admin.slips.rebuild', $slip) }}" style="margin-top:14px" onsubmit="return confirm('Rebuild this slip from the latest tips? Its booking codes will be removed.')">
        @csrf <button class="btn danger" type="submit">Rebuild from the latest tips</button>
      </form>
    @endif
  </section>
  <section class="card pad">
    <h2>Booking codes</h2>
    <p class="lead">5 to 12 letters or numbers. A bookmaker without a code is hidden on the slip page.</p>
    @if ($me->can_('codes'))
      <form method="post" action="{{ route('admin.slips.codes', $slip) }}">
        @csrf
        <div class="codegrid">
          @foreach ($books as $key => $label)
            <label>{{ $label }}<input class="i" name="codes[{{ $key }}]" value="{{ old('codes.'.$key, $slip->codes->firstWhere('bookmaker', $key)?->code) }}" placeholder="Booking code" autocomplete="off" spellcheck="false" maxlength="12" aria-invalid="{{ $errors->has('codes.'.$key) ? 'true' : 'false' }}"></label>
          @endforeach
        </div>
        <div class="row" style="margin-top:14px"><button class="btn" type="submit">Save codes</button>
          <a class="btn line" href="{{ rtrim(config('footballpredict.site_url'), '/').\App\Services\SlipService::pagePath($slip->type) }}" target="_blank" rel="noopener">See it on the site ↗</a></div>
      </form>
      @foreach ($slip->codes as $c)
        <p class="sub">{{ $books[$c->bookmaker] ?? $c->bookmaker }} added by {{ $c->added_by ?? '–' }}, {{ lagos($c->added_at, 'j M H:i') }}</p>
      @endforeach
    @else
      <p class="ok-line">Your role can't add booking codes. An editor or super admin can.</p>
    @endif
  </section>
</div>
@endsection
