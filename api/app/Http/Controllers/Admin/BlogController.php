<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\BlogPost;
use App\Services\WebCache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Blog: write, publish and unpublish posts for footballpredict.com/blog. */
class BlogController extends Controller
{
    public function index(Request $r)
    {
        $status = (string) $r->query('status');
        $q = trim((string) $r->query('q'));
        $posts = BlogPost::query()
            ->when(in_array($status, ['draft', 'published'], true), fn ($x) => $x->where('status', $status))
            ->when($q !== '', fn ($x) => $x->where('title', 'like', '%'.$q.'%'))
            ->orderByRaw("status = 'draft' desc")->orderByDesc('published_at')->orderByDesc('updated_at')->paginate(30)->withQueryString();

        return view('admin.blog.index', [
            'posts' => $posts, 'status' => $status, 'search' => $q,
            'counts' => ['published' => BlogPost::where('status', 'published')->count(), 'draft' => BlogPost::where('status', 'draft')->count()],
        ]);
    }

    public function edit(?BlogPost $post = null)
    {
        return view('admin.blog.edit', ['post' => $post ?? new BlogPost(['category' => 'guides', 'cover' => 'chances', 'author' => 'FootballPredict Desk', 'status' => 'draft'])]);
    }

    public function save(Request $r, ?BlogPost $post = null)
    {
        $post ??= new BlogPost;
        $d = $r->validate([
            'title' => 'required|string|max:160',
            'slug' => ['nullable', 'string', 'max:170', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('blog_posts', 'slug')->ignore($post->id)],
            'category' => ['required', Rule::in(array_keys(BlogPost::CATEGORIES))],
            'cover' => ['required', Rule::in(array_keys(BlogPost::COVERS))],
            'excerpt' => 'nullable|string|max:300',
            'body' => 'required|string|max:60000',
            'author' => 'required|string|max:80',
            'is_featured' => 'nullable|boolean',
            'action' => ['required', Rule::in(['draft', 'publish', 'unpublish'])],
            'published_at' => 'nullable|date',
        ], ['slug.regex' => 'Use lower-case letters, numbers and hyphens only.']);
        $wasLive = $post->exists && $post->status === 'published';
        $post->fill([
            'title' => $d['title'], 'slug' => ($d['slug'] ?? null) ?: ($post->slug ?: BlogPost::uniqueSlug($d['title'], $post->id)),
            'category' => $d['category'], 'cover' => $d['cover'], 'excerpt' => $d['excerpt'] ?? null, 'body' => $d['body'],
            'author' => $d['author'], 'is_featured' => (bool) ($d['is_featured'] ?? false), 'updated_by' => $r->user()->name,
        ]);
        if ($d['action'] === 'publish') {
            $post->status = 'published';
            $post->published_at = isset($d['published_at']) ? \Carbon\Carbon::parse($d['published_at'], 'Africa/Lagos')->utc() : ($post->published_at ?? now());
        } elseif ($d['action'] === 'unpublish') {
            $post->status = 'draft';
        }
        $post->save();
        AdminActivity::log('blog.'.$d['action'], ($d['action'] === 'publish' ? 'Published' : ($d['action'] === 'unpublish' ? 'Unpublished' : 'Saved draft')).": {$post->title}", ['target' => 'Blog post #'.$post->id]);
        if ($post->status === 'published' || $wasLive) {
            WebCache::flush('blog');
        }

        return redirect()->route('admin.blog.edit', $post)->with('toast', match ($d['action']) {
            'publish' => 'Published. It shows on the blog within a minute.',
            'unpublish' => 'Taken off the blog. It is a draft again.',
            default => $post->status === 'published' ? 'Saved. The live post updates within a minute.' : 'Draft saved.',
        });
    }

    public function destroy(BlogPost $post)
    {
        $live = $post->status === 'published';
        AdminActivity::log('blog.delete', "Deleted: {$post->title}", ['target' => 'Blog post #'.$post->id]);
        $post->delete();
        if ($live) {
            WebCache::flush('blog');
        }

        return redirect()->route('admin.blog')->with('toast', 'Post deleted.');
    }
}
