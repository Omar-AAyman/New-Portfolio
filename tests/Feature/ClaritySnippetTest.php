<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ClaritySnippetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_snippet_is_omitted_when_no_project_id_is_configured(): void
    {
        config(['services.clarity.project_id' => null]);

        $this->get('/')->assertOk()->assertDontSee('clarity.ms', false);
        $this->get('/cv')->assertOk()->assertDontSee('clarity.ms', false);
    }

    public function test_the_snippet_is_rendered_on_public_pages_only(): void
    {
        config(['services.clarity.project_id' => 'abc123xyz']);

        Post::create([
            'title_en' => 'Hello',
            'title_ar' => 'مرحبا',
            'slug' => 'hello',
            'image' => 'assets/img/logo.png',
            'content_en' => '<p>Hello</p>',
            'content_ar' => '<p>مرحبا</p>',
            'published_at' => now(),
        ]);

        foreach (['/', '/cv', '/blog/hello'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('https://www.clarity.ms/tag/', false)
                ->assertSee('"abc123xyz"', false);
        }

        $this->app['router']->middleware('web')->group(function () {
            Route::get('/admin/preview', function () {
                return view('welcome', [
                    'posts' => collect(),
                    'projects' => collect(),
                ]);
            });
        });

        $this->get('/admin/preview')
            ->assertOk()
            ->assertDontSee('clarity.ms', false);
    }
}
