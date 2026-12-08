<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'editor'): User
    {
        return User::create(['name' => 'Ade Editor', 'email' => "ade.{$role}@footballpredict.com", 'password' => 'correct-horse-battery', 'role' => $role, 'is_active' => true]);
    }

    public function test_an_editor_writes_publishes_and_unpublishes_a_post(): void
    {
        $ed = $this->admin();
        $this->actingAs($ed)->get('/admin/blog')->assertOk()->assertSee('No posts yet');
        $this->actingAs($ed)->get('/admin/blog/new')->assertOk();
        $this->actingAs($ed)->post('/admin/blog/new', [
            'title' => 'How to read 1X2 chances before you bet', 'category' => 'guides', 'cover' => 'chances', 'author' => 'FootballPredict Desk',
            'excerpt' => 'What the three percentages mean.', 'body' => "First paragraph.\n\n## A heading\n\n- one\n- two", 'action' => 'draft',
        ])->assertRedirect()->assertSessionHas('toast', 'Draft saved.');
        $post = BlogPost::firstOrFail();
        $this->assertSame(['how-to-read-1x2-chances-before-you-bet', 'draft'], [$post->slug, $post->status]);
        $this->getJson('/api/v1/blog')->assertOk()->assertJsonPath('posts', [])->assertJsonPath('featured', null);
        $this->getJson('/api/v1/blog-post?slug='.$post->slug)->assertNotFound();

        $this->actingAs($ed)->post('/admin/blog/'.$post->id, ['title' => $post->title, 'category' => 'guides', 'cover' => 'chances', 'author' => 'FootballPredict Desk', 'body' => $post->body, 'action' => 'publish'])
            ->assertSessionHas('toast', 'Published. It shows on the blog within a minute.');
        $blog = $this->getJson('/api/v1/blog')->assertOk();
        $blog->assertJsonPath('featured.title', 'How to read 1X2 chances before you bet')->assertJsonPath('posts.0.path', '/blog/'.$post->slug)
            ->assertJsonPath('categories.0', ['key' => 'guides', 'label' => 'Guides', 'n' => 1])->assertJsonPath('most_read.0.slug', $post->slug);
        $this->getJson('/api/v1/blog-post?slug='.$post->slug)->assertOk()->assertJsonPath('post.body', "First paragraph.\n\n## A heading\n\n- one\n- two");
        $this->postJson('/api/v1/blog-view', ['slug' => $post->slug])->assertOk();
        $this->postJson('/api/v1/blog-view', ['slug' => $post->slug])->assertOk();
        $this->assertSame(2, (int) \DB::table('blog_views')->value('views'));

        $this->actingAs($ed)->post('/admin/blog/'.$post->id, ['title' => $post->title, 'category' => 'guides', 'cover' => 'chances', 'author' => 'FootballPredict Desk', 'body' => $post->body, 'action' => 'unpublish']);
        $this->getJson('/api/v1/blog-post?slug='.$post->slug)->assertNotFound();
    }

    public function test_analysts_cannot_write_posts_and_the_starter_guides_go_in_as_drafts(): void
    {
        $this->actingAs($this->admin('analyst'))->get('/admin/blog')->assertForbidden();
        $this->artisan('fp:blog-starter')->assertSuccessful();
        $this->assertSame(6, BlogPost::where('status', 'draft')->count());
        $this->artisan('fp:blog-starter', ['--publish' => true])->assertSuccessful();
        $this->assertSame(6, BlogPost::count());
    }
}
