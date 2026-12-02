<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\Nav;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Bug sweep: every role, both languages, every Nav link and every GET route we can fill
 * with demo data. Nav links must open (no 403, no 500); other routes must never 500.
 */
class RouteSweepTest extends TestCase
{
    use RefreshDatabase;

    /** Route parameter name → table whose first row fills it. */
    private const PARAM_TABLES = [
        'user' => 'users', 'a' => 'allocations', 'announcement' => 'announcements', 'student' => 'students', 'document' => 'application_documents',
        'application' => 'applications', 'class' => 'class_subjects', 'assignment' => 'assignments', 'item' => 'shop_items', 'order' => 'shop_orders',
        'import' => 'card_imports', 'conversation' => 'conversations', 'curriculum' => 'curricula', 'enrollment' => 'enrollments', 'incident' => 'incidents',
        'payment' => 'payments', 'pass' => 'visitor_passes', 'form' => 'generated_forms', 'submission' => 'submissions', 'batch' => 'import_batches',
        'book' => 'books', 'proof' => 'payment_proofs', 'payroll' => 'payrolls', 'section' => 'sections', 'absence' => 'teacher_absences',
    ];

    /** Never swept: file streams, API (token auth), wizard, raw storage, backups. */
    private const SKIP = ['/^api\//', '/^storage\//', '/^backups\//', '/^setup-wizard/', '/^logout/', '/^_/', '/^up$/', '/^sanctum/'];

    public static function roles(): array
    {
        $out = [];
        foreach ((new \ReflectionClass(Role::class))->getConstants() as $name => $v) {
            if (is_string($v)) {
                foreach (['en', 'fil'] as $loc) {
                    $out["$v-$loc"] = [$v, $loc];
                }
            }
        }

        return $out;
    }

    #[DataProvider('roles')]
    public function test_every_route_opens_for_role(string $role, string $locale): void
    {
        $this->seed(DemoSeeder::class);
        $user = User::where('role', $role)->orderBy('id')->first()
            ?? User::factory()->create(['role' => $role]);
        $user->forceFill(['must_change_password' => false, 'onboarded_at' => now(), 'is_active' => true,
            'preferences' => array_merge((array) $user->preferences, ['locale' => $locale])])->save();
        $this->actingAs($user);

        $fails = [];
        $this->get('/dashboard');
        foreach (collect(Nav::for($user->fresh()))->flatten(1) as $link) {
            $url = $link['url'] ?? null;
            if (! $url) {
                continue;
            }
            $s = $this->get($url)->baseResponse->getStatusCode();
            if ($s >= 500 || $s === 403 || $s === 404) {
                $fails[] = "NAV $url -> $s";
            }
        }

        foreach (Route::getRoutes() as $r) {
            if (! in_array('GET', $r->methods(), true) || ! in_array('web', $r->gatherMiddleware(), true)) {
                continue;
            }
            $uri = $r->uri();
            foreach (self::SKIP as $rx) {
                if (preg_match($rx, $uri)) {
                    continue 2;
                }
            }
            $url = $this->fill($uri);
            if ($url === null) {
                continue;
            }
            $s = $this->get($url)->baseResponse->getStatusCode();
            if ($s >= 500) {
                $fails[] = "GET $url -> $s";
            }
        }

        $this->assertSame([], $fails, "$role/$locale");
    }

    public function test_principal_and_dean_can_read_honors_and_timetable_but_not_edit_awards(): void
    {
        $this->seed(DemoSeeder::class);
        foreach ([Role::PRINCIPAL, Role::DEAN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'onboarded_at' => now(), 'is_active' => true, 'must_change_password' => false]));
            $this->get('/honors')->assertOk();
            $this->get('/timetable')->assertOk();
            $this->get('/honors/student/'.DB::table('students')->value('id'))->assertStatus(200);
            $this->post('/honors/awards', [])->assertForbidden();
        }
    }

    public function test_principal_and_dean_do_not_see_honors_or_timetable_write_controls(): void
    {
        $this->seed(DemoSeeder::class);
        $writeRoutes = ['/honors/awards', '/honors/nominations', '/honors/sections/', '/toggle', 'Add to the award list', 'Give this award'];
        foreach ([Role::PRINCIPAL, Role::DEAN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'onboarded_at' => now(), 'is_active' => true, 'must_change_password' => false]));
            foreach (['/honors', '/honors?scope=section', '/honors?scope=school'] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                foreach ($writeRoutes as $needle) {
                    $this->assertStringNotContainsString($needle, $html, "$role sees $needle on $url");
                }
            }
            $html = $this->get('/timetable?room=__none__')->assertOk()->getContent();
            $this->assertStringNotContainsString(route('crud.index', 'rooms'), $html);
            $this->assertStringNotContainsString(route('sections.index'), $html);
        }

        // Admin still gets the award controls.
        $this->actingAs(User::where('role', Role::ADMIN)->first());
        $this->get('/honors?scope=section')->assertOk()->assertSee('Add to the award list');
    }

    public function test_head_without_a_department_is_not_shown_approval_links_that_would_403(): void
    {
        $this->seed(DemoSeeder::class);
        $head = User::factory()->create(['role' => Role::HEAD, 'onboarded_at' => now(), 'is_active' => true, 'must_change_password' => false]);
        $urls = collect(Nav::for($head))->flatten(1)->pluck('url')->all();
        $this->assertNotContains(route('sign.index'), $urls);
        $this->assertNotContains(route('approvals.index'), $urls);

        Department::create(['name' => 'Science', 'head_id' => $head->id]);
        $urls = collect(Nav::for($head->fresh()))->flatten(1)->pluck('url')->all();
        $this->assertContains(route('sign.index'), $urls);
        $this->actingAs($head)->get('/sign')->assertOk();
    }

    private function fill(string $uri): ?string
    {
        $missing = false;
        $url = preg_replace_callback('/\{(\w+)(\?)?\}/', function ($m) use (&$missing, $uri) {
            $p = $m[1];
            if (($m[2] ?? '') === '?') {
                return '';
            }
            if ($p === 'resource') {
                return 'rooms';
            }
            if ($p === 'id' && str_starts_with($uri, 'manage/')) {
                return (string) (DB::table('rooms')->value('id') ?? 1);
            }
            $table = str_starts_with($uri, 'grade-approvals/') ? 'grade_submissions' : (self::PARAM_TABLES[$p] ?? null);
            $id = $table && Schema::hasTable($table) ? DB::table($table)->orderBy('id')->value('id') : null;
            if ($id === null) {
                $missing = true;
            }

            return (string) $id;
        }, $uri);

        return $missing ? null : '/'.rtrim($url, '/');
    }
}
