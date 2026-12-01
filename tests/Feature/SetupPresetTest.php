<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Models\GradeLevel;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\SetupPreset;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SetupPresetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->admin = User::where('role', 'admin')->first();
    }

    private function exportJson(): string
    {
        return $this->actingAs($this->admin)->get('/setup-preset/export')->assertOk()->streamedContent();
    }

    private function upload(string $json, string $name = 'preset.json')
    {
        return $this->actingAs($this->admin)->from('/setup-wizard')
            ->post('/setup-preset/preview', ['preset' => UploadedFile::fake()->createWithContent($name, $json)]);
    }

    private function resign(array $file): string
    {
        $file['checksum'] = SetupPreset::checksum($file);

        return json_encode($file);
    }

    public function test_export_is_versioned_and_never_contains_secrets_or_people(): void
    {
        Setting::put('mail_password', 'super-secret-pass');
        Setting::put('school_head', 'Dr. Private Person');
        $res = $this->actingAs($this->admin)->get('/setup-preset/export')->assertOk();
        $this->assertMatchesRegularExpression('/eskwela-preset-[a-z0-9-]+-\d{4}-\d{2}-\d{2}\.json/', $res->headers->get('content-disposition'));
        $json = $res->streamedContent();
        $file = json_decode($json, true);
        $this->assertSame('eskwela-preset', $file['format']);
        $this->assertSame(1, $file['format_version']);
        $this->assertNotEmpty($file['app_version']);
        $this->assertSame(SetupPreset::checksum($file), $file['checksum']);
        $this->assertNotEmpty($file['data']['grade_levels']);
        foreach (['super-secret-pass', 'Dr. Private Person', 'mail_password', 'password', '@school.test', 'old_values', 'new_values'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $json);
        }
        foreach (User::limit(20)->pluck('email') as $email) {
            $this->assertStringNotContainsString($email, $json);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'preset_exported']);
    }

    public function test_round_trip_reproduces_the_setup(): void
    {
        $json = $this->exportJson();
        $before = json_decode($json, true)['data'];

        Setting::put('passing_grade', '60');
        Setting::put('school_name', 'Changed');
        Room::query()->update(['capacity' => 7]);
        $level = GradeLevel::orderBy('sort_order')->first();
        $level->update(['terms' => 2]);

        $this->upload($json)->assertOk()->assertSee('Check the preset')->assertSee('Passing Grade');
        $this->assertSame('60', Setting::get('passing_grade'), 'preview changes nothing');
        $token = session('preset_pending.token');
        $this->post('/setup-preset/apply', ['token' => $token])->assertRedirect('/setup-wizard');

        $after = json_decode($this->exportJson(), true)['data'];
        $this->assertEquals($before, $after);
        $this->assertDatabaseHas('audit_logs', ['action' => 'preset_imported']);
        foreach (SetupPreset::STEPS as $step) {
            $this->assertContains($step, SetupPreset::done());
        }
        $this->post('/setup-preset/apply', ['token' => $token])->assertSessionHasErrors('preset'); // single use
    }

    public function test_rejects_tampered_unknown_oversized_and_wrong_version_files(): void
    {
        $file = json_decode($this->exportJson(), true);

        $tampered = $file;
        $tampered['data']['settings']['school_name'] = 'Hacked';
        $this->upload(json_encode($tampered))->assertSessionHasErrors(['preset' => 'This preset file was changed after it was saved, so it cannot be trusted. Save a fresh copy and try again.']);

        $unknown = $file;
        $unknown['data']['settings']['mail_password'] = 'x';
        $this->upload($this->resign($unknown))->assertSessionHasErrors('preset');

        $extra = $file;
        $extra['data']['users'] = [['email' => 'a@b.c']];
        $this->upload($this->resign($extra))->assertSessionHasErrors('preset');

        $badLevel = $file;
        $badLevel['data']['grade_levels'][0]['secret'] = 1;
        $this->upload($this->resign($badLevel))->assertSessionHasErrors('preset');

        $badValue = $file;
        $badValue['data']['grade_levels'][0]['terms'] = 99;
        $this->upload($this->resign($badValue))->assertSessionHasErrors('preset');

        $version = $file;
        $version['format_version'] = 99;
        $this->upload($this->resign($version))->assertSessionHasErrors('preset');

        $this->upload('not json')->assertSessionHasErrors('preset');
        $this->upload(str_repeat(' ', (SetupPreset::MAX_KB + 1) * 1024))->assertSessionHasErrors('preset');
        $this->assertNull(session('preset_pending'));
    }

    public function test_only_the_superadmin_can_use_presets(): void
    {
        $teacher = User::where('role', 'teacher')->first();
        $this->actingAs($teacher)->get('/setup-preset/export')->assertForbidden();
        $this->actingAs($teacher)->post('/setup-preset/preview', ['preset' => UploadedFile::fake()->createWithContent('p.json', '{}')])->assertForbidden();
        $this->actingAs($teacher)->post('/setup-preset/apply', ['token' => str_repeat('a', 32)])->assertForbidden();
        auth()->logout();
        $this->get('/setup-preset/export')->assertRedirect();
    }

    public function test_intro_shows_real_part_count_chapters_and_progress(): void
    {
        $n = count(SetupWizardController::parts());
        $this->assertGreaterThan(5, $n);
        $first = explode(' ', $this->admin->name)[0];
        $this->actingAs($this->admin)->get('/setup-wizard')->assertOk()
            ->assertSee('data-testid="wizard-welcome"', false)
            ->assertSee('Hi! This will be quick, promise. You only do this once.')
            ->assertSee("Hi, {$first}")->assertSee("{$n} short parts", false)->assertSee('minutes')
            ->assertSee("Let's start")->assertSee("I'll do this later")
            ->assertSee('Have a preset file? Load it')->assertSee(route('setup.preset.preview'), false)
            ->assertDontSee('data-testid="wizard-rail"', false)->assertDontSee('Classes and grading');

        $this->get('/setup-wizard/'.SetupWizardController::parts()[0])->assertOk()
            ->assertSee('data-testid="wizard-rail"', false)->assertDontSee('data-testid="wizard-welcome"', false);
        $this->get('/setup-wizard/year')->assertOk()->assertSee('Part '.(array_search('year', SetupWizardController::parts(), true) + 1).' of '.$n);
        $this->get('/setup-wizard/done')->assertOk()->assertSee('Your school is set up')->assertSee('What to do next')->assertSee('Save my setup as a preset file');
        $this->get('/settings')->assertOk()->assertSee('Import a preset file');
    }

    public function test_welcome_speaks_taglish_when_filipino_is_chosen(): void
    {
        app()->setLocale('fil');
        $this->actingAs($this->admin);
        $this->assertSame('Simulan na', __('wizard.lets_start'));
        $this->assertSame('Mamaya na lang', __('wizard.later'));
        $this->assertStringContainsString('Kamusta!', __('wizard.greeting.0'));
    }

    public function test_saving_a_part_marks_it_done_and_offers_to_resume(): void
    {
        $this->actingAs($this->admin)->post('/setup-wizard/rooms', ['rooms' => [['name' => 'Lab Z', 'capacity' => 30]]])->assertRedirect();
        $this->assertContains('rooms', SetupPreset::done());
        $this->get('/setup-wizard/sections');
        $this->get('/setup-wizard')->assertSee('Continue from part');
    }
}
