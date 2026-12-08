@extends('admin.layout')
@section('title', 'Leagues')
@section('desc', 'Every league chosen in your FootyStats account gets tips (fp:sync-leagues adds new ones). "Homepage" leagues are listed first on the homepage. Set a FootyStats season ID by hand when a league doesn\'t match on its own.')
@section('content')
<div class="stats">
  <div class="stat"><div class="k">Leagues</div><div class="v">{{ $leagues->count() }}</div></div>
  <div class="stat"><div class="k">With tips</div><div class="v">{{ $leagues->where('is_active', true)->count() }}</div></div>
  <div class="stat"><div class="k">On the homepage</div><div class="v">{{ $leagues->where('is_featured', true)->count() }}</div></div>
  <div class="stat"><div class="k">Auto previews</div><div class="v">{{ $leagues->where('has_previews', true)->count() }}</div><div class="s">Coming in the next phase</div></div>
</div>
<form method="post" action="{{ route('admin.leagues') }}">
  @csrf
  <section class="card">
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>League</th><th>Tips</th><th>Homepage</th><th>Previews</th><th>FootyStats season</th></tr></thead>
      <tbody>
        @foreach ($leagues as $l)
          <tr>
            <td><span class="code">{{ $l->code }}</span> <b>{{ $l->name }}</b><span class="sub">{{ $l->footystats_name ? 'FootyStats: '.$l->footystats_name : ($l->footystats_season_id ? 'Season set by hand' : 'Not matched in FootyStats yet') }}</span></td>
            <td><input type="checkbox" class="check" style="width:18px;height:18px" name="active[{{ $l->id }}]" value="1" @checked($l->is_active) aria-label="{{ $l->name }} tips"></td>
            <td><input type="checkbox" style="width:18px;height:18px" name="featured[{{ $l->id }}]" value="1" @checked($l->is_featured) aria-label="{{ $l->name }} on the homepage"></td>
            <td><input type="checkbox" style="width:18px;height:18px" name="previews[{{ $l->id }}]" value="1" @checked($l->has_previews) aria-label="{{ $l->name }} auto previews"></td>
            <td><input class="in sm" name="season[{{ $l->id }}]" value="{{ $l->footystats_season_id }}" inputmode="numeric" style="width:120px" aria-label="{{ $l->name }} FootyStats season ID"></td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
  <div class="savebar"><span class="muted">Turning a league off hides its tips on the site from the next refresh.</span><button class="btn primary" type="submit">Save leagues</button></div>
</form>
@endsection
