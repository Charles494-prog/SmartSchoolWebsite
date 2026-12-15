<?php

namespace Tests\Feature;

use App\Jobs\MakeFilePreview;
use App\Models\Assignment;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Services\FilePreview;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class FileViewerTest extends TestCase
{
    use RefreshDatabase;

    private function withFile(string $path): Assignment
    {
        $post = Assignment::with('classSubject')->first();
        $post->update(['attachment_path' => $path]);

        return $post;
    }

    private function docx(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Lesson 1 handout</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $bytes = file_get_contents($file);
        unlink($file);

        return $bytes;
    }

    public function test_pdf_opens_inline_for_the_class_and_is_refused_for_others(): void
    {
        $this->seed(DemoSeeder::class);
        Storage::disk('local')->put('assignments/t-viewer.pdf', "%PDF-1.4\n%%EOF\n");
        $post = $this->withFile('assignments/t-viewer.pdf');

        $teacher = User::find($post->classSubject->teacher_id);
        $this->actingAs($teacher)->get("/assignments/{$post->id}/attachment/preview")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="t-viewer.pdf"');
        $this->get("/assignments/{$post->id}/attachment?inline=1")->assertOk()->assertHeader('Content-Disposition', 'inline; filename="t-viewer.pdf"');
        $this->get("/assignments/{$post->id}")->assertOk()->assertSee('data-file-viewer="ready"', false)->assertSee(__('viewer.download'));

        foreach (['guard', 'librarian', 'cashier'] as $role) {
            $this->actingAs(User::where('role', $role)->first())->get("/assignments/{$post->id}/attachment/preview")->assertForbidden();
        }
        $outsider = User::where('role', 'teacher')->get()->first(fn ($t) => ! in_array($post->classSubject->section_id, $t->teacherSectionIds()));
        $this->actingAs($outsider)->get("/assignments/{$post->id}/attachment/preview")->assertForbidden();
        $this->actingAs(User::where('role', 'admin')->first())->get("/assignments/{$post->id}/attachment/preview")->assertOk();
    }

    public function test_uploading_an_office_file_queues_a_preview_and_shows_preparing(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $post = Assignment::with('classSubject')->first();
        $teacher = User::find($post->classSubject->teacher_id);
        $this->actingAs($teacher)->post('/assignments', [
            'class_subject_id' => $post->class_subject_id, 'type' => 'material', 'title' => 'Slides',
            'attachment' => UploadedFile::fake()->createWithContent('slides.pptx', 'not really pptx'),
        ]);
        $made = Assignment::where('title', 'Slides')->first();
        $this->assertNotNull($made?->attachment_path);
        Queue::assertPushed(MakeFilePreview::class, fn ($j) => $j->path === $made->attachment_path);

        $html = $this->get("/assignments/{$made->id}")->assertOk();
        if (FilePreview::available()) {
            $html->assertSee(__('viewer.preparing'));
        } else {
            $html->assertSee(__('viewer.unavailable'));
        }
        $this->get("/assignments/{$made->id}/attachment/preview")->assertNotFound();
        $this->get("/assignments/{$made->id}/attachment")->assertOk()->assertDownload();
    }

    public function test_failed_conversion_shows_message_and_download(): void
    {
        $this->seed(DemoSeeder::class);
        Storage::disk('local')->put('assignments/t-broken.xlsx', 'garbage');
        Storage::disk('local')->put(FilePreview::failedPath('assignments/t-broken.xlsx'), 'x');
        $post = $this->withFile('assignments/t-broken.xlsx');
        $this->actingAs(User::find($post->classSubject->teacher_id))->get("/assignments/{$post->id}")
            ->assertOk()->assertSee(__('viewer.failed'))->assertSee(route('assignments.attachment', $post), false);
        app()->setLocale('fil');
        $this->assertSame('Inihahanda ang preview…', __('viewer.preparing'));
    }

    public function test_missing_libreoffice_is_reported(): void
    {
        $this->seed(DemoSeeder::class);
        config(['services.soffice.path' => '/nonexistent/soffice']);
        Storage::disk('local')->put('assignments/t-none.docx', $this->docx());
        $post = $this->withFile('assignments/t-none.docx');
        $this->assertFalse(FilePreview::convert('assignments/t-none.docx'));
        $this->actingAs(User::find($post->classSubject->teacher_id))->get("/assignments/{$post->id}")->assertSee(__('viewer.unavailable'));
        $this->actingAs(User::where('role', 'admin')->first())->get('/system-health')->assertOk()->assertSee(__('viewer.health_label'))->assertSee('/nonexistent/soffice');
        $this->artisan('eschool:file-previews')->assertFailed();
    }

    public function test_docx_converts_to_pdf_and_command_covers_existing_files(): void
    {
        if (! FilePreview::available()) {
            $this->markTestSkipped('LibreOffice not installed');
        }
        $this->seed(DemoSeeder::class);
        Storage::disk('local')->put('assignments/t-real.docx', $this->docx());
        $post = $this->withFile('assignments/t-real.docx');
        $this->artisan('eschool:file-previews --now')->assertSuccessful();
        $this->assertTrue(Storage::disk('local')->exists(FilePreview::previewPath('assignments/t-real.docx')));
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get(FilePreview::previewPath('assignments/t-real.docx')));
        $this->actingAs(User::find($post->classSubject->teacher_id))->get("/assignments/{$post->id}/attachment/preview")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::where('role', 'guard')->first())->get("/assignments/{$post->id}/attachment/preview")->assertForbidden();
        Storage::disk('local')->delete(['assignments/t-real.docx', FilePreview::previewPath('assignments/t-real.docx')]);
    }

    public function test_submission_file_viewer_is_for_the_teacher_only(): void
    {
        $this->seed(DemoSeeder::class);
        $post = Assignment::with('classSubject')->first();
        $student = Student::whereHas('enrollments', fn ($q) => $q->where('section_id', $post->classSubject->section_id))->first();
        Storage::disk('local')->put('submissions/t-sub.pdf', "%PDF-1.4\n%%EOF\n");
        $sub = Submission::create(['assignment_id' => $post->id, 'student_id' => $student->id, 'file_path' => 'submissions/t-sub.pdf', 'submitted_at' => now()]);
        $this->actingAs(User::find($post->classSubject->teacher_id))->get("/submissions/{$sub->id}/view")->assertOk()->assertSee('data-file-viewer="ready"', false);
        $this->get("/submissions/{$sub->id}/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::where('role', 'guard')->first())->get("/submissions/{$sub->id}/preview")->assertForbidden();
        Storage::disk('local')->delete('submissions/t-sub.pdf');
    }
}
