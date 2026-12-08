@extends('admin.layout')
@section('eyebrow', 'Global SEO control')
@section('eyebrow-class', 'blue')
@section('title', $label)
@section('desc'){{ $path }} · leave a field empty to keep the site's own text for it.@endsection
@section('aside')
  <div style="display:flex;gap:8px"><a class="btn ghost" href="{{ route('admin.seo') }}">← All pages</a><a class="btn ghost" href="{{ rtrim(config('footballpredict.site_url'), '/').$path }}" target="_blank" rel="noopener">View page ↗</a></div>
@endsection
@section('content')
<div class="grid g2" style="align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Search result</p><h2>Page SEO</h2></div>@if ($seo->exists && ! $seo->isEmpty())<span class="pill green">Custom SEO</span>@else<span class="pill">Website default</span>@endif</div>
    <div class="card-b">
      <form method="post" action="{{ route('admin.seo.edit') }}" class="stack">
        @csrf <input type="hidden" name="path" value="{{ $path }}">
        <label class="field"><span>Search title</span><input class="in" name="title" maxlength="190" value="{{ old('title', $seo->title) }}" data-count="60"><small>About 50–60 characters. "| FootballPredict" is added unless the title starts with the brand.</small></label>
        <label class="field"><span>Meta description</span><textarea class="in" name="description" rows="3" maxlength="320" data-count="155">{{ old('description', $seo->description) }}</textarea><small>About 140–155 characters.</small></label>
        <label class="field"><span>Page heading (H1)</span><input class="in" name="h1" maxlength="190" value="{{ old('h1', $seo->h1) }}"><small>On dated pages the date is still added after it.</small></label>
        <label class="field"><span>Intro text</span><textarea class="in" name="intro" rows="5" maxlength="5000">{{ old('intro', $seo->intro) }}</textarea><small>The paragraph under the heading.</small></label>
        <div><button class="btn primary" type="submit">Save SEO</button></div>
      </form>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Preview</p><h2>In Google</h2></div></div>
    <div class="card-b">
      <p style="margin:0;font-size:12px;color:#4D5156">footballpredict.com{{ $path === '/' ? '' : ' › '.trim($path, '/') }}</p>
      <p style="margin:4px 0;font-size:19px;color:#1A0DAB" id="pv-title">{{ $seo->title ? (str_starts_with($seo->title, 'FootballPredict') ? $seo->title : $seo->title.' | FootballPredict') : $label.' | FootballPredict' }}</p>
      <p style="margin:0;font-size:13px;color:#4D5156" id="pv-desc">{{ $seo->description ?: 'The site\'s own description is used.' }}</p>
      @if ($seo->updated_by)<p class="muted" style="margin:18px 0 0;font-size:12px">Last saved by {{ $seo->updated_by }}, {{ lagos($seo->updated_at, 'j M Y, H:i') }}</p>@endif
    </div>
  </section>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('[data-count]').forEach(function (el) {
  var small = el.parentNode.querySelector('small'), base = small.textContent
  function upd() { small.textContent = base + ' Now ' + el.value.length + '.'; var pv = document.getElementById(el.name === 'title' ? 'pv-title' : 'pv-desc'); if (pv && el.value) pv.textContent = el.name === 'title' ? (el.value.indexOf('FootballPredict') === 0 ? el.value : el.value + ' | FootballPredict') : el.value }
  el.addEventListener('input', upd); upd()
})
</script>
@endpush
