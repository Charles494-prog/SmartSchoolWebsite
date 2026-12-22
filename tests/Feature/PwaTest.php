<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_is_valid_and_public(): void
    {
        $r = $this->get('/manifest.webmanifest');
        $r->assertOk();
        $this->assertStringContainsString('application/manifest+json', $r->headers->get('Content-Type'));
        $r->assertJsonPath('display', 'standalone');
        $r->assertJsonPath('start_url', '/?source=homescreen');
        $sizes = collect($r->json('icons'))->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertNotEmpty($r->json('name'));
    }

    public function test_offline_page_is_public(): void
    {
        $this->get('/offline')->assertOk()->assertSee('/', false);
    }

    public function test_icons_and_worker_exist(): void
    {
        foreach (['sw.js', 'images/icon-192.png', 'images/icon-512.png', 'images/icon-maskable-192.png', 'images/icon-maskable-512.png'] as $f) {
            $this->assertFileExists(public_path($f));
        }
    }

    public function test_login_page_links_manifest_and_worker(): void
    {
        $this->seed(DemoSeeder::class);
        $this->get('/login')->assertOk()->assertSee('manifest.webmanifest', false)->assertSee("serviceWorker.register('/sw.js?lang=en')", false);
    }

    public function test_offline_page_follows_lang_param(): void
    {
        $this->get('/offline?lang=fil')->assertOk()->assertSee('Subukang muli');
        $this->get('/offline?lang=en')->assertOk()->assertSee(__('pwa.try_again', [], 'en'));
        $this->get('/offline?lang=xx')->assertOk();
    }
}
