<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AnnouncementExpiryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->student = User::where('role', 'student')->firstOrFail();
    }

    private function make(array $attrs): Announcement
    {
        return Announcement::create($attrs + ['title' => 'Notice', 'body' => 'Body', 'audience' => 'all', 'author_id' => $this->admin->id, 'published_at' => now()->subDay()]);
    }

    public function test_expired_announcement_is_hidden_from_non_admin(): void
    {
        $this->make(['title' => 'Old fair notice', 'expires_at' => now()->subHour()]);
        $this->make(['title' => 'Current notice', 'expires_at' => now()->addDay()]);

        $this->assertSame(0, Announcement::visibleTo($this->student)->where('title', 'Old fair notice')->count());
        $this->actingAs($this->student)->get('/announcements')->assertOk()->assertDontSee('Old fair notice')->assertSee('Current notice');
        $before = Announcement::unreadCount($this->student);
        $this->make(['title' => 'Another expired', 'expires_at' => now()->subMinute()]);
        $this->assertSame($before, Announcement::unreadCount($this->student));
    }

    public function test_scheduled_announcement_hidden_before_publish(): void
    {
        $a = $this->make(['title' => 'Future sports day', 'published_at' => now()->addDay()]);
        $this->actingAs($this->student)->get('/announcements')->assertDontSee('Future sports day');
        $this->travel(2)->days();
        $this->assertTrue(Announcement::whereKey($a->id)->visibleTo($this->student)->exists());
    }

    public function test_admin_sees_expired_with_label_and_filter(): void
    {
        $this->make(['title' => 'Old fair notice', 'expires_at' => now()->subHour()]);
        $this->make(['title' => 'Current notice']);
        $this->make(['title' => 'Future sports day', 'published_at' => now()->addDay()]);

        $this->actingAs($this->admin)->get('/announcements')->assertOk()->assertSee('Old fair notice')->assertSee('Expired');
        $this->get('/announcements?status=expired')->assertSee('Old fair notice')->assertDontSee('Current notice');
        $this->get('/announcements?status=active')->assertSee('Current notice')->assertDontSee('Old fair notice')->assertDontSee('Future sports day');
        $this->get('/announcements?status=scheduled')->assertSee('Future sports day')->assertDontSee('Current notice');
    }

    public function test_post_validates_and_saves_expiry_and_schedule(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $base = ['title' => 'Exam week', 'body' => 'Bring pencils', 'audience' => 'all'];

        $this->post('/announcements', $base + ['expires_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('expires_at');
        $this->post('/announcements', $base + ['publish_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('publish_at');
        $this->post('/announcements', $base + ['publish_at' => now()->addDays(3)->format('Y-m-d\TH:i'), 'expires_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('expires_at');
        $this->assertDatabaseMissing('announcements', ['title' => 'Exam week']);

        $this->post('/announcements', $base + ['expires_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertNotNull(Announcement::where('title', 'Exam week')->first()->expires_at);

        $this->post('/announcements', ['title' => 'Later', 'body' => 'x', 'audience' => 'all', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertTrue(Announcement::where('title', 'Later')->first()->isScheduled());
    }

    public function test_lightbox_renders_accessible_viewer(): void
    {
        $html = (string) $this->blade('<x-lightbox src="/x.jpg" alt="Field trip" caption="Grade 5 trip" />');
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString('Close picture', $html);
        $this->assertStringContainsString('Grade 5 trip', $html);
        $this->assertStringNotContainsString('onclick=', $html);
    }

    public function test_scheduled_post_notifies_once_when_due(): void
    {
        $this->artisan('eschool:announcements-publish'); // drain seeded rows
        Notification::fake();
        $this->actingAs($this->admin)->post('/announcements', ['title' => 'Sched', 'body' => 'x', 'audience' => 'all', 'email' => '1', 'publish_at' => now()->addHour()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $a = Announcement::where('title', 'Sched')->firstOrFail();
        $this->assertTrue($a->notify_email);

        $this->artisan('eschool:announcements-publish')->assertSuccessful();
        Notification::assertSentTimes(GeneralNotice::class, 0);

        $this->travel(2)->hours();
        $this->artisan('eschool:announcements-publish')->assertSuccessful();
        $this->assertNotNull($a->fresh()->notified_at);
        Notification::assertSentTo($this->student, GeneralNotice::class);
        $sent = Notification::sentNotifications();
        $count = collect($sent)->flatten(3)->count();

        $this->artisan('eschool:announcements-publish')->assertSuccessful();
        $this->assertSame($count, collect(Notification::sentNotifications())->flatten(3)->count());
        Notification::assertNotSentTo($this->admin, GeneralNotice::class);
    }

    public function test_immediate_post_is_marked_notified(): void
    {
        $this->artisan('eschool:announcements-publish'); // drain seeded rows
        Notification::fake();
        $this->actingAs($this->admin)->post('/announcements', ['title' => 'Now', 'body' => 'x', 'audience' => 'all'])->assertSessionHasNoErrors();
        $this->assertNotNull(Announcement::where('title', 'Now')->first()->notified_at);
        Notification::assertSentTo($this->student, GeneralNotice::class);
        $this->artisan('eschool:announcements-publish')->expectsOutputToContain('0 announcement(s)');
    }

    public function test_author_can_edit_dates_and_end_now(): void
    {
        Notification::fake();
        $a = $this->make(['title' => 'Edit me', 'published_at' => now()->addDay()]);
        $this->actingAs($this->admin)->get('/announcements')->assertSee('Change dates')->assertSee('End now');

        $this->patch("/announcements/{$a->id}/schedule", ['publish_at' => now()->addDays(3)->format('Y-m-d\TH:i'), 'expires_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('expires_at');
        $this->patch("/announcements/{$a->id}/schedule", ['publish_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('publish_at');
        $this->patch("/announcements/{$a->id}/schedule", ['publish_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'expires_at' => now()->addDays(4)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertTrue($a->published_at->isSameDay(now()->addDays(2)));
        $this->assertTrue($a->expires_at->isSameDay(now()->addDays(4)));
        Notification::assertNothingSent();

        // Clearing "Publish at" posts it now and notifies.
        $this->patch("/announcements/{$a->id}/schedule", ['publish_at' => ''])->assertSessionHasNoErrors();
        $this->assertFalse($a->fresh()->isScheduled());
        $this->assertNotNull($a->fresh()->notified_at);
        Notification::assertSentTo($this->student, GeneralNotice::class);

        // Live post: publish time can't move.
        $this->patch("/announcements/{$a->id}/schedule", ['publish_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('publish_at');

        $this->patch("/announcements/{$a->id}/schedule", ['end_now' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->isExpired());
        $this->assertFalse(Announcement::whereKey($a->id)->visibleTo($this->student)->exists());
    }

    public function test_others_cannot_edit_dates(): void
    {
        $a = $this->make(['title' => 'Not yours']);
        $teacher = User::where('role', 'teacher')->firstOrFail();
        $this->actingAs($teacher)->patch("/announcements/{$a->id}/schedule", ['end_now' => '1'])->assertForbidden();
        $this->actingAs($this->student)->patch("/announcements/{$a->id}/schedule", ['end_now' => '1'])->assertForbidden();
        $this->assertFalse($a->fresh()->isExpired());
    }
}
