<?php

namespace App\Services;

use App\Models\BlogPost;
use Illuminate\Support\Facades\DB;

/** The blog page and post pages (design: Blog). */
class BlogService
{
    public function __construct(private PreviewService $previews) {}

    public function index(): array
    {
        $posts = BlogPost::live()->orderByDesc('published_at')->limit(60)->get();
        $featured = $posts->firstWhere('is_featured', true) ?? $posts->first();
        $counts = BlogPost::live()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');
        $list = $this->previews->list();

        return [
            'featured' => $featured?->card(),
            'posts' => $posts->map(fn ($p) => $p->card())->values()->all(),
            'categories' => collect(BlogPost::CATEGORIES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'n' => (int) ($counts[$key] ?? 0)])->values()->all(),
            'most_read' => $this->mostRead(),
            'latest_previews' => $this->latestPreviews($list),
            'previews_count' => array_sum(array_map(fn ($d) => count($d['items']), $list['days'])),
        ];
    }

    /** Most read in the last seven days; the newest posts until there are reads. */
    private function mostRead(int $n = 5): array
    {
        $ids = DB::table('blog_views')->where('date', '>=', PageRules::today()->subDays(6)->toDateString())
            ->selectRaw('blog_post_id, sum(views) as v')->groupBy('blog_post_id')->orderByDesc('v')->limit($n)->pluck('blog_post_id');
        $posts = BlogPost::live()->whereIn('id', $ids)->get()->sortBy(fn ($p) => $ids->search($p->id))->values();
        if ($posts->count() < $n) {
            $posts = $posts->concat(BlogPost::live()->whereNotIn('id', $posts->pluck('id'))->orderByDesc('published_at')->limit($n - $posts->count())->get());
        }

        return $posts->map(fn ($p) => $p->card())->values()->all();
    }

    /** Four previews for the blog: desk previews first, then today's and tomorrow's. */
    private function latestPreviews(array $list): array
    {
        $items = collect($list['days'])->flatMap(fn ($d) => $d['items'])->filter(fn ($m) => str_starts_with($m['path'], '/match-previews/'));

        return $items->sortBy(fn ($m) => [$m['desk'] ? 0 : 1, $m['kickoff']])->take(4)->map(fn ($m) => [
            'code' => $m['league']['code'], 'kickoff' => $m['kickoff'], 'state' => $m['state'], 'score' => $m['score'],
            'match' => $m['home'].' v '.$m['away'], 'desk' => $m['desk'], 'tip' => $m['tip'], 'path' => $m['path'],
        ])->values()->all();
    }

    public function post(string $slug): ?array
    {
        $p = BlogPost::live()->where('slug', $slug)->first();
        if (! $p) {
            return null;
        }
        $more = BlogPost::live()->where('id', '!=', $p->id)->orderByRaw('category = ? desc', [$p->category])->orderByDesc('published_at')->limit(3)->get();

        return ['post' => $p->card() + ['body' => (string) $p->body, 'updated_at' => $p->updated_at?->toIso8601ZuluString()], 'more' => $more->map(fn ($x) => $x->card())->all()];
    }

    public function view(string $slug): void
    {
        $p = BlogPost::live()->where('slug', $slug)->first();
        if ($p) {
            DB::table('blog_views')->upsert([['blog_post_id' => $p->id, 'date' => PageRules::today()->toDateString(), 'views' => 1]], ['blog_post_id', 'date'], ['views' => DB::raw('views + 1')]);
        }
    }
}
