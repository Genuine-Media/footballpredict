@extends('admin.layout')
@section('title', 'Settings')
@section('desc', 'Data feeds, prediction rules and who can reach the admin. API keys stay on the server (.env) and are never shown here.')
@section('content')
<div class="grid g2" style="align-items:start">
  <div class="stack">
    <section class="card">
      <div class="card-h"><div><p class="eyebrow">Data</p><h2>Data feeds</h2></div></div>
      <table class="tbl"><tbody>
        @foreach ($feeds as $fd)
          <tr>
            <td style="width:90px"><span class="pill {{ $fd['configured'] && ! $fd['error'] ? 'green' : 'red' }}">{{ $fd['configured'] ? ($fd['error'] ? 'Error' : 'On') : 'No key' }}</span></td>
            <td><b>{{ $fd['name'] }}</b><span class="sub">{{ $fd['what'] }} · {{ $fd['state'] }}</span>@if ($fd['error'])<span class="sub" style="color:var(--red)">{{ \Illuminate\Support\Str::limit($fd['error'], 160) }}</span>@endif</td>
            <td style="text-align:right"><form method="post" action="{{ route('admin.settings.check', $fd['key']) }}">@csrf<button class="btn ghost sm" type="submit">Check now</button></form></td>
          </tr>
        @endforeach
      </tbody></table>
    </section>
    <section class="card">
      <div class="card-h"><div><p class="eyebrow">Access</p><h2>Admin sign-in security</h2><p>Optionally allow only some networks (IP addresses) to open the admin. Your IP now: <b>{{ request()->ip() }}</b>.</p></div></div>
      <div class="card-b">
        <form method="post" action="{{ route('admin.settings.security') }}" class="stack">
          @csrf
          <label class="field"><span>IP allowlist (comma-separated; empty = any network)</span><input class="in" name="allowlist" value="{{ $allowlist }}" placeholder="e.g. 102.89.0.10, 41.58.0.22"></label>
          <div><button class="btn ghost" type="submit">Save allowlist</button></div>
        </form>
      </div>
    </section>
  </div>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Engine</p><h2>Prediction rules</h2></div></div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.settings.rules') }}" class="stack">
        @csrf
        <label class="field"><span>Lock tips before kick-off</span><select class="sel" name="lock">@foreach ([30 => '30 minutes before', 60 => '1 hour before', 120 => '2 hours before'] as $v => $l)<option value="{{ $v }}" @selected($rules['lock'] === $v)>{{ $l }}</option>@endforeach</select></label>
        <label class="field"><span>Refresh tips and odds from FootyStats</span><select class="sel" name="refresh">@foreach ([1 => 'Every hour', 2 => 'Every 2 hours', 4 => 'Every 4 hours'] as $v => $l)<option value="{{ $v }}" @selected($rules['refresh'] === $v)>{{ $l }}</option>@endforeach</select></label>
        <div class="field"><span>Homepage top 1X2 picks: odds between</span><span style="display:flex;gap:10px;align-items:center"><input class="in" name="min" inputmode="decimal" value="{{ number_format($rules['min'], 2) }}" style="width:110px" aria-label="Lowest odds"> and <input class="in" name="max" inputmode="decimal" value="{{ number_format($rules['max'], 2) }}" style="width:110px" aria-label="Highest odds"></span></div>
        <label class="field"><span>Sure and odds pages use picks rated</span><select class="sel" name="rated"><option value="3" @selected($rules['rated'] === 3)>High or Very High</option><option value="4" @selected($rules['rated'] === 4)>Very High only</option></select></label>
        <div><button class="btn primary" type="submit">Save rules</button></div>
      </form>
    </div>
  </section>
</div>
@endsection
