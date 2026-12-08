@extends('admin.layout')
@section('title', 'Settings')
@section('content')
<div class="grid two">
  <div style="display:flex;flex-direction:column;gap:14px">
    <section class="card pad" aria-labelledby="feed-h">
      <h2 id="feed-h">Data feeds</h2>
      <p class="lead">API keys are kept on the server (.env) and never shown here.</p>
      @foreach ($feeds as $fd)
        <div class="log" style="align-items:center">
          <span class="st {{ $fd['configured'] && ! $fd['error'] ? 'good' : 'bad' }}">{{ $fd['configured'] ? ($fd['error'] ? 'Error' : 'On') : 'No key' }}</span>
          <span class="txt"><b>{{ $fd['name'] }}</b><span class="sub">{{ $fd['what'] }} · {{ $fd['state'] }}</span>@if ($fd['error'])<span class="sub" style="color:#B42318">{{ \Illuminate\Support\Str::limit($fd['error'], 160) }}</span>@endif</span>
          <form method="post" action="{{ route('admin.settings.check', $fd['key']) }}">@csrf<button class="btn small line" type="submit">Check now</button></form>
        </div>
      @endforeach
    </section>
    <section class="card pad" aria-labelledby="rules-h">
      <h2 id="rules-h">Prediction rules</h2>
      <form method="post" action="{{ route('admin.settings.rules') }}">
        @csrf
        <label class="f"><span>Lock tips before kick-off</span><select class="i" name="lock">@foreach ([30 => '30 minutes before', 60 => '1 hour before', 120 => '2 hours before'] as $v => $l)<option value="{{ $v }}" @selected($rules['lock'] === $v)>{{ $l }}</option>@endforeach</select></label>
        <label class="f"><span>Refresh tips and odds</span><select class="i" name="refresh">@foreach ([1 => 'Every hour', 2 => 'Every 2 hours', 4 => 'Every 4 hours'] as $v => $l)<option value="{{ $v }}" @selected($rules['refresh'] === $v)>{{ $l }}</option>@endforeach</select></label>
        <label class="f"><span>Homepage top picks: odds between</span><span class="row"><input class="i" name="min" inputmode="decimal" value="{{ number_format($rules['min'], 2) }}" style="width:100px" aria-label="Lowest odds"> and <input class="i" name="max" inputmode="decimal" value="{{ number_format($rules['max'], 2) }}" style="width:100px" aria-label="Highest odds"></span></label>
        <label class="f"><span>Sure and odds pages use picks rated</span><select class="i" name="rated"><option value="3" @selected($rules['rated'] === 3)>High or Very High</option><option value="4" @selected($rules['rated'] === 4)>Very High only</option></select></label>
        <button class="btn" type="submit" style="margin-top:14px">Save rules</button>
      </form>
    </section>
  </div>
  <div style="display:flex;flex-direction:column;gap:14px">
    <section class="card pad" aria-labelledby="sec-h">
      <h2 id="sec-h">Admin sign-in security</h2>
      <p class="lead">Two-step sign-in is required for every admin. Optionally, allow only some networks (IP addresses) to open the admin. Your IP now: <b>{{ request()->ip() }}</b>.</p>
      <form method="post" action="{{ route('admin.settings.security') }}">
        @csrf
        <label class="f"><span>IP allowlist (comma-separated; empty = any network)</span><input class="i" name="allowlist" value="{{ $allowlist }}" placeholder="e.g. 102.89.0.10, 41.58.0.22"></label>
        <button class="btn line" type="submit" style="margin-top:14px">Save</button>
      </form>
    </section>
  </div>
</div>
<div style="margin-top:14px">
  <section class="card pad" aria-labelledby="lgs-h">
    <h2 id="lgs-h">Leagues we cover</h2>
    <p class="lead">{{ $leagues->where('is_active', true)->count() }} leagues have tips · {{ $leagues->where('is_featured', true)->count() }} on the homepage · {{ $leagues->where('has_previews', true)->count() }} with auto previews (coming next).</p>
    <form method="post" action="{{ route('admin.settings.leagues') }}">
      @csrf
      <div class="scroll"><table class="t">
        <thead><tr><th>League</th><th>Tips</th><th>Homepage</th><th>Previews</th><th>FootyStats season</th></tr></thead>
        <tbody>
          @foreach ($leagues as $l)
            <tr>
              <td><span class="code">{{ $l->code }}</span> <span class="m">{{ $l->name }}</span><span class="sub">{{ $l->footystats_name ? 'FootyStats: '.$l->footystats_name : ($l->footystats_season_id ? 'Season set by hand' : 'Not matched in FootyStats yet') }}</span></td>
              <td><input type="checkbox" name="active[{{ $l->id }}]" value="1" @checked($l->is_active) aria-label="{{ $l->name }} tips"></td>
              <td><input type="checkbox" name="featured[{{ $l->id }}]" value="1" @checked($l->is_featured) aria-label="{{ $l->name }} on the homepage"></td>
              <td><input type="checkbox" name="previews[{{ $l->id }}]" value="1" @checked($l->has_previews) aria-label="{{ $l->name }} auto previews"></td>
              <td><input class="i" name="season[{{ $l->id }}]" value="{{ $l->footystats_season_id }}" inputmode="numeric" style="width:110px;min-height:36px" aria-label="{{ $l->name }} FootyStats season ID"></td>
            </tr>
          @endforeach
        </tbody>
      </table></div>
      <button class="btn" type="submit" style="margin-top:14px">Save leagues</button>
    </form>
  </section>
</div>
@endsection
