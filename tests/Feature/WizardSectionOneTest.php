<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\ConnectionCheck;
use App\Services\SetupSections;
use App\Support\AdminAlerts;
use App\Support\School;
use App\Support\SchoolProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WizardSectionOneTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    protected function tearDown(): void
    {
        ConnectionCheck::$resolver = null;
        parent::tearDown();
    }

    public function test_every_new_wizard_step_and_settings_section_renders(): void
    {
        $admin = $this->admin();
        foreach (['connect', 'country', 'type', 'modules', 'school', 'access', 'data', 'roles', 'review'] as $step) {
            $this->actingAs($admin)->get(route('setup.wizard', $step))->assertOk();
        }
        foreach (array_keys(SetupSections::SECTIONS) as $section) {
            $this->actingAs($admin)->get(route('school-setup.edit', $section))->assertOk()->assertSee('Save');
        }
        $this->assertSame('review', array_keys(SetupWizardController::steps())[count(SetupWizardController::steps()) - 2]);
    }

    public function test_non_admins_cannot_open_or_change_setup(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $this->actingAs($teacher)->get(route('school-setup.edit', 'connect'))->assertForbidden();
        $this->actingAs($teacher)->post(route('school-setup.update', 'connect'), ['deployment_mode' => 'hosted'])->assertForbidden();
        $this->actingAs($teacher)->post(route('connection.test'))->assertForbidden();
    }

    public function test_connect_step_saves_mode_and_moves_on(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'connect'), ['deployment_mode' => 'lan_outbound'])->assertRedirect(route('setup.wizard', 'country'));
        $this->assertSame('lan_outbound', School::mode());
        $this->actingAs($admin)->post(route('setup.save', 'connect'), ['deployment_mode' => 'internet'])->assertSessionHasErrors('deployment_mode');
    }

    public function test_autosave_returns_json(): void
    {
        $this->actingAs($this->admin())->postJson(route('setup.save', 'connect'), ['deployment_mode' => 'lan'])->assertOk()->assertJsonStructure(['message']);
        $this->assertSame('lan', School::mode());
    }

    public function test_connection_test_detects_outbound_only(): void
    {
        ConnectionCheck::$resolver = fn () => '142.250.1.1';
        config(['app.url' => 'http://localhost']);
        Http::fake(['connectivitycheck.gstatic.com/*' => Http::response('', 204, ['Date' => now()->toRfc7231String()])]);
        $r = $this->actingAs($this->admin())->postJson(route('connection.test'))->assertOk()->json();
        $this->assertSame('lan_outbound', $r['suggested']);
        $byKey = collect($r['checks'])->keyBy('key');
        $this->assertTrue($byKey['https']['ok']);
        $this->assertTrue($byKey['clock']['ok']);
        $this->assertFalse($byKey['public']['ok']);
    }

    public function test_connection_test_flags_captive_portal_and_no_internet(): void
    {
        ConnectionCheck::$resolver = fn ($h) => $h; // DNS fails
        Http::fake(['*' => Http::response('<html>Sign in to Wi-Fi</html>', 200)]);
        $r = ConnectionCheck::run();
        $this->assertSame('lan', $r['suggested']);
        $this->assertFalse(collect($r['checks'])->firstWhere('key', 'portal')['ok']);
    }

    public function test_country_step_validates_and_previews_the_id_pattern(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'ph', 'student_no_pattern' => '{YEAR}-{BAD}', 'student_no_reset' => 'year'])->assertSessionHasErrors('student_no_pattern');
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'generic', 'student_no_pattern' => 'S{YY}{SEQ:4}', 'student_no_reset' => 'never'])
            ->assertSessionHas('wizard_ok', fn ($m) => str_contains($m, 'S'.now()->format('y').'0041'));
        $this->assertSame('generic', Setting::get('country_pack'));
        $this->assertSame('never', Setting::get('student_no_reset'));
    }

    public function test_counter_reset_must_be_safe_with_the_pattern(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'ph', 'student_no_pattern' => 'S-{SEQ:5}', 'student_no_reset' => 'year'])->assertSessionHasErrors('student_no_reset');
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'ph', 'student_no_pattern' => '{YEAR}-{SEQ:5}', 'student_no_reset' => 'level'])->assertSessionHasErrors('student_no_reset');
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'ph', 'student_no_pattern' => 'G{LEVEL}-{SEQ:5}', 'student_no_reset' => 'level'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('setup.save', 'country'), ['pack' => 'ph', 'student_no_pattern' => 'S-{SEQ:5}', 'student_no_reset' => 'never'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('setup.wizard', 'country'))->assertSee('When does the counter go back to 1?')->assertSee('a running number with 5 digits', false);
    }

    public function test_single_division_basic_public_prompts_toggle_modules(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'type'), ['division' => 'basic', 'sector' => 'public', 'has_bookstore' => '1', 'keep_finance' => '0', 'auto_payroll' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['basic'], School::divisions());
        $this->assertSame('public', School::sector('basic'));
        $this->assertTrue(School::module('bookstore'));
        $this->assertFalse(School::module('finance'));
        $this->assertNotContains('college', School::departments());
    }

    public function test_single_division_tertiary(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'type'), ['division' => 'tertiary', 'sector' => 'private'])->assertSessionHasNoErrors();
        $this->assertSame(['tertiary'], School::divisions());
        $this->assertFalse(School::offersBasic());
        $this->assertSame('ched', Setting::get('hierarchy_preset'));
        $this->assertSame(['college', 'other'], School::departments());
        $this->assertContains('custom_templates', School::recommendedModules());
        $this->assertNotContains('official_forms', School::recommendedModules());
    }

    public function test_multi_division_with_mixed_sectors(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'type'), ['multi' => '1', 'divisions' => [], 'sectors' => []])->assertSessionHasErrors('divisions');
        $this->actingAs($admin)->post(route('setup.save', 'type'), ['multi' => '1', 'divisions' => ['basic', 'tertiary'], 'sectors' => ['basic' => 'public', 'tertiary' => 'private']])->assertSessionHasNoErrors();
        $this->assertTrue(School::isMultiDivision());
        $this->assertSame('public', School::sector('basic'));
        $this->assertSame('private', School::sector('tertiary'));
        $this->assertContains('official_forms', School::recommendedModules());
        $this->assertContains('custom_templates', School::recommendedModules());
    }

    public function test_existing_installs_infer_divisions_from_levels_with_data(): void
    {
        $sy = SchoolYear::create(['name' => '2026-2027', 'starts_on' => '2026-06-15', 'ends_on' => '2027-04-15', 'is_current' => true]);
        foreach ([['Grade 7', 'jhs'], ['BSIT – 1st Year', 'college']] as $i => [$n, $d]) {
            $gl = GradeLevel::create(['name' => $n, 'department' => $d, 'sort_order' => $i, 'terms' => 4]);
            Section::create(['name' => 'A'.$i, 'grade_level_id' => $gl->id, 'school_year_id' => $sy->id, 'capacity' => 40]);
        }
        $this->assertSame(['basic', 'tertiary'], School::divisions());
    }

    public function test_modules_page_and_wizard_share_rules(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('modules.update'), ['modules' => ['clinic']])->assertRedirect();
        $this->assertSame(['clinic'], School::modules());
        Setting::put('sector_basic', 'public');
        $this->actingAs($admin)->post(route('setup.save', 'modules'), ['recommended' => '1']);
        $this->assertSame(School::recommendedModules(), School::modules());
        $this->assertNotContains('finance', School::modules());
        $this->actingAs($admin)->post(route('setup.save', 'modules'), ['modules' => ['nope']])->assertSessionHasErrors();
    }

    public function test_profile_validates_school_id_and_lists_blocked_forms(): void
    {
        $admin = $this->admin();
        Setting::put('modules', json_encode(['official_forms']));
        $this->actingAs($admin)->post(route('setup.save', 'school'), ['school_name' => 'Rizal High', 'school_id' => '12345'])->assertSessionHasErrors('school_id');
        $this->actingAs($admin)->post(route('setup.save', 'school'), ['school_name' => 'Rizal High', 'school_id' => '301234', 'school_region' => 'IV-A']);
        $this->assertSame('301234', Setting::get('school_id'));
        $this->assertArrayHasKey('SF9 Report card', SchoolProfile::blockedForms()['basic']);
        $this->actingAs($admin)->get(route('setup.wizard', 'school'))->assertSee('These forms cannot be made yet');

        $this->actingAs($admin)->post(route('school-setup.update', 'profile'), [
            'school_name' => 'Rizal High', 'school_id' => '301234', 'school_region' => 'IV-A', 'school_division' => 'Laguna', 'school_head' => 'Ana Cruz',
            'sig_head' => UploadedFile::fake()->image('sig.png', 300, 100),
        ])->assertRedirect();
        $this->assertTrue(SchoolProfile::has('sig_head'));
        $this->assertArrayNotHasKey('SF9 Report card', SchoolProfile::blockedForms()['basic'] ?? []);
    }

    public function test_lan_only_blocks_students_outside_the_school_network(): void
    {
        $this->admin();
        Setting::put('deployment_mode', 'hosted');
        Setting::put('student_lan_only', '1');
        Setting::put('school_subnets', '192.168.1.0/24');
        $student = User::factory()->create(['role' => 'student', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($student)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
        $teacher = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($teacher)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get(route('dashboard'))->assertOk();
        $this->actingAs($student)->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get(route('dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_access_step_validates_subnets_and_encrypts_the_google_secret(): void
    {
        $admin = $this->admin();
        Setting::put('deployment_mode', 'lan_outbound');
        $this->actingAs($admin)->post(route('school-setup.update', 'access'), ['student_lan_only' => '1', 'school_subnets' => '999.1.1.1/40'])->assertSessionHasErrors('school_subnets');
        $this->actingAs($admin)->post(route('school-setup.update', 'access'), [
            'student_lan_only' => '1', 'school_subnets' => '10.0.0.0/8',
            'google_signin' => '1', 'google_client_id' => 'abc.apps.googleusercontent.com', 'google_client_secret' => 'shh', 'google_domains' => 'school.edu.ph',
            'alerts' => ['payment_proof' => ['channel' => 'in_app', 'delivery' => 'instant']],
        ])->assertRedirect();
        $this->assertNotSame('shh', Setting::get('google_client_secret'));
        $this->assertSame('shh', Crypt::decryptString(Setting::get('google_client_secret')));
        $this->assertSame('school.edu.ph', Setting::get('google_domains'));
        $this->assertSame('instant', AdminAlerts::pref('payment_proof')['delivery']);
    }

    public function test_admin_alerts_respect_preferences_and_digest(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        AdminAlerts::send('payment_proof', [$admin, $cashier], new GeneralNotice('Check', 'x'));
        Notification::assertSentTo($cashier, GeneralNotice::class);
        Notification::assertNotSentTo($admin, GeneralNotice::class); // minimal default: off

        AdminAlerts::save(['payment_proof' => ['channel' => 'in_app', 'delivery' => 'digest']]);
        AdminAlerts::send('payment_proof', [$admin, $cashier], new GeneralNotice('Check', 'x'));
        Notification::assertNotSentTo($admin, GeneralNotice::class);
        $this->assertSame(1, AdminAlerts::sendDigest());
        Notification::assertSentTo($admin, GeneralNotice::class, fn ($n) => $n->title === 'Daily summary');
        $this->assertSame(0, AdminAlerts::sendDigest());
    }

    public function test_roles_step_seeds_presets_and_assigns_heads(): void
    {
        $admin = $this->admin();
        $teacher = User::factory()->create(['role' => 'teacher', 'is_active' => true]);
        $this->actingAs($admin)->post(route('setup.save', 'roles'), ['hierarchy_preset' => 'deped', 'seed_departments' => '1', 'teacher_assign_by' => 'heads', 'heads_approve_first' => '1']);
        $math = Department::where('name', 'Mathematics')->firstOrFail();
        $this->actingAs($admin)->post(route('setup.save', 'roles'), [
            'hierarchy_preset' => 'deped', 'teacher_assign_by' => 'principal', 'heads_approve_first' => '0',
            'titles' => ['Superadmin', 'Principal', 'Head teachers', 'Teachers', 'Staff', 'Learners and parents'],
            'heads' => [$math->id => $teacher->id],
        ]);
        $this->assertSame($teacher->id, $math->fresh()->head_id);
        $this->assertSame('principal', Setting::get('teacher_assign_by'));
        $this->assertSame('0', Setting::get('heads_approve_first'));
        $this->assertStringContainsString('Learners and parents', (string) Setting::get('hierarchy_titles'));
        // A cashier cannot be made a head.
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $this->actingAs($admin)->post(route('setup.save', 'roles'), ['hierarchy_preset' => 'deped', 'teacher_assign_by' => 'heads', 'heads' => [$math->id => $cashier->id]]);
        $this->assertSame($teacher->id, $math->fresh()->head_id);
    }

    public function test_data_step_saves_retention_shared_with_settings(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('setup.save', 'data'), ['audit_level' => 'critical', 'audit_retention_days' => 365, 'backup_keep_days' => 365, 'message_retention_days' => 365]);
        $this->assertSame('365', Setting::get('backup_keep_days'));
        $this->actingAs($admin)->get(route('data-settings.edit'))->assertOk()->assertSee('Estimated disk use');
    }

    public function test_school_type_drives_the_levels_step(): void
    {
        $admin = $this->admin();
        $k = GradeLevel::create(['name' => 'Grade 3', 'department' => 'elementary', 'sort_order' => 1, 'terms' => 4]);
        $c = GradeLevel::create(['name' => 'BSIT – 1st Year', 'department' => 'college', 'sort_order' => 2, 'terms' => 2]);

        Setting::put('divisions', json_encode(['basic']));
        $this->assertTrue(School::offersBasic());
        $this->assertFalse(School::offersTertiary());
        $this->actingAs($admin)->get(route('setup.wizard', 'levels'))->assertSee('Grade 3')->assertDontSee('BSIT')->assertDontSee('Offer college courses');
        // Saving basic levels must not touch the hidden college level.
        $this->actingAs($admin)->post(route('setup.save', 'levels'), ['offered' => [$k->id]]);
        $this->assertNotNull($c->fresh());

        Setting::put('divisions', json_encode(['tertiary']));
        $this->actingAs($admin)->get(route('setup.wizard', 'levels'))->assertSee('BSIT')->assertDontSee('Grade 3')->assertSee('Offer college courses');

        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        $this->assertTrue(School::offersBasic() && School::offersTertiary());
        $this->actingAs($admin)->get(route('setup.wizard', 'levels'))->assertSee('BSIT')->assertSee('Grade 3');
    }

    public function test_hidden_levels_with_students_are_kept_with_a_note(): void
    {
        $admin = $this->admin();
        $sy = SchoolYear::create(['name' => '2026-2027', 'starts_on' => '2026-06-15', 'ends_on' => '2027-04-15', 'is_current' => true]);
        $c = GradeLevel::create(['name' => 'BSIT – 1st Year', 'department' => 'college', 'sort_order' => 1, 'terms' => 2]);
        Section::create(['name' => 'A', 'grade_level_id' => $c->id, 'school_year_id' => $sy->id, 'capacity' => 40]);
        $this->actingAs($admin)->post(route('setup.save', 'type'), ['division' => 'basic', 'sector' => 'private']);
        $this->actingAs($admin)->get(route('setup.wizard', 'levels'))->assertSee('kept because it has students');
        $this->actingAs($admin)->post(route('setup.save', 'levels'), ['programs' => [['name' => 'BSN', 'years' => 4]]])->assertSessionHasErrors('programs');
        $this->assertNotNull($c->fresh());
    }

    public function test_tertiary_hides_deped_forms_from_profile_blockers(): void
    {
        Setting::put('modules', json_encode(['official_forms']));
        Setting::put('divisions', json_encode(['tertiary']));
        $this->assertSame(['tertiary'], array_keys(SchoolProfile::blockedForms()));
        $this->assertArrayNotHasKey('SF9 Report card', SchoolProfile::blockedForms()['tertiary']);
        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        $this->assertSame(['basic', 'tertiary'], array_keys(SchoolProfile::blockedForms()));
    }

    public function test_single_division_profile_shows_only_its_own_head_and_id(): void
    {
        $admin = $this->admin();
        Setting::put('divisions', json_encode(['basic']));
        $this->actingAs($admin)->get(route('setup.wizard', 'school'))->assertSee('Principal')->assertSee('DepEd School ID')->assertDontSee('CHED institution code');
        Setting::put('divisions', json_encode(['tertiary']));
        $this->actingAs($admin)->get(route('setup.wizard', 'school'))->assertSee('Dean or college head')->assertSee('CHED institution code')->assertDontSee('DepEd School ID');
    }

    public function test_multi_division_profile_has_a_head_id_and_signature_per_division(): void
    {
        $admin = $this->admin();
        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        Setting::put('sector_basic', 'public');
        Setting::put('sector_tertiary', 'private');
        $page = $this->actingAs($admin)->get(route('setup.wizard', 'school'))->assertSee('DepEd School ID')->assertSee('CHED institution code');
        $page->assertSee('name="tertiary_permit_no"', false)->assertDontSee('name="school_permit_no"', false); // permit only for the private division

        $this->actingAs($admin)->post(route('setup.save', 'school'), ['school_name' => 'St. Jude', 'school_id' => '301234', 'tertiary_school_id' => 'ABC-1'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('setup.save', 'school'), ['school_name' => 'St. Jude', 'tertiary_school_id' => 'bad code!'])->assertSessionHasErrors('tertiary_school_id');
        $this->actingAs($admin)->post(route('setup.save', 'school'), [
            'school_name' => 'St. Jude', 'school_head' => 'Ana Cruz', 'tertiary_head' => 'Dr. Ben Reyes', 'tertiary_head_position' => 'VP for Academics',
            'sig_head' => UploadedFile::fake()->image('a.png', 200, 80), 'sig_tertiary_head' => UploadedFile::fake()->image('b.png', 200, 80),
            'sig_registrar' => UploadedFile::fake()->image('c.png', 200, 80),
        ])->assertSessionHasNoErrors();

        $this->assertSame('Ana Cruz', School::profile('basic', 'head'));
        $this->assertSame('Dr. Ben Reyes', School::profile('tertiary', 'head'));
        $this->assertSame('ABC-1', School::profile('tertiary', 'school_id'));
        $this->assertNotSame(School::profile('basic', 'sig_head'), School::profile('tertiary', 'sig_head'));
        // No college registrar uploaded: falls back to the shared one.
        $this->assertSame(School::profile('basic', 'sig_registrar'), School::profile('tertiary', 'sig_registrar'));
        $college = new GradeLevel(['department' => 'college']);
        $this->assertSame('Dr. Ben Reyes', School::profile(School::divisionOf($college), 'head'));
        $this->assertSame('basic', School::divisionOf(new GradeLevel(['department' => 'jhs'])));
    }

    public function test_lan_only_section_only_in_online_mode_and_off_by_default(): void
    {
        $admin = $this->admin();
        Setting::put('deployment_mode', 'lan');
        $this->actingAs($admin)->get(route('setup.wizard', 'access'))->assertDontSee('Block student sign-in from outside the school');
        $this->actingAs($admin)->post(route('setup.save', 'access'), ['student_lan_only' => '1']);
        $this->assertNotSame('1', Setting::get('student_lan_only')); // kept off: nobody outside can reach a LAN server anyway

        Setting::put('deployment_mode', 'hosted');
        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get(route('setup.wizard', 'access'))
            ->assertSee('Block student sign-in from outside the school')->assertSee('Use my current network')->assertSee('203.0.113.9')->assertSee('does NOT count as the school network');
        $this->assertNotSame('1', Setting::get('student_lan_only'));
        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('setup.save', 'access'), ['student_lan_only' => '1', 'school_subnets' => '203.0.113.9'])->assertSessionHasNoErrors();
        $this->assertSame('1', Setting::get('student_lan_only'));
        $this->actingAs($admin)->post(route('setup.save', 'access'), ['student_lan_only' => '1', 'school_subnets' => 'school wifi'])->assertSessionHasErrors('school_subnets');
    }
}
