<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ElectiveGroup;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Program;
use App\Models\Setting;
use App\Models\User;
use App\Services\CollegeEnlistment;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Phase 12: program enlistment modes, window, unit limits, electives, blocks, adviser approval and portal self-enlistment. */
class CollegeEnlistmentTest extends TestCase
{
    use RefreshDatabase;

    protected Program $program;

    protected Enrollment $enrollment;

    protected Curriculum $curriculum;

    protected User $admin;

    protected User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        $this->program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology', 'years' => 4, 'enlistment_mode' => 'mixed']);
        $level = GradeLevel::create(['name' => 'BSIT – 1st Year', 'department' => 'college', 'sort_order' => 99]);
        $this->curriculum = Curriculum::create(['program_id' => $this->program->id, 'name' => 'CMO 25', 'effective_year' => 2026, 'is_active' => true]);
        $this->studentUser = User::where('role', Role::STUDENT)->whereHas('student')->firstOrFail();
        $student = $this->studentUser->student;
        $this->enrollment = $student->currentEnrollment();
        $this->enrollment->update(['grade_level_id' => $level->id, 'section_id' => null, 'program_id' => $this->program->id, 'curriculum_id' => $this->curriculum->id]);
        foreach ([['IT101', 3, 0], ['IT102', 2, 1], ['IT401', 3, 0], ['IT402', 3, 0]] as [$code, $lec, $lab]) {
            $c = Course::create(['code' => $code, 'title' => 'Course '.$code, 'lecture_units' => $lec, 'lab_units' => $lab]);
            CurriculumCourse::create(['curriculum_id' => $this->curriculum->id, 'course_id' => $c->id, 'year_level' => 1, 'term' => 1, 'position' => $c->id]);
        }
        $this->admin = User::where('email', 'admin@school.test')->firstOrFail();
    }

    private function offering(string $code, array $o = []): CourseOffering
    {
        return CourseOffering::create($o + ['course_id' => Course::firstWhere('code', $code)->id, 'school_year_id' => $this->enrollment->school_year_id, 'term' => 1, 'code' => $code.'-A', 'capacity' => 10]);
    }

    public function test_portal_page_renders_and_student_self_enlists(): void
    {
        $o = $this->offering('IT101');
        $this->actingAs($this->studentUser)->get(route('portal.enlist'))->assertOk()->assertSee('Enlist in classes')->assertSee('IT101-A');
        $this->post(route('portal.enlist.store'), ['course_offering_id' => $o->id])->assertSessionHasNoErrors()->assertSessionHas('ok', __('college.enlisted_ok'));
        $this->assertSame(1, $this->enrollment->enlistments()->count());
        $this->assertSame(1, $o->fresh()->taken);
        $this->get(route('portal.enlist'))->assertOk()->assertSee('Course IT101');
    }

    public function test_block_only_program_refuses_single_classes(): void
    {
        $this->program->update(['enlistment_mode' => 'block']);
        $o = $this->offering('IT101');
        $this->actingAs($this->studentUser)->post(route('portal.enlist.store'), ['course_offering_id' => $o->id])
            ->assertSessionHasErrors(['course_offering_id' => __('college.mode_block_only')]);
        $this->assertSame(0, $o->fresh()->taken);
    }

    public function test_closed_window_refuses_and_hides_drop(): void
    {
        $this->program->update(['enlistment_opens_at' => now()->addDay()]);
        $o = $this->offering('IT101');
        $this->actingAs($this->studentUser)->post(route('portal.enlist.store'), ['course_offering_id' => $o->id])
            ->assertSessionHasErrors(['course_offering_id' => __('college.window_closed')]);
        $x = CollegeEnlistment::enlist($this->enrollment, $o);
        $this->delete(route('portal.enlist.drop', $x))->assertStatus(422);
        $this->assertModelExists($x);
    }

    public function test_unit_limit_applies_to_students_not_staff(): void
    {
        $this->program->update(['max_units' => 5]);
        $a = $this->offering('IT101');
        $b = $this->offering('IT401', ['starts_at' => null]);
        $this->actingAs($this->studentUser)->post(route('portal.enlist.store'), ['course_offering_id' => $a->id])->assertSessionHasNoErrors();
        $this->post(route('portal.enlist.store'), ['course_offering_id' => $b->id])->assertSessionHasErrors('course_offering_id');
        $this->actingAs($this->admin)->post(route('college.enrollment.enlist', $this->enrollment), ['course_offering_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->enrollment->enlistments()->count());
        $this->get(route('college.enrollment', $this->enrollment))->assertOk();
    }

    public function test_student_cannot_touch_other_students_or_other_programs(): void
    {
        $other = Program::create(['code' => 'BSN', 'name' => 'Nursing', 'years' => 4]);
        $o = $this->offering('IT101', ['program_id' => $other->id]);
        $this->actingAs($this->studentUser)->post(route('portal.enlist.store'), ['course_offering_id' => $o->id])->assertForbidden();

        $otherEnr = Enrollment::where('id', '!=', $this->enrollment->id)->firstOrFail();
        $x = Enlistment::create(['enrollment_id' => $otherEnr->id, 'course_id' => Course::firstWhere('code', 'IT102')->id, 'term' => 1]);
        $this->delete(route('portal.enlist.drop', $x))->assertNotFound();
        $this->assertModelExists($x);
        $this->actingAs($this->admin)->get(route('portal.enlist'))->assertForbidden();
    }

    public function test_student_drops_own_class(): void
    {
        $o = $this->offering('IT101');
        $x = CollegeEnlistment::enlist($this->enrollment, $o);
        $this->actingAs($this->studentUser)->delete(route('portal.enlist.drop', $x))->assertSessionHasNoErrors();
        $this->assertModelMissing($x);
        $this->assertSame(0, $o->fresh()->taken);
    }

    public function test_generate_blocks_and_enlist_whole_block(): void
    {
        $this->actingAs($this->admin)->post(route('college.offerings.generate'), ['program_id' => $this->program->id, 'year_level' => 1, 'term' => 1, 'blocks' => 2, 'capacity' => 30])
            ->assertSessionHasNoErrors();
        $this->assertSame(8, CourseOffering::count());
        $this->assertSame(['BSIT 1-A', 'BSIT 1-B'], CourseOffering::distinct()->orderBy('block_code')->pluck('block_code')->all());
        $this->get(route('college.offerings', ['term' => 1]))->assertOk()->assertSee('Make block sections');

        $this->post(route('college.enrollment.enlist', $this->enrollment), ['block_code' => 'BSIT 1-B', 'term' => 1])
            ->assertSessionHas('ok', __('college.block_ok', ['n' => 4, 'code' => 'BSIT 1-B']));
        $this->assertSame(4, $this->enrollment->enlistments()->count());
        $this->post(route('college.enrollment.enlist', $this->enrollment), ['block_code' => 'NOPE', 'term' => 1])->assertSessionHasErrors('course_offering_id');
    }

    public function test_self_only_program_refuses_blocks_and_block_is_all_or_nothing(): void
    {
        $this->program->update(['enlistment_mode' => 'self']);
        $this->offering('IT101', ['block_code' => 'BSIT 1-A', 'program_id' => $this->program->id]);
        $this->actingAs($this->studentUser)->post(route('portal.enlist.store'), ['block_code' => 'BSIT 1-A', 'term' => 1])
            ->assertSessionHasErrors(['course_offering_id' => __('college.mode_self_only')]);

        $this->program->update(['enlistment_mode' => 'block', 'max_units' => 4]);
        $this->offering('IT401', ['block_code' => 'BSIT 1-A', 'program_id' => $this->program->id]);
        $this->post(route('portal.enlist.store'), ['block_code' => 'BSIT 1-A', 'term' => 1])->assertSessionHasErrors('course_offering_id');
        $this->assertSame(0, $this->enrollment->enlistments()->count());
    }

    public function test_elective_group_limits_choices(): void
    {
        $this->actingAs($this->admin)->post(route('crud.store', 'elective-groups'), ['curriculum_id' => $this->curriculum->id, 'name' => 'Professional electives', 'pick' => 1, 'course_codes' => 'IT401, IT402'])
            ->assertSessionHasNoErrors();
        $g = ElectiveGroup::firstOrFail();
        $this->assertSame(2, $g->items()->count());
        $this->post(route('crud.store', 'elective-groups'), ['curriculum_id' => $this->curriculum->id, 'name' => 'Bad', 'pick' => 1, 'course_codes' => 'ZZ999'])->assertSessionHasErrors('course_codes');
        $this->post(route('crud.store', 'elective-groups'), ['curriculum_id' => $this->curriculum->id, 'name' => 'Bad', 'pick' => 3, 'course_codes' => 'IT401'])->assertSessionHasErrors('pick');

        CollegeEnlistment::enlist($this->enrollment, $this->offering('IT401'));
        $this->expectException(ValidationException::class);
        CollegeEnlistment::enlist($this->enrollment, $this->offering('IT402'));
    }

    public function test_program_adviser_approves_but_other_teachers_cannot(): void
    {
        $teachers = User::where('role', Role::TEACHER)->take(2)->get();
        $this->program->update(['approval' => 'adviser', 'adviser_id' => $teachers[0]->id]);
        $x = CollegeEnlistment::enlist($this->enrollment->fresh(), $this->offering('IT101'));
        $this->assertSame('pending', $x->status);
        $this->actingAs($teachers[1])->post(route('college.enrollment.approve', [$this->enrollment, $x]))->assertForbidden();
        $this->actingAs($teachers[0])->post(route('college.enrollment.approve', [$this->enrollment, $x]))->assertSessionHasNoErrors();
        $this->assertSame('enlisted', $x->fresh()->status);
    }

    public function test_settings_and_wizard_save_enlistment_rules(): void
    {
        $this->actingAs($this->admin)->post(route('college.settings.save'), [
            'college_term_system' => 'semester', 'college_summer' => 1, 'tuition_per_unit' => 0,
            'college_min_units' => 12, 'college_max_units' => 24, 'college_enlistment_mode' => 'self', 'college_approval' => 'dean', 'apply_all' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('24', Setting::get('college_max_units'));
        $this->assertSame(['self', 'dean'], [$this->program->fresh()->enlistment_mode, $this->program->fresh()->approval]);
        $this->post(route('college.settings.save'), ['college_term_system' => 'semester', 'college_summer' => 1, 'tuition_per_unit' => 0,
            'college_min_units' => 20, 'college_max_units' => 10, 'college_enlistment_mode' => 'nope', 'college_approval' => 'none'])
            ->assertSessionHasErrors(['college_max_units', 'college_enlistment_mode']);

        $this->get(route('setup.wizard', 'college'))->assertOk()->assertSee(__('college.enlistment_rules'));
        $this->post(route('setup.save', 'college'), ['college_min_units' => '', 'college_max_units' => 30, 'college_enlistment_mode' => 'mixed', 'college_approval' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame('30', Setting::get('college_max_units'));
        $this->assertSame('self', $this->program->fresh()->enlistment_mode); // no apply_all: programs keep their own
    }

    public function test_program_form_checks_units_and_window(): void
    {
        $base = ['code' => 'BSCS', 'name' => 'Computer Science', 'years' => 4, 'is_active' => 1, 'enlistment_mode' => 'self', 'approval' => 'none'];
        $this->actingAs($this->admin)->post(route('crud.store', 'programs'), $base + ['min_units' => 20, 'max_units' => 10, 'enlistment_opens_at' => '2026-12-10T08:00', 'enlistment_closes_at' => '2026-12-01T08:00'])
            ->assertSessionHasErrors(['max_units', 'enlistment_closes_at']);
        $this->post(route('crud.store', 'programs'), $base + ['max_units' => 24])->assertSessionHasNoErrors();
        $this->assertSame('self', Program::firstWhere('code', 'BSCS')->enlistment_mode);
    }

    public function test_wizard_part_hidden_without_college(): void
    {
        Setting::put('divisions', json_encode(['basic']));
        $this->actingAs($this->admin)->get(route('setup.wizard', 'college'))->assertNotFound();
        $this->actingAs($this->studentUser)->get(route('portal.enlist'))->assertNotFound();
    }

    public function test_every_college_translation_key_used_exists(): void
    {
        $en = require lang_path('en/college.php');
        $files = [...glob(app_path('Http/Controllers/*.php')), ...glob(app_path('Services/*.php')), ...glob(resource_path('views/{college,portal}/**.blade.php'), GLOB_BRACE), ...glob(resource_path('views/college/partials/*.blade.php'))];
        foreach ($files as $f) {
            preg_match_all("/__\\('college\\.([a-z_]*[a-z])'[,)]/", file_get_contents($f), $m);
            foreach ($m[1] as $k) {
                $this->assertArrayHasKey($k, $en, "college.$k used in ".basename($f));
            }
        }
        foreach (['no_program_self', 'mode_self_only', 'mode_block_only', 'window_closed', 'other_year', 'over_units', 'no_block', 'own_requisite_pre', 'own_requisite_co'] as $k) {
            $this->assertArrayHasKey($k, $en);
        }
        $this->assertSame(array_keys($en), array_keys(require lang_path('fil/college.php')));
    }
}
