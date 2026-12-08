@extends('admin.layout')
@section('eyebrow', 'Blog')
@section('eyebrow-class', 'blue')
@section('title', $post->exists ? $post->title : 'New post')
@section('desc')@if ($post->exists)/blog/{{ $post->slug }} · @endif Blank line between paragraphs. Start a line with "## " for a heading or "- " for a list item. Links: [text](/path).@endsection
@section('aside')
  <div style="display:flex;gap:8px"><a class="btn ghost" href="{{ route('admin.blog') }}">← All posts</a>@if ($post->exists && $post->status === 'published')<a class="btn ghost" href="{{ rtrim(config('footballpredict.site_url'), '/').'/blog/'.$post->slug }}" target="_blank" rel="noopener">View post ↗</a>@endif</div>
@endsection
@section('content')
<form method="post" action="{{ $post->exists ? route('admin.blog.edit', $post) : route('admin.blog.new') }}" class="grid g2" style="align-items:start">
  @csrf
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Post</p><h2>Words</h2></div>@if ($post->status === 'published')<span class="pill green">Published</span>@else<span class="pill">Draft</span>@endif</div>
    <div class="card-b stack">
      <label class="field"><span>Title</span><input class="in" name="title" maxlength="160" required value="{{ old('title', $post->title) }}"></label>
      <label class="field"><span>Summary</span><textarea class="in" name="excerpt" rows="2" maxlength="300">{{ old('excerpt', $post->excerpt) }}</textarea><small>One or two sentences, shown under the title and in search results.</small></label>
      <label class="field"><span>Body</span><textarea class="in" name="body" rows="22" required style="font-family:inherit;line-height:1.6">{{ old('body', $post->body) }}</textarea></label>
    </div>
  </section>
  <section class="card">
    <div class="card-h"><div><p class="eyebrow">Settings</p><h2>Publishing</h2></div></div>
    <div class="card-b stack">
      <label class="field"><span>Category</span><select class="sel" name="category">@foreach (\App\Models\BlogPost::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(old('category', $post->category) === $k)>{{ $l }}</option>@endforeach</select></label>
      <label class="field"><span>Cover picture</span><select class="sel" name="cover">@foreach (\App\Models\BlogPost::COVERS as $k => $l)<option value="{{ $k }}" @selected(old('cover', $post->cover) === $k)>{{ $l }}</option>@endforeach</select><small>Drawn by the site in its own colours.</small></label>
      <label class="field"><span>Author</span><input class="in" name="author" maxlength="80" value="{{ old('author', $post->author) }}"></label>
      <label class="field"><span>Web address</span><input class="in" name="slug" maxlength="170" value="{{ old('slug', $post->slug) }}" placeholder="made from the title"><small>footballpredict.com/blog/…</small></label>
      <label class="field"><span>Publish date (Lagos time)</span><input class="in" type="datetime-local" name="published_at" value="{{ old('published_at', $post->published_at ? lagos($post->published_at, 'Y-m-d\TH:i') : '') }}"><small>Empty: now, when you publish.</small></label>
      <label style="display:flex;gap:8px;align-items:center"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $post->is_featured))> Featured at the top of the blog</label>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <button class="btn primary" type="submit" name="action" value="publish">{{ $post->status === 'published' ? 'Save and keep live' : 'Publish' }}</button>
        <button class="btn ghost" type="submit" name="action" value="draft">{{ $post->status === 'published' ? 'Save' : 'Save draft' }}</button>
        @if ($post->status === 'published')<button class="btn ghost" type="submit" name="action" value="unpublish">Unpublish</button>@endif
      </div>
    </div>
  </section>
</form>
@if ($post->exists)
  <form method="post" action="{{ route('admin.blog.delete', $post) }}" onsubmit="return confirm('Delete this post for good?')" style="margin-top:16px">@csrf<button class="btn ghost sm" type="submit">Delete post</button></form>
@endif
@endsection
