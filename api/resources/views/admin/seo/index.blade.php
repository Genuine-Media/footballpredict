@extends('admin.layout')
@section('eyebrow', 'Global SEO control')
@section('eyebrow-class', 'blue')
@section('title', 'Website SEO')
@section('desc', 'Select a page of the site and set its search title, description, page heading and intro. Empty fields keep the site\'s own text.')
@section('aside')<div class="who-card"><span>Custom SEO pages</span><b style="font-size:26px">{{ $custom->count() }}</b></div>@endsection
@section('content')
<section class="card">
  <div class="card-h"><div><p class="eyebrow">SEO pages</p><h2>Overrides</h2></div><span class="pill">{{ $total }} pages</span></div>
  <div class="card-b">
    <form method="get" action="{{ route('admin.seo') }}" class="filters">
      <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $search }}" placeholder="Search website pages"></label>
      <label class="field"><span>Group</span><select class="sel" name="group" onchange="this.form.submit()"><option value="">All website pages</option>@foreach ($groups as $g)<option @selected($group === $g)>{{ $g }}</option>@endforeach</select></label>
      <button class="btn dark" type="submit">Search</button>
    </form>
  </div>
  @forelse ($list as $g => $pages)
    <div class="sec" style="color:var(--muted);margin:10px 24px 4px;display:flex;justify-content:space-between"><span>{{ $g }}</span><span>{{ count($pages) }}</span></div>
    <table class="tbl"><tbody>
      @foreach ($pages as $path => $label)
        <tr>
          <td style="width:150px">@if ($custom->has($path))<span class="pill green">Custom SEO</span>@else<span class="pill">Website default</span>@endif</td>
          <td><b>{{ $label }}</b><span class="sub">{{ $path }}</span></td>
          <td class="muted" style="font-size:12px">@if ($custom->has($path))Updated by {{ $custom[$path]->updated_by }}, {{ lagos($custom[$path]->updated_at, 'j M H:i') }}@endif</td>
          <td style="text-align:right"><a class="btn ghost sm" href="{{ route('admin.seo.edit', ['path' => $path]) }}">Edit</a></td>
        </tr>
      @endforeach
    </tbody></table>
  @empty
    <div class="empty"><b>No pages</b>Nothing matches that search.</div>
  @endforelse
</section>
@endsection
