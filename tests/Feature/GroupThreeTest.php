<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\SavedPreset;
use App\Models\SessionTemplate;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\User;
use App\Services\SchoolDay;
use App\Services\SetupPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GroupThreeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_newer_write_endpoints_are_rate_limited(): void
    {
        foreach (['attendance.save', 'class-attendance.save', 'class-attendance.start', 'setup.draft', 'setup.save', 'setup.finish', 'setup.reset', 'setup.preset.cancel', 'data-settings.update', 'schedules.update'] as $name) {
            $mw = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with((string) $m, 'throttle:')), "$name has no throttle");
        }
    }

    public function test_log_retention_shows_estimate_and_heavy_warning(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('data-settings.edit'))->assertOk()
            ->assertSee('data-testid="log-retention"', false)
            ->assertSee('data-testid="log-heavy"', false)
            ->assertSee(":disabled=\"level === 'off'\"", false);
    }

    public function test_log_retention_saves_when_logging_is_off(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->post(route('data-settings.update'), ['audit_level' => 'off', 'audit_retention_days' => 365, 'backup_keep_days' => 30, 'message_retention_days' => 180])->assertSessionHasNoErrors();
        $this->assertSame('off', Setting::get('audit_level'));
    }

    public function test_settings_strings_are_translated(): void
    {
        $this->assertNotSame(trans('settings.log_heavy', [], 'en'), trans('settings.log_heavy', [], 'fil'));
        $this->assertSame(array_keys(require lang_path('en/settings.php')), array_keys(require lang_path('fil/settings.php')));
    }

    public function test_old_breaks_are_read_with_durations(): void
    {
        $b = SchoolDay::normalizeBreaks([['name' => 'Lunch', 'start' => '11:45', 'end' => '13:00'], ['label' => 'Recess', 'start_time' => '09:30', 'duration_minutes' => 15]]);
        $this->assertSame(['Recess', 'Lunch'], array_column($b, 'label'));
        $this->assertSame(75, $b[1]['duration_minutes']);
        $this->assertSame('09:45', $b[0]['end']);
    }

    public function test_backfill_migration_converts_old_breaks(): void
    {
        $t = SessionTemplate::create(['name' => 'Old', 'day_start' => '07:00', 'day_end' => '12:00', 'period_minutes' => 60]);
        \DB::table('session_templates')->where('id', $t->id)->update(['breaks' => json_encode([['name' => 'Recess', 'start' => '09:00', 'end' => '09:20']])]);
        $m = require database_path('migrations/2026_12_01_000100_breaks_with_duration.php');
        $m->up();
        $this->assertSame([['label' => 'Recess', 'start_time' => '09:00', 'duration_minutes' => 20]], json_decode(\DB::table('session_templates')->where('id', $t->id)->value('breaks'), true));
        $m->down();
        $this->assertSame([['name' => 'Recess', 'start' => '09:00', 'end' => '09:20']], json_decode(\DB::table('session_templates')->where('id', $t->id)->value('breaks'), true));
    }

    public function test_schedule_editor_creates_validates_duplicates_and_deletes(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('schedules.edit'))->assertOk()->assertSee('data-testid="schedule-editor"', false);
        $body = ['name' => 'Half day', 'day_start' => '07:00', 'day_end' => '12:00', 'period_minutes' => 50, 'breaks' => [['label' => 'Recess', 'start_time' => '09:30', 'duration_minutes' => 20]]];
        $id = $this->actingAs($a)->postJson(route('schedule-templates.store'), $body)->assertOk()->json('id');
        $this->assertSame(20, SessionTemplate::find($id)->breaks[0]['duration_minutes']);

        $bad = $body;
        $bad['breaks'][] = ['label' => 'Lunch', 'start_time' => '09:40', 'duration_minutes' => 60];
        $this->actingAs($a)->putJson(route('schedule-templates.update', $id), $bad)->assertStatus(422)->assertJsonValidationErrors('breaks');
        $bad['breaks'] = [['label' => 'Late', 'start_time' => '11:50', 'duration_minutes' => 30]];
        $this->actingAs($a)->putJson(route('schedule-templates.update', $id), $bad)->assertStatus(422);

        $copy = $this->actingAs($a)->postJson(route('schedule-templates.duplicate', $id))->assertOk()->json('id');
        $this->assertStringContainsString('Half day', SessionTemplate::find($copy)->name);
        $this->actingAs($a)->deleteJson(route('schedule-templates.destroy', $copy))->assertOk();
        $this->assertNull(SessionTemplate::find($copy));
    }

    public function test_used_schedule_cannot_be_deleted_and_can_change_for_one_level(): void
    {
        $a = $this->admin();
        $t = SessionTemplate::create(['name' => 'Shared', 'day_start' => '07:00', 'day_end' => '12:00', 'period_minutes' => 60]);
        $g1 = GradeLevel::create(['name' => 'G1', 'department' => 'elementary', 'sort_order' => 1, 'session_template_id' => $t->id]);
        GradeLevel::create(['name' => 'G2', 'department' => 'elementary', 'sort_order' => 2, 'session_template_id' => $t->id]);
        $this->actingAs($a)->deleteJson(route('schedule-templates.destroy', $t))->assertStatus(422);

        $this->actingAs($a)->putJson(route('schedule-templates.update', $t), ['name' => 'Shared', 'day_start' => '08:00', 'day_end' => '12:00', 'period_minutes' => 60, 'breaks' => [], 'apply_to' => 'level', 'level_id' => $g1->id])->assertOk();
        $this->assertSame('07:00', $t->fresh()->day_start);
        $this->assertNotSame($t->id, $g1->fresh()->session_template_id);
        $this->assertSame('08:00', $g1->fresh()->session_template_id ? SessionTemplate::find($g1->fresh()->session_template_id)->day_start : null);
    }

    public function test_level_breaks_override_and_inherit(): void
    {
        $a = $this->admin();
        $t = SessionTemplate::create(['name' => 'Day', 'day_start' => '07:00', 'day_end' => '15:00', 'period_minutes' => 60, 'breaks_text' => 'Recess 09:00-09:20']);
        $g = GradeLevel::create(['name' => 'G3', 'department' => 'elementary', 'sort_order' => 3, 'session_template_id' => $t->id]);
        $this->actingAs($a)->post(route('schedules.update'), ['template' => [$g->id => $t->id], 'break_mode' => [$g->id => 'override'], 'breaks' => [$g->id => [['label' => 'Lunch', 'start_time' => '12:00', 'duration_minutes' => 60]]]])->assertSessionHasNoErrors();
        $this->assertSame('Lunch', SchoolDay::breaks($g->fresh())[0]['label']);

        $this->actingAs($a)->post(route('schedules.update'), ['template' => [$g->id => $t->id], 'break_mode' => [$g->id => 'override'], 'breaks' => [$g->id => [['label' => 'Bad', 'start_time' => '16:00', 'duration_minutes' => 30]]]])->assertSessionHasErrors();

        $this->actingAs($a)->post(route('schedules.update'), ['template' => [$g->id => $t->id], 'break_mode' => [$g->id => 'inherit']])->assertSessionHasNoErrors();
        $this->assertNull($g->fresh()->break_overrides);
        $this->assertSame('Recess', SchoolDay::breaks($g->fresh())[0]['label']);
    }

    public function test_departments_add_rename_reorder_remove_with_move(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('departments.manage'))->assertOk()->assertSee('data-testid="departments-editor"', false)->assertDontSee('draggable', false);
        $sci = $this->actingAs($a)->postJson(route('departments.store'), ['name' => 'Science', 'kind' => 'area'])->assertOk()->json('id');
        $math = $this->actingAs($a)->postJson(route('departments.store'), ['name' => 'Math', 'kind' => 'area'])->assertOk()->json('id');
        $this->actingAs($a)->postJson(route('departments.store'), ['name' => 'Science', 'kind' => 'area'])->assertStatus(422);
        $this->actingAs($a)->putJson(route('departments.update', $math), ['name' => 'Mathematics'])->assertOk();
        $this->actingAs($a)->postJson(route('departments.reorder'), ['ids' => [$math, $sci]])->assertOk();
        $this->assertSame(1, Department::find($math)->sort_order);

        $s = Subject::create(['code' => 'SCI7', 'name' => 'Science 7', 'department_id' => $sci]);
        $this->actingAs($a)->deleteJson(route('departments.destroy', $sci), ['move_to' => $math])->assertOk();
        $this->assertNull(Department::find($sci));
        $this->assertSame($math, $s->fresh()->department_id);
    }

    public function test_department_head_combobox_rules_and_multi_head_warning(): void
    {
        $a = $this->admin();
        $t = User::factory()->create(['role' => 'teacher', 'is_active' => true]);
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $d1 = Department::create(['name' => 'English', 'kind' => 'area']);
        $d2 = Department::create(['name' => 'Filipino', 'kind' => 'area']);
        $this->actingAs($a)->putJson(route('departments.update', $d1), ['head_id' => $cashier->id])->assertStatus(422);
        $this->actingAs($a)->putJson(route('departments.update', $d1), ['head_id' => $t->id])->assertOk()->assertJson(['multi' => []]);
        $multi = $this->actingAs($a)->putJson(route('departments.update', $d2), ['head_id' => $t->id])->assertOk()->json('multi');
        $this->assertCount(2, $multi[$t->id]);
    }

    public function test_subjects_auto_map_to_departments_and_needs_list(): void
    {
        $a = $this->admin();
        $m = Department::create(['name' => 'Mathematics', 'kind' => 'area']);
        $ap = Department::create(['name' => 'Araling Panlipunan', 'kind' => 'area']);
        $s1 = Subject::create(['code' => 'M7', 'name' => 'Math 7']);
        $s2 = Subject::create(['code' => 'AP7', 'name' => 'Araling Panlipunan 7']);
        $s3 = Subject::create(['code' => 'X1', 'name' => 'Homeroom']);
        $this->actingAs($a)->get(route('departments.manage'))->assertSee('Homeroom');
        $this->actingAs($a)->get(route('setup.wizard', 'roles'))->assertOk()->assertSee('data-testid="departments-editor"', false)->assertSee('data-testid="preset-departments"', false);
        $this->actingAs($a)->postJson(route('departments.auto-map'))->assertOk();
        $this->assertSame($m->id, $s1->fresh()->department_id);
        $this->assertSame($ap->id, $s2->fresh()->department_id);
        $this->assertNull($s3->fresh()->department_id);
        $this->actingAs($a)->putJson(route('departments.subject', $s3), ['department_id' => $m->id])->assertOk();
        $this->assertSame($m->id, $s3->fresh()->department_id);
    }

    public function test_departments_editor_is_not_for_teachers(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $t = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($t)->get(route('departments.manage'))->assertForbidden();
        $this->actingAs($t)->postJson(route('departments.store'), ['name' => 'X', 'kind' => 'area'])->assertForbidden();
    }

    public function test_admin_can_run_the_wizard_again_without_losing_settings(): void
    {
        $a = $this->admin();
        Setting::put('school_name', 'Rizal High');
        $this->actingAs($a)->get(route('school-setup.edit'))->assertOk()->assertSee('data-testid="rerun-wizard"', false);
        $this->actingAs($a)->post(route('setup.rerun'))->assertRedirect();
        $this->assertSame('Rizal High', Setting::get('school_name'));
        $this->assertNotNull(Setting::get('setup_completed_at'));
        $this->assertTrue(AuditLog::where('action', 'setup_wizard_rerun')->exists());
        $this->actingAs($a)->get(route('setup.wizard', 'school'))->assertOk()->assertSee('Rizal High');
    }

    public function test_only_admins_can_run_the_wizard_again(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $r = User::factory()->create(['role' => 'registrar', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($r)->post(route('setup.rerun'))->assertForbidden();
    }

    public function test_each_wizard_part_save_is_logged(): void
    {
        $a = $this->admin();
        $g = GradeLevel::create(['name' => 'G4', 'department' => 'elementary', 'sort_order' => 4]);
        $this->actingAs($a)->post(route('setup.save', 'schedule'), ['template' => [$g->id => null]])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('action', 'setup_part_saved')->exists());
    }

    public function test_named_presets_save_list_rename_download_load_delete(): void
    {
        $a = $this->admin();
        Setting::put('school_name', 'Rizal High');
        Setting::put('mail_password', 'secret-pass');
        $this->actingAs($a)->post(route('presets.store'), ['name' => 'Main campus'])->assertSessionHasNoErrors();
        $p = SavedPreset::firstOrFail();
        $this->assertStringNotContainsString('secret-pass', $p->content);
        $this->assertSame(64, strlen($p->checksum));
        $this->actingAs($a)->get(route('settings.edit'))->assertOk()->assertSee('Main campus');

        $this->actingAs($a)->put(route('presets.rename', $p), ['name' => 'North campus'])->assertSessionHasNoErrors();
        $this->assertSame('North campus', $p->fresh()->name);
        $dl = $this->actingAs($a)->get(route('presets.download', $p))->assertOk();
        $this->assertStringContainsString('Rizal High', $dl->streamedContent());
        $this->actingAs($a)->post(route('presets.load', $p))->assertOk()->assertSee('North campus');
        $this->assertNotNull(session('preset_pending'));

        $this->actingAs($a)->delete(route('presets.destroy', $p))->assertRedirect();
        $this->assertSame(0, SavedPreset::count());
        $this->assertFalse(AuditLog::where('auditable_type', SavedPreset::class)->where('new_values', 'like', '%content%')->exists());
    }

    public function test_named_presets_are_limited_and_admin_only(): void
    {
        $a = $this->admin();
        for ($i = 0; $i < SavedPreset::MAX; $i++) {
            SavedPreset::create(['name' => "P$i", 'checksum' => str_repeat('a', 64), 'size_bytes' => 2, 'content' => '{}']);
        }
        $this->actingAs($a)->post(route('presets.store'), ['name' => 'One more'])->assertSessionHasErrors('name');
        $r = User::factory()->create(['role' => 'registrar', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($r)->get(route('presets.download', SavedPreset::first()))->assertForbidden();
    }

    public function test_presets_with_old_break_shape_still_load(): void
    {
        $this->admin();
        SessionTemplate::create(['name' => 'Day', 'day_start' => '07:00', 'day_end' => '15:00', 'period_minutes' => 60, 'breaks_text' => 'Recess 09:00-09:20']);
        $svc = app(SetupPreset::class);
        $file = $svc->export();
        $this->assertSame(20, collect($file['data']['session_templates'])->firstWhere('name', 'Day')['breaks'][0]['duration_minutes']);
        foreach ($file['data']['session_templates'] as &$t) {
            $t['breaks'] = array_map(fn ($b) => ['name' => $b['label'], 'start' => $b['start_time'], 'end' => SchoolDay::hm(SchoolDay::min($b['start_time']) + $b['duration_minutes'])], $t['breaks']);
        }
        unset($t);
        $file['checksum'] = SetupPreset::checksum($file);
        $data = $svc->parse(SetupPreset::encode($file));
        $svc->apply($data, $file['checksum']);
        $this->assertSame(20, SchoolDay::normalizeBreaks(SessionTemplate::where('name', 'Day')->first()->breaks)[0]['duration_minutes']);
    }

    public function test_division_part_recommends_one_install_and_explains_scope(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('school-setup.edit', 'type'))->assertOk()
            ->assertSee(__('settings.div_recommend'))
            ->assertSee('data-testid="division-scope"', false);
        app()->setLocale('fil');
        $this->assertStringContainsString('install', __('settings.div_recommend'));
    }
}
