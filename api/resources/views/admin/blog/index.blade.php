@extends('admin.layout')
@section('eyebrow', 'Content')
@section('eyebrow-class', 'blue')
@section('title', 'Blog')
@section('desc', 'Write guides, African football pieces, slip breakdowns and news for footballpredict.com/blog. Drafts stay hidden until you publish.')
@section('aside')<a class="btn primary" href="{{ route('admin.blog.new') }}">New post</a>@endsection
@section('content')
<section class="card">
  <div class="card-h"><div><p class="eyebrow">Posts</p><h2>All posts</h2></div><span class="pill green">{{ $counts['published'] }} published</span> <span class="pill">{{ $counts['draft'] }} drafts</span></div>
  <div class="card-b">
    <form method="get" action="{{ route('admin.blog') }}" class="filters">
      <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $search }}" placeholder="Search titles"></label>
      <label class="field"><span>Status</span><select class="sel" name="status" onchange="this.form.submit()"><option value="">All</option><option value="published" @selected($status === 'published')>Published</option><option value="draft" @selected($status === 'draft')>Drafts</option></select></label>
      <button class="btn dark" type="submit">Search</button>
    </form>
  </div>
  @if ($posts->count())
    <table class="tbl"><tbody>
      @foreach ($posts as $p)
        <tr>
          <td style="width:120px">@if ($p->status === 'published')<span class="pill green">Published</span>@else<span class="pill">Draft</span>@endif @if ($p->is_featured)<span class="pill blue">Featured</span>@endif</td>
          <td><b>{{ $p->title }}</b><span class="sub">{{ \App\Models\BlogPost::CATEGORIES[$p->category] ?? $p->category }} · /blog/{{ $p->slug }}</span></td>
          <td class="muted" style="font-size:12px">@if ($p->published_at)Published {{ lagos($p->published_at, 'j M Y, H:i') }}@endif @if ($p->updated_by)<br>Last saved by {{ $p->updated_by }}, {{ lagos($p->updated_at, 'j M H:i') }}@endif</td>
          <td style="text-align:right"><a class="btn ghost sm" href="{{ route('admin.blog.edit', $p) }}">Edit</a></td>
        </tr>
      @endforeach
    </tbody></table>
    <div class="card-b">{{ $posts->links('pagination::simple-default') }}</div>
  @else
    <div class="empty"><b>No posts yet</b>Start one with New post. Starter guides can be added with <code>php artisan fp:blog-starter</code>.</div>
  @endif
</section>
@endsection
