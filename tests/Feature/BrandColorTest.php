<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\BrandColor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandColorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->admin = User::where('email', 'admin@school.test')->first();
    }

    private function payload(array $extra): array
    {
        return $extra + ['school_name' => 'Test School', 'passing_grade' => 75, 'late_after' => '07:30', 'honors_with_highest' => 98, 'honors_with_high' => 95, 'honors_with' => 90,
            'library_loan_days' => 7, 'library_fine_per_day' => 5, 'privacy_notice' => 'We protect your data.', 'school_type' => 'public', 'tuition_mode' => 'same', 'tuition_all' => 0];
    }

    public function test_default_green_injects_nothing_and_settings_show_the_picker(): void
    {
        $r = $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee(__('settings.brand_title'))->assertSee('data-brand-picker', false);
        $r->assertDontSee('data-brand-color=', false);
        $this->assertSame('', BrandColor::css());
    }

    public function test_admin_saves_blue_and_every_page_gets_the_blue_scale_for_light_mode_only(): void
    {
        $this->actingAs($this->admin)->put('/settings', $this->payload(['brand_color' => '#1D4ED8']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('#1d4ed8', Setting::get('brand_color'));
        $html = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString(':root:not(.dark) {', $html);
        $this->assertStringContainsString('--color-brand-600: #1d4ed8;', $html);
        $this->assertStringContainsString('--color-brand-950:', $html);
        $this->assertStringNotContainsString('html.dark', $html);
    }

    public function test_invalid_hex_is_refused_with_a_message(): void
    {
        $this->actingAs($this->admin)->put('/settings', $this->payload(['brand_color' => 'blue;}body{']))->assertSessionHasErrors(['brand_color' => __('settings.brand_invalid')]);
        $this->assertSame(BrandColor::DEFAULT, BrandColor::current());
        $this->put('/settings', $this->payload(['brand_color' => '#12ZZ']))->assertSessionHasErrors('brand_color')->assertSessionMissing('ok');
        $this->get('/settings')->assertSee('value="#12ZZ"', false)->assertSee(__('settings.brand_invalid'));
    }

    public function test_darkened_color_is_named_after_save(): void
    {
        $this->actingAs($this->admin)->put('/settings', $this->payload(['brand_color' => '#FFFF00']))->assertSessionHasNoErrors()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, __('settings.brand_darkened', ['hex' => strtoupper(BrandColor::base('#ffff00')[0])])));
        $this->get('/settings')->assertSee('data-brand-note', false);
    }

    public function test_too_light_colors_are_darkened_until_white_text_passes_aa(): void
    {
        [$base, $adjusted] = BrandColor::base('#facc15');
        $this->assertTrue($adjusted);
        $this->assertGreaterThanOrEqual(4.5, BrandColor::contrast('#ffffff', $base));
        $this->assertGreaterThanOrEqual(4.5, BrandColor::contrast($base, '#f7f7f5'));
        $this->assertNotNull(BrandColor::note('#facc15'));
        $this->assertNull(BrandColor::note('#1e3a8a'));
        $this->assertCount(11, BrandColor::scale('#800020'));
    }

    public function test_wizard_profile_step_shows_the_picker_and_saves_the_color(): void
    {
        $this->actingAs($this->admin)->get(route('setup.wizard', 'school'))->assertOk()->assertSee('data-wizard-brand', false);
        $this->post(route('setup.save', 'school'), ['school_name' => 'Blue School', 'brand_color' => '#1e3a8a'])->assertSessionHasNoErrors();
        $this->assertSame('#1e3a8a', Setting::get('brand_color'));
        $this->post(route('setup.save', 'school'), ['school_name' => 'Blue School', 'brand_color' => '#12'])->assertSessionHasErrors('brand_color');
        $this->get(route('setup.wizard', 'school'))->assertSee('value="#12"', false)->assertSee(__('settings.brand_invalid'));
    }

    public function test_filipino_strings_exist(): void
    {
        app()->setLocale('fil');
        $this->assertSame('Kulay ng paaralan', __('settings.brand_title'));
        $this->assertSame('Asul', __('settings.brand_preset.blue'));
    }
}
