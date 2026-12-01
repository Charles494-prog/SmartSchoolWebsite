<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        foreach ([403, 404, 419, 429, 500, 503] as $code) {
            Route::middleware('web')->get("/__err/{$code}", fn () => abort($code));
        }
        Route::middleware('web')->get('/__err/crash', fn () => throw new \RuntimeException('secret internals'));
    }

    public function test_every_error_page_renders_with_actions_and_a_copyable_reference(): void
    {
        $titles = [403 => 'Not allowed', 404 => 'Page not found', 419 => 'Page expired', 429 => 'Too many tries', 500 => 'Something went wrong', 503 => 'Be right back'];
        foreach ($titles as $code => $title) {
            $r = $this->get("/__err/{$code}")->assertStatus($code)->assertSee($title)->assertSee('Go back')->assertSee('Go to home')->assertSee('Reference ID');
            $rid = $r->headers->get('X-Request-Id');
            $this->assertNotEmpty($rid);
            $r->assertSee($rid)->assertSee('data-action="copy"', false);
            in_array($code, [403, 404], true) ? $r->assertDontSee('Try again') : $r->assertSee('Try again');
            $html = $r->getContent();
            $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit)=/i', $html, 'no inline handlers (CSP)');
            $this->assertSame(substr_count($html, '<script'), substr_count($html, '<script nonce='), 'every script has a nonce');
        }
    }

    public function test_no_stack_trace_when_debug_is_off(): void
    {
        $r = $this->get('/__err/crash')->assertStatus(500)->assertSee('Something went wrong');
        $r->assertDontSee('secret internals')->assertDontSee('RuntimeException')->assertDontSee('#0 ')->assertDontSee('Developer details');
    }

    public function test_developer_details_only_in_debug(): void
    {
        config(['app.debug' => true]);
        $this->get('/__err/404')->assertStatus(404)->assertSee('Developer details')->assertSee('NotFoundHttpException');
    }

    public function test_ajax_errors_keep_json_with_reference(): void
    {
        $r = $this->getJson('/__err/crash')->assertStatus(500)->assertJsonStructure(['message', 'request_id']);
        $this->assertStringNotContainsString('secret internals', $r->getContent());
    }

    public function test_error_pages_are_localized(): void
    {
        app()->setLocale('fil');
        $this->assertSame('Walang ganitong page', __('errors.404_title'));
        $this->assertSame(array_keys(require lang_path('en/errors.php')), array_keys(require lang_path('fil/errors.php')));
    }
}
