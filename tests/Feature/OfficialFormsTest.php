<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\ClassSubject;
use App\Models\CoreValueRating;
use App\Models\Enrollment;
use App\Models\GeneratedForm;
use App\Models\LearnerMeasurement;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\Forms\CoreValues;
use App\Services\Forms\DataCatalog;
use App\Services\Forms\Sf3;
use App\Services\Forms\Sf5;
use App\Services\Forms\Sf8;
use App\Services\Forms\Workbooks;
use App\Services\Grading;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Phase 11a/b: SF1, SF2, SF3, SF5, SF8, SF9 and the E-Class Record filled from school records, plus the review step. */
class OfficialFormsTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private User $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        Setting::put('modules', json_encode(['official_forms']));
        $this->section = Section::whereNotNull('adviser_id')->whereHas('enrollments', fn ($q) => $q->where('status', 'enrolled'))->firstOrFail();
        $this->adviser = $this->section->adviser;
    }

    private function generate(string $form, string $period): GeneratedForm
    {
        $this->actingAs($this->adviser)->post(route('forms.generate', $this->section), ['form' => $form, 'period' => $period])
            ->assertRedirect(route('forms.index', $this->section));

        return GeneratedForm::latest('id')->firstOrFail();
    }

    private function sheet(GeneratedForm $f)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sf').'.xlsx';
        file_put_contents($tmp, Storage::disk('local')->get($f->file_path));
        $this->assertSame(hash('sha256', file_get_contents($tmp)), $f->checksum);

        return IOFactory::createReader('Xlsx')->load($tmp);
    }

    public function test_sf2_lists_learners_with_absences_for_the_month(): void
    {
        $student = $this->section->students()->get()->first(fn ($s) => DataCatalog::isMale($s));
        $month = now()->format('Y-m');
        $day = collect(DataCatalog::schoolDays($month))->first();
        AttendanceRecord::updateOrCreate(['student_id' => $student->id, 'date' => $day->toDateString(), 'class_subject_id' => null],
            ['section_id' => $this->section->id, 'status' => 'absent']);

        $form = $this->generate('sf2', $month);
        $this->assertSame('draft', $form->status);
        $ws = $this->sheet($form)->getSheet(0);

        $this->assertSame(DataCatalog::name($student), $ws->getCell('B13')->getValue());
        $this->assertSame($day->day, (int) $ws->getCell('D11')->getValue());
        $this->assertSame('x', $ws->getCell('D13')->getValue());
        $this->assertGreaterThanOrEqual(1, (int) $ws->getCell('AC13')->getValue());
        $this->assertSame($this->section->name, $ws->getCell('AC8')->getValue());
        $this->assertTrue(AuditLog::where('action', 'generated')->where('auditable_type', 'GeneratedForm')->exists());
    }

    public function test_sf9_workbook_carries_learners_and_term_grades(): void
    {
        $form = $this->generate('sf9', 'term-1');
        $wb = $this->sheet($form);
        $boys = $this->section->students()->get()->filter(fn ($s) => DataCatalog::isMale($s))->values();
        $this->assertSame(DataCatalog::name($boys[0]), $wb->getSheetByName('INPUT DATA')->getCell('L11')->getValue());
        $this->assertSame((string) $boys[0]->lrn, (string) $wb->getSheetByName('INPUT DATA')->getCell('M11')->getValue());

        // A numeric term-1 grade from the gradebook appears in the TERM 1 SUMMARY row of that learner.
        $enrollment = $boys[0]->enrollments()->where('section_id', $this->section->id)->first();
        $grades = collect(Grading::reportCard($enrollment)['subjects'])->pluck('terms')->map(fn ($t) => $t[1] ?? null)->filter()->values();
        if ($grades->isNotEmpty()) {
            $ws = $wb->getSheetByName('TERM 1 SUMMARY');
            $found = [];
            for ($r = 10; $r <= 20; $r++) {
                if (str_contains((string) $ws->getCell('C'.$r)->getValue(), "'INPUT DATA'!L11")) {
                    foreach ($ws->getRowIterator($r, $r)->current()->getCellIterator('K', 'U') as $c) {
                        if (is_numeric($c->getValue())) {
                            $found[] = (int) $c->getValue();
                        }
                    }
                }
            }
            $this->assertNotEmpty(array_intersect($found, $grades->all()));
        }
    }

    public function test_sf1_is_a_pdf_and_can_be_previewed_downloaded_and_submitted(): void
    {
        $form = $this->generate('sf1', 'year');
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($form->file_path));

        $this->get(route('forms.download', $form))->assertOk();
        $this->assertTrue(AuditLog::where('action', 'downloaded')->where('auditable_id', $form->id)->exists());
        $this->get(route('forms.index', $this->section))->assertOk()->assertSee('SF1 School Register');

        $this->post(route('forms.submit', $form))->assertRedirect();
        $this->assertSame('submitted', $form->fresh()->status);
    }

    public function test_only_the_adviser_generates_and_opens_forms(): void
    {
        $form = $this->generate('sf1', 'year');
        $other = User::where('role', Role::TEACHER)->where('id', '!=', $this->adviser->id)
            ->whereNotIn('id', ClassSubject::where('section_id', $this->section->id)->pluck('teacher_id')->filter())->first();
        if ($other) {
            $this->actingAs($other)->get(route('forms.index', $this->section))->assertForbidden();
        }
        $subjectTeacher = User::whereIn('id', ClassSubject::where('section_id', $this->section->id)->pluck('teacher_id'))
            ->where('id', '!=', $this->adviser->id)->first();
        if ($subjectTeacher) {
            $this->actingAs($subjectTeacher)->get(route('forms.index', $this->section))->assertOk()->assertSee('Only the adviser');
            $this->actingAs($subjectTeacher)->post(route('forms.generate', $this->section), ['form' => 'sf2', 'period' => now()->format('Y-m')])->assertForbidden();
            $this->actingAs($subjectTeacher)->get(route('forms.download', $form))->assertForbidden();
        }
        $this->actingAs(User::where('role', Role::STUDENT)->first())->get(route('forms.index', $this->section))->assertForbidden();
        $this->actingAs($this->adviser)->post(route('forms.generate', $this->section), ['form' => 'sf2', 'period' => '1999-01'])->assertSessionHasErrors('period');
    }

    public function test_module_off_hides_forms_and_dashboard_lists_forms_due(): void
    {
        $this->actingAs($this->adviser)->get(route('dashboard'))->assertOk()->assertSee('Forms due');
        Setting::put('modules', json_encode([]));
        $this->actingAs($this->adviser)->get(route('forms.index', $this->section))->assertNotFound();
    }

    private function boys()
    {
        return $this->section->students()->get()->filter(fn ($s) => DataCatalog::isMale($s))->values();
    }

    private function principal(): User
    {
        return User::create(['name' => 'Principal Person', 'email' => 'principal-forms@school.test', 'password' => bcrypt('secret-pass-123'), 'role' => Role::PRINCIPAL, 'is_active' => true]);
    }

    public function test_adviser_records_core_values_and_others_cannot(): void
    {
        $boy = $this->boys()->first();
        $this->actingAs($this->adviser)->get(route('forms.core-values', [$this->section, 'term' => 2]))->assertOk()->assertSee('Maka-Diyos');
        $this->put(route('forms.core-values.save', $this->section), ['term' => 2, 'ratings' => [$boy->id => ['diyos_1' => 'AO', 'tao_2' => 'SO']]])
            ->assertRedirect(route('forms.core-values', [$this->section, 'term' => 2]));
        $this->assertSame(['diyos_1' => 'AO', 'tao_2' => 'SO'], CoreValues::forTerm($this->section, 2)[$boy->id]);

        // Clearing one cell removes it; bad ratings are rejected.
        $this->put(route('forms.core-values.save', $this->section), ['term' => 2, 'ratings' => [$boy->id => ['diyos_1' => '', 'tao_2' => 'SO']]]);
        $this->assertSame(1, CoreValueRating::where('student_id', $boy->id)->count());
        $this->put(route('forms.core-values.save', $this->section), ['term' => 2, 'ratings' => [$boy->id => ['diyos_1' => 'XX']]])->assertSessionHasErrors();
        $this->assertTrue(AuditLog::where('auditable_type', 'CoreValueRating')->exists());

        $this->actingAs(User::where('role', Role::STUDENT)->first())->get(route('forms.core-values', $this->section))->assertForbidden();
    }

    public function test_measurements_feed_sf8_with_bmi_and_category(): void
    {
        $boy = $this->boys()->first();
        $boy->update(['birthdate' => now()->subYears(10)->subMonths(2)->toDateString()]);
        $this->actingAs($this->adviser)->get(route('forms.measurements', $this->section))->assertOk()->assertSee('Weight (kg)');
        $this->put(route('forms.measurements.save', $this->section), ['checkpoint' => 'baseline', 'measured_on' => now()->toDateString(),
            'rows' => [$boy->id => ['weight' => 30, 'height' => 135]]])->assertSessionHasNoErrors();
        $m = LearnerMeasurement::where('student_id', $boy->id)->firstOrFail();
        $this->assertSame(16.5, $m->bmi());
        $this->put(route('forms.measurements.save', $this->section), ['checkpoint' => 'baseline', 'measured_on' => now()->toDateString(),
            'rows' => [$boy->id => ['weight' => 30, 'height' => '']]])->assertSessionHasErrors();

        $ws = $this->sheet($this->generate('sf8', 'baseline'))->getSheetByName('Nutritional Status');
        $this->assertSame(DataCatalog::name($boy), $ws->getCell('C12')->getValue());
        $this->assertSame((string) $boy->lrn, (string) $ws->getCell('B12')->getValue());
        $this->assertEquals(16.5, $ws->getCell('L12')->getValue());
        $this->assertSame('Normal', $ws->getCell('M12')->getValue());
        $this->assertEquals(1, $ws->getCell('F114')->getValue());
        $this->assertStringStartsWith('=IF(', (string) $ws->getCell('A12')->getValue()); // template formula kept
    }

    public function test_bmi_for_age_category_uses_the_who_table(): void
    {
        $table = Sf8::referenceTable(Workbooks::load('sf8.xlsx')->getSheetByName('Sir Wedz Helper Tables'));
        $this->assertSame('Severely Wasted', Sf8::category($table, true, 120, 11.0));
        $this->assertSame('Normal', Sf8::category($table, true, 120, 16.5));
        $this->assertSame('Obese', Sf8::category($table, false, 120, 30.0));
        $this->assertNull(Sf8::category($table, true, 30, 16.0)); // under five: not on this table
    }

    public function test_sf5_lists_action_taken_and_summary(): void
    {
        $boys = $this->boys();
        Enrollment::where('student_id', $boys[0]->id)->where('section_id', $this->section->id)->update(['status' => 'retained', 'general_average' => 72]);
        $rows = DataCatalog::promotion($this->section);
        $this->assertSame('RETAINED', $rows->firstWhere('student.id', $boys[0]->id)['action']);

        $ws = $this->sheet($this->generate('sf5', 'year'))->getSheet(0);
        $this->assertSame(DataCatalog::name($boys[0]), $ws->getCell('B13')->getValue());
        $this->assertSame('RETAINED', $ws->getCell('G13')->getValue());
        $this->assertEquals(72, $ws->getCell('F13')->getValue());
        $this->assertSame($this->section->name, $ws->getCell('M7')->getValue());
        $males = $rows->where('male', true);
        $this->assertEquals($males->where('action', 'RETAINED')->count(), $ws->getCell('M19')->getValue());
        $this->assertEquals($males->where('action', 'PROMOTED')->count(), $ws->getCell('M15')->getValue());
    }

    public function test_sf5_kinder_version_is_used_for_kinder(): void
    {
        $this->section->gradeLevel->update(['name' => 'Kinder']);
        $this->section->unsetRelation('gradeLevel');
        $this->assertTrue(Sf5::isKinder($this->section->fresh('gradeLevel')));
        $ws = Sf5::fill($this->section->fresh('gradeLevel'))->getSheet(0);
        $this->assertSame('SF5-K', $ws->getTitle());
        $this->assertSame(DataCatalog::name($this->boys()[0]), $ws->getCell('C13')->getValue());
    }

    public function test_sf3_pdf_lists_books_issued(): void
    {
        $boy = $this->boys()->first();
        $book = Book::firstOrFail();
        BookLoan::create(['book_id' => $book->id, 'student_id' => $boy->id, 'borrowed_on' => now()->toDateString(), 'due_on' => now()->addWeek()->toDateString()]);
        $data = Sf3::data($this->section);
        $this->assertTrue($data['books']->contains('id', $book->id));
        $row = $data['boys']->firstWhere('name', DataCatalog::name($boy));
        $this->assertSame(now()->format('m/d/Y'), collect($row['cells'])->filter()->first()['issued']);
        $this->assertSame('1 not returned', $row['remarks']);

        $form = $this->generate('sf3', 'year');
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($form->file_path));
    }

    public function test_teacher_exports_e_class_record_for_own_class_only(): void
    {
        $cs = ClassSubject::with('teacher')->where('section_id', $this->section->id)->whereNotNull('teacher_id')->firstOrFail();
        $this->actingAs($cs->teacher)->get(route('forms.index', $this->section))->assertOk()->assertSee('E-Class Record');
        $this->post(route('forms.generate-class', $cs), ['form' => 'ecr', 'period' => 'term-1'])->assertRedirect(route('forms.index', $this->section));
        $form = GeneratedForm::latest('id')->firstOrFail();
        $this->assertSame($cs->id, $form->class_subject_id);
        $ws = $this->sheet($form)->getSheet(0);
        $this->assertSame('CLASS RECORD', $ws->getCell('A1')->getValue());
        $this->assertSame(DataCatalog::name($this->boys()->first()), $ws->getCell('B12')->getValue());
        $this->get(route('forms.download', $form))->assertOk();

        $other = User::where('role', Role::TEACHER)->where('id', '!=', $cs->teacher_id)->firstOrFail();
        $this->actingAs($other)->post(route('forms.generate-class', $cs), ['form' => 'ecr', 'period' => 'term-1'])->assertForbidden();
        $this->actingAs($other)->get(route('forms.download', $form))->assertForbidden();
    }

    public function test_school_head_returns_approves_locks_and_unlocks(): void
    {
        $form = $this->generate('sf1', 'year');
        $this->post(route('forms.submit', $form));
        $this->post(route('forms.review.decide', $form), ['action' => 'approve'])->assertForbidden(); // the adviser cannot approve

        $head = $this->principal();
        $this->actingAs($head)->get(route('forms.review'))->assertOk()->assertSee('SF1 School Register');
        $this->get(route('sign.index'))->assertOk()->assertSee('SF1 School Register');
        $this->get(route('forms.download', $form))->assertOk();
        $this->post(route('forms.review.decide', $form), ['action' => 'return'])->assertSessionHasErrors('remarks');
        $this->post(route('forms.review.decide', $form), ['action' => 'return', 'remarks' => 'Add the missing LRNs'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $form->fresh()->status);
        $this->actingAs($this->adviser)->get(route('forms.index', $this->section))->assertSee('Add the missing LRNs');

        $this->post(route('forms.submit', $form))->assertSessionHasNoErrors();
        $this->actingAs($head)->post(route('forms.review.decide', $form), ['action' => 'approve'])->assertSessionHasNoErrors();
        $form->refresh();
        $this->assertSame('approved', $form->status);
        $this->assertNotNull($form->locked_at);
        $this->assertSame($head->id, $form->approved_by);

        // Locked: no new copy for the same period.
        $this->actingAs($this->adviser)->post(route('forms.generate', $this->section), ['form' => 'sf1', 'period' => 'year'])->assertSessionHasErrors('form');
        $this->post(route('forms.unlock', $form), ['reason' => 'Wrong data'])->assertForbidden();

        $this->actingAs($head)->post(route('forms.unlock', $form), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('forms.unlock', $form), ['reason' => 'Learner transferred in late'])->assertSessionHasNoErrors();
        $this->assertNull($form->fresh()->locked_at);
        $this->assertTrue(AuditLog::where('action', 'unlocked')->where('auditable_id', $form->id)->where('description', 'like', '%transferred in late%')->exists());
        $this->actingAs($this->adviser)->post(route('forms.generate', $this->section), ['form' => 'sf1', 'period' => 'year'])->assertSessionHasNoErrors();
    }

    public function test_templates_are_parsed_once_per_test_run(): void
    {
        $a = Workbooks::load('sf5.xlsx');
        $b = Workbooks::load('sf5.xlsx');
        $this->assertNotSame($a, $b);
        $a->getSheet(0)->setCellValue('B13', 'changed');
        $this->assertNotSame('changed', $b->getSheet(0)->getCell('B13')->getValue());
    }
}
