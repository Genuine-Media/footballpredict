@extends('admin.layout')
@section('eyebrow', 'Global SEO control')
@section('eyebrow-class', 'blue')
@section('title', $label)
@section('desc'){{ $path }} · each field shows the text the page uses now. Change what you need; a field left as the site's own text keeps following the site.@endsection
@section('aside')
  <div style="display:flex;gap:8px"><a class="btn ghost" href="{{ route('admin.seo') }}">← All pages</a><a class="btn ghost" href="{{ rtrim(config('footballpredict.site_url'), '/').$path }}" target="_blank" rel="noopener">View page ↗</a></div>
@endsection
@section('content')
@php($fields = [
  ['title', 'Search title', 'input', 190, 60, 'About 50–60 characters. "| FootballPredict" is added unless the title starts with the brand.'],
  ['description', 'Meta description', 'textarea', 320, 155, 'About 140–155 characters.'],
  ['h1', 'Page heading (H1)', 'input', 190, null, 'On dated pages the date is still added after it.'],
  ['intro', 'Intro text', 'textarea', 5000, null, 'The paragraph under the heading.'],
  ['body', 'Page article (bottom of the page)', 'textarea', 30000, null, 'The SEO article under the page. ## starts a heading, ### a sub-heading, - a bullet; leave a blank line between paragraphs; [text](/path) makes a link.'],
])
<div class="grid g2" style="align-items:start">
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Search result</p><h2>Page SEO</h2></div>@if ($seo->exists && ! $seo->isEmpty())<span class="pill green">Custom SEO</span>@else<span class="pill">Website default</span>@endif</div>
    <div class="card-b">
      <p class="muted" id="seo-status" style="margin:0 0 14px;font-size:13px">Loading the page's own text…</p>
      <form method="post" action="{{ route('admin.seo.edit') }}" class="stack" id="seo-form">
        @csrf <input type="hidden" name="path" value="{{ $path }}">
        @foreach ($fields as [$name, $text, $kind, $max, $count, $help])
          <label class="field" data-field="{{ $name }}">
            <span style="display:flex;align-items:center;gap:8px">{{ $text }} <span class="pill def-tag" hidden></span> <button type="button" class="link def-reset" hidden style="margin-left:auto;font-size:12px">Use the site's text</button></span>
            @if ($kind === 'input')
              <input class="in" name="{{ $name }}" maxlength="{{ $max }}" value="{{ old($name, $seo->$name ?: ($defaults[$name] ?? '')) }}" @if ($count) data-count="{{ $count }}" @endif>
            @else
              <textarea class="in" name="{{ $name }}" rows="{{ $name === 'body' ? 22 : ($name === 'intro' ? 5 : 3) }}" maxlength="{{ $max }}" @if ($count) data-count="{{ $count }}" @endif>{{ old($name, $seo->$name ?: ($defaults[$name] ?? '')) }}</textarea>
            @endif
            <small data-help="{{ $help }}">{{ $help }}</small>
          </label>
        @endforeach
        <p class="muted" id="seo-fixed" hidden style="margin:0;font-size:13px">This page's heading and intro are fixed; only its search title and description can change.</p>
        <div class="card" id="seo-tokens" hidden style="padding:12px 14px;background:#F8FAFC">
          <p style="margin:0 0 6px;font-size:13px;font-weight:700">Words in {braces} are filled in by the site each day</p>
          <ul style="margin:0;padding-left:18px;font-size:13px" id="seo-token-list"></ul>
        </div>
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
(function () {
  var site = @json(rtrim(config('footballpredict.site_url'), '/')), path = @json($path), pre = @json($defaults);
  var form = document.getElementById('seo-form'), status = document.getElementById('seo-status')
  var els = ['title', 'description', 'h1', 'intro', 'body'].map(function (n) { return form.querySelector('[name="' + n + '"]') })
  var tokens = {}
  var fill = function (t) { return t.replace(/\{(\w+)\}/g, function (m, k) { return tokens[k] !== undefined ? tokens[k] : m }) }
  var same = function (el) { return el.dataset.default !== undefined && el.value.trim() === el.dataset.default.trim() }

  function update(el) {
    var field = el.closest('.field'), small = field.querySelector('small'), tag = field.querySelector('.def-tag'), reset = field.querySelector('.def-reset')
    if (el.dataset.count) small.textContent = small.dataset.help + ' Now ' + fill(el.value).length + '.'
    if (el.dataset.default !== undefined) {
      tag.hidden = false
      tag.textContent = same(el) ? "Site's own text" : 'Changed'
      tag.className = 'pill def-tag' + (same(el) ? '' : ' green')
      reset.hidden = same(el)
    }
    var v = fill(el.value.trim())
    if (el.name === 'title' && v) document.getElementById('pv-title').textContent = v.indexOf('FootballPredict') === 0 ? v : v + ' | FootballPredict'
    if (el.name === 'description' && v) document.getElementById('pv-desc').textContent = v
  }
  els.forEach(function (el) {
    el.addEventListener('input', function () { update(el) })
    el.closest('.field').querySelector('.def-reset').addEventListener('click', function () { el.value = el.dataset.default; update(el) })
    update(el)
  })

  // the page's own text, read by the admin server; the browser asks the site only when that failed
  ;(pre ? Promise.resolve(pre) : fetch(site + '/api/seo-defaults?path=' + encodeURIComponent(path))
    .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status) }))
    .then(function (d) {
      tokens = d.tokens || {}
      var used = {}
      els.forEach(function (el) {
        var def = d[el.name]
        if (def === null || def === undefined) {
          // this page's heading/intro can't be changed: hide the field
          el.value = ''
          el.closest('.field').hidden = true
          if (el.name !== 'body') document.getElementById('seo-fixed').hidden = false
          return
        }
        el.dataset.default = def
        if (el.value.trim() === '') el.value = def
        ;(def + ' ' + el.value).replace(/\{(\w+)\}/g, function (m, k) { if (tokens[k] !== undefined) used[k] = tokens[k] })
        update(el)
      })
      var keys = Object.keys(used)
      if (keys.length) {
        document.getElementById('seo-token-list').innerHTML = keys.map(function (k) {
          return '<li><code>{' + k + '}</code> → ' + String(used[k]).replace(/[<>&]/g, '') + ' (today)</li>'
        }).join('')
        document.getElementById('seo-tokens').hidden = false
      }
      status.textContent = "Each field shows what the page uses now. Edit any of them and save; a field you don't change keeps following the site's own text."
    })
    .catch(function () {
      status.textContent = "The page's own text couldn't be loaded from the site just now. Empty fields keep the site's text."
    })

  // a field still showing the site's own text is saved empty, so it keeps following the site (and its {date})
  form.addEventListener('submit', function () {
    els.forEach(function (el) { if (same(el) || el.closest('.field').hidden) el.value = '' })
  })
})()
</script>
@endpush
