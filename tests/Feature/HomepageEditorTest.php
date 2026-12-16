<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageEditorTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = Site::create(['name' => 'Test site', 'slug' => 'test']);
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::create(['name' => 'Admin', 'slug' => 'admin', 'permissions' => []]));
    }

    private function page(string $slug, array $fields = []): Post
    {
        return Post::create($fields + [
            'site_id' => $this->site->id, 'user_id' => $this->admin->id,
            'title' => ucfirst($slug), 'slug' => $slug, 'content' => 'Welcome to '.$slug,
            'post_type' => 'page', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    public function test_admin_can_select_edit_and_reset_the_homepage(): void
    {
        $page = $this->page('showcase');
        $url = route('admin.pages.homepage', $this->site);
        $this->get('/')->assertOk()->assertDontSee('Welcome to showcase');
        $this->actingAs($this->admin)->put($url, ['home_post_id' => $page->id])->assertRedirect();
        $this->get('/admin/pages')->assertOk()->assertSee('Edit homepage')->assertSee(route('admin.pages.edit', $page));
        $this->get('/admin/pages/'.$page->id.'/edit')->assertOk()->assertDontSee('example_extension[kind]');
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('Welcome to showcase');
        $this->actingAs($this->admin)->put($url, ['home_post_id' => ''])->assertRedirect();
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('Welcome to showcase');
    }

    public function test_selection_checks_site_type_visibility_and_role(): void
    {
        $other = Site::create(['name' => 'Other', 'slug' => 'other']);
        $url = route('admin.pages.homepage', $this->site);
        $this->actingAs($this->admin);
        foreach ([['site_id' => $other->id], ['post_type' => 'post'], ['status' => 'draft'],
            ['published_at' => now()->addDay()], ['expires_at' => now()->subHour()]] as $i => $fields) {
            $page = $this->page('invalid'.$i, $fields);
            $this->put($url, ['home_post_id' => $page->id])->assertSessionHasErrors('home_post_id');
        }
        $editor = User::factory()->create();
        $editor->roles()->attach(Role::create(['name' => 'Editor', 'slug' => 'editor', 'permissions' => []]));
        $this->actingAs($editor)->put($url, ['home_post_id' => $this->page('valid')->id]);
        $this->assertNull($this->site->fresh()->home_post_id);
        $this->actingAs($this->admin)->post('/admin/settings/general', [
            'home_post_id' => $page->id,
        ])->assertSessionHasErrors('home_post_id');
    }

    public function test_edit_without_plugin_preserves_extension_metadata(): void
    {
        $extensions = ['example' => ['label' => 'Example']];
        $page = $this->page('sample', ['meta' => compact('extensions')]);
        $this->actingAs($this->admin)->put(route('admin.pages.update', $page), ['title' => 'Changed'])->assertSessionHasNoErrors();
        $this->assertSame($extensions, $page->fresh()->meta['extensions']);
    }
}
