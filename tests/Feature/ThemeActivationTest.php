<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ThemeActivationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin', 'permissions' => []]);
        $this->admin->roles()->attach($adminRole);

        $this->site = Site::create([
            'name' => 'Theme Activation Site',
            'slug' => 'theme-activation-site',
            'theme' => 'magazine',
        ]);
    }

    public function test_theme_activation_updates_the_site_and_bumps_the_full_page_cache(): void
    {
        // Warm the full-page cache for the homepage.
        $this->get('/')->assertStatus(200);
        $versionBefore = (int) Cache::get('content_version', 0);

        $response = $this->actingAs($this->admin)->post('/admin/themes/blog', [
            'site_id' => $this->site->id,
            'active' => '1',
        ]);

        $response->assertRedirect(route('admin.themes.index'));
        $this->assertSame('blog', $this->site->fresh()->theme);

        // The cache must be invalidated so the new theme shows immediately.
        $versionAfter = (int) Cache::get('content_version', 0);
        $this->assertNotSame($versionBefore, $versionAfter);

        auth()->logout();

        $response = $this->get('/');
        $response->assertStatus(200);
        $this->assertSame('MISS', $response->headers->get('X-Full-Page-Cache'));
    }

    public function test_admin_can_view_theme_screenshots_without_public_theme_assets(): void
    {
        $this->actingAs($this->admin)->get('/admin/themes')
            ->assertOk()
            ->assertSee(route('admin.themes.screenshot', ['slug' => 'blog']));

        $response = $this->actingAs($this->admin)->get('/admin/themes/blog/screenshot');
        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(realpath(base_path('themes/blog/screenshot.png')), $response->baseResponse->getFile()->getRealPath());

        $this->actingAs($this->admin)->get('/admin/themes/nonexistent/screenshot')->assertNotFound();
        auth()->logout();
        $this->get('/admin/themes/blog/screenshot')->assertRedirect('/login');
    }

    public function test_theme_activation_rejects_a_non_renderable_theme(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/themes/does-not-exist', [
            'site_id' => $this->site->id,
            'active' => '1',
        ]);

        $response->assertStatus(404);
        $this->assertSame('magazine', $this->site->fresh()->theme);
    }

    public function test_demo_content_install_bumps_the_full_page_cache(): void
    {
        $this->get('/')->assertStatus(200);
        $versionBefore = (int) Cache::get('content_version', 0);

        $response = $this->actingAs($this->admin)->post('/admin/themes/blog/demo-content', [
            'site_id' => $this->site->id,
        ]);

        $response->assertRedirect(route('admin.themes.index', ['site_id' => $this->site->id]));
        $this->assertSame(3, Post::where('site_id', $this->site->id)->where('post_type', 'post')->count());

        $versionAfter = (int) Cache::get('content_version', 0);
        $this->assertNotSame($versionBefore, $versionAfter);
    }
}
