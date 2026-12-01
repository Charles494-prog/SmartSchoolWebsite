<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\ClassSubject;
use App\Models\Employee;
use App\Models\Event;
use App\Models\ImportBatch;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\AcademicCalendar;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportAndCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    private function csv(string $body, string $name = 'people.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $body);
    }

    // ------------------------------------------------------------ import

    public function test_student_import_maps_previews_commits_and_rolls_back(): void
    {
        $this->as('registrar@school.test');
        $this->get('/imports')->assertOk()->assertSee('Bulk import');

        $csv = "Last name,First name,Gender,Birthday,LRN\n"
            ."Zamora,Lea,F,2014-03-02,123456789012\n"
            ."Zamora,Leo,M,03/04/2014,\n"
            .",NoLast,F,2014-01-01,\n"                  // missing last name
            ."Zamora,Lea,F,2014-03-02,123456789012\n";  // duplicate of row 2
        $this->post('/imports', ['type' => 'students', 'file' => $this->csv($csv)])->assertRedirect();
        $batch = ImportBatch::latest('id')->first();
        $this->assertSame('uploaded', $batch->status);
        $this->assertSame(4, $batch->row_count);
        // Headers guessed from names and aliases
        $this->assertEquals(['last_name' => 0, 'first_name' => 1, 'sex' => 2, 'birthdate' => 3, 'lrn' => 4], array_intersect_key($batch->mapping, array_flip(['last_name', 'first_name', 'sex', 'birthdate', 'lrn'])));
        // Rows are stored encrypted
        $this->assertStringNotContainsString('Zamora', (string) DB::table('import_batches')->where('id', $batch->id)->value('payload'));

        $this->get("/imports/{$batch->id}")->assertOk()->assertSee('Match the columns');
        $this->post("/imports/{$batch->id}/map", ['map' => $batch->mapping])->assertRedirect("/imports/{$batch->id}");
        $batch->refresh();
        $this->assertSame('mapped', $batch->status);
        $this->assertSame(2, $batch->error_count);
        $this->assertSame(0, Student::where('last_name', 'Zamora')->count(), 'dry-run must not save');

        $this->get("/imports/{$batch->id}?show=errors")->assertOk()->assertSee('Same as row 2')->assertSee('Last name field is required', false);

        $this->post("/imports/{$batch->id}/commit")->assertRedirect('/imports');
        $this->assertSame(2, Student::where('last_name', 'Zamora')->count());
        $batch->refresh();
        $this->assertSame('committed', $batch->status);
        $this->assertNull($batch->payload, 'rows are dropped after saving');
        $this->assertCount(2, $batch->created_ids);
        $this->assertTrue(AuditLog::where('action', 'created')->where('auditable_type', 'Student')->exists());

        $this->post("/imports/{$batch->id}/rollback")->assertRedirect();
        $this->assertSame(0, Student::where('last_name', 'Zamora')->count());
        $this->assertSame('rolled_back', $batch->fresh()->status);
        $this->post("/imports/{$batch->id}/rollback")->assertStatus(409);
    }

    public function test_rollback_keeps_records_already_in_use(): void
    {
        $this->as('admin@school.test');
        $this->post('/imports', ['type' => 'sections', 'file' => $this->csv("Section name,Grade level,Room\nImported-A,Grade 7,R1\nImported-B,Grade 7,R2\nBad,Grade 99,R3\n")]);
        $batch = ImportBatch::latest('id')->first();
        $this->post("/imports/{$batch->id}/map", ['map' => $batch->mapping]);
        $this->assertSame(1, $batch->fresh()->error_count);
        $this->get("/imports/{$batch->id}")->assertSee('Grade level not found');
        $this->post("/imports/{$batch->id}/commit");
        $a = Section::where('name', 'Imported-A')->firstOrFail();
        $this->assertSame(SchoolYear::current()->id, $a->school_year_id);
        ClassSubject::create(['section_id' => $a->id, 'subject_id' => Subject::first()->id, 'teacher_id' => User::where('email', 'teacher@school.test')->value('id')]);

        $this->post("/imports/{$batch->id}/rollback")->assertSessionHas('ok');
        $this->assertTrue(Section::where('name', 'Imported-A')->exists());
        $this->assertFalse(Section::where('name', 'Imported-B')->exists());
    }

    public function test_staff_and_subject_import_from_xlsx(): void
    {
        $this->as('admin@school.test');
        $s = new Spreadsheet;
        $s->getActiveSheet()->fromArray([['First name', 'Last name', 'Position', 'Employment type'], ['Juan', 'Imported', 'Teacher I', 'Part-time']]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($s))->save($path);
        $this->post('/imports', ['type' => 'staff', 'file' => new UploadedFile($path, 'staff.xlsx', null, null, true)])->assertRedirect();
        $batch = ImportBatch::latest('id')->first();
        $this->post("/imports/{$batch->id}/map", ['map' => $batch->mapping]);
        $this->assertSame(0, $batch->fresh()->error_count);
        $this->post("/imports/{$batch->id}/commit");
        $e = Employee::where('last_name', 'Imported')->firstOrFail();
        $this->assertSame('part_time', $e->employment_type);
        $this->assertNotEmpty($e->employee_no);

        $this->post('/imports', ['type' => 'subjects', 'file' => $this->csv("Code,Subject name,Grade\nIMP101,Imported Subject,Grade 7\n")]);
        $batch = ImportBatch::latest('id')->first();
        $this->post("/imports/{$batch->id}/map", ['map' => $batch->mapping]);
        $this->post("/imports/{$batch->id}/commit");
        $this->assertTrue(Subject::where('code', 'IMP101')->whereNotNull('grade_level_id')->exists());

        $this->get('/imports/template/students')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_import_roles_and_bad_files(): void
    {
        $this->as('teacher@school.test');
        $this->get('/imports')->assertForbidden();

        $this->as('hr@school.test');
        $this->get('/imports')->assertOk();
        $this->post('/imports', ['type' => 'students', 'file' => $this->csv("First name\nA\n")])->assertForbidden();

        $this->as('registrar@school.test');
        $this->post('/imports', ['type' => 'staff', 'file' => $this->csv("First name\nA\n")])->assertForbidden();
        $this->post('/imports', ['type' => 'students', 'file' => $this->csv("Only header\n")])->assertSessionHasErrors('file');
        $this->post('/imports', ['type' => 'students', 'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');

        // A registrar can't open an HR staff batch
        $this->as('hr@school.test');
        $this->post('/imports', ['type' => 'staff', 'file' => $this->csv("First name,Last name,Position\nA,B,C\n")]);
        $batch = ImportBatch::latest('id')->first();
        $this->as('registrar@school.test');
        $this->get("/imports/{$batch->id}")->assertForbidden();

        $this->as('hr@school.test');
        $this->delete("/imports/{$batch->id}")->assertRedirect('/imports');
        $this->assertNull(ImportBatch::find($batch->id));
    }

    // ------------------------------------------------------------ calendar

    public function test_calendar_month_view_shows_terms_times_and_no_class_days(): void
    {
        $this->as('admin@school.test');
        $sy = SchoolYear::current();
        Term::create(['school_year_id' => $sy->id, 'name' => '2nd Quarter', 'starts_on' => '2026-11-01', 'ends_on' => '2027-01-31']);
        Event::create(['title' => 'Foundation Day', 'type' => 'event', 'no_class' => true, 'starts_on' => '2026-11-25', 'starts_at' => '13:30']);
        Event::create(['title' => 'Faculty meeting', 'type' => 'meeting', 'starts_on' => '2026-11-26', 'starts_at' => '15:00', 'ends_at' => '16:30']);

        $this->get('/calendar?month=2026-11')->assertOk()
            ->assertSee('2nd Quarter')->assertSee('Foundation Day')->assertSee('No classes')
            ->assertSee('1:30 PM')->assertSee('3:00 PM – 4:30 PM')->assertSee('Nov 25, 2026');
        $this->get('/calendar?month=garbage')->assertOk();

        $this->get('/manage/terms')->assertOk()->assertSee('2nd Quarter');
        $this->post('/manage/events', ['title' => 'Typhoon', 'type' => 'event', 'starts_on' => '2026-12-03', 'no_class' => 1])->assertRedirect();
        $this->assertFalse(AcademicCalendar::isClassDay('2026-12-03'));
        $this->assertTrue(AcademicCalendar::isClassDay('2026-12-04'));
    }

    public function test_holiday_blocks_attendance_and_shows_on_schedule(): void
    {
        Event::create(['title' => 'Bonifacio Day', 'type' => 'holiday', 'starts_on' => today()->toDateString()]);
        $this->assertSame('Bonifacio Day', AcademicCalendar::noClassOn(today())?->title);

        $this->as('admin@school.test');
        $section = Section::has('enrollments')->firstOrFail();
        $student = $section->students()->firstOrFail();
        $this->get('/attendance?section_id='.$section->id)->assertOk()->assertSee('Bonifacio Day');
        $this->post('/attendance', ['section_id' => $section->id, 'date' => today()->toDateString(), 'status' => [$student->id => 'present']])
            ->assertSessionHasErrors('date');
        $this->assertFalse(AttendanceRecord::where('student_id', $student->id)->whereDate('date', today())->whereNull('class_subject_id')->exists());

        $class = ClassSubject::whereNotNull('teacher_id')->firstOrFail();
        $this->actingAs(User::findOrFail($class->teacher_id));
        $this->post("/classes/{$class->id}/attendance/start", ['grace_minutes' => 10, 'mode' => 'manual'])->assertSessionHasErrors('mode');
        $this->assertFalse(AttendanceSession::where('class_subject_id', $class->id)->exists());
        $this->get('/timetable')->assertOk()->assertSee('Bonifacio Day');

        $this->as('student@school.test');
        $this->get('/portal/schedule')->assertOk()->assertSee('No classes today');
    }
}
