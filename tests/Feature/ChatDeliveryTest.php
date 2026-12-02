<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Http\Controllers\ChatController;
use App\Models\Conversation;
use App\Models\Setting;
use App\Models\User;
use App\Services\Chat;
use App\Support\ChatDelivery;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class ChatDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->first();
    }

    private function pair(): array
    {
        $a = User::where('role', 'teacher')->first();
        $b = Chat::contacts($a)->first();
        $c = Conversation::create(['subject' => '']);
        $c->users()->attach($a->id, ['last_read_at' => now()]);
        $c->users()->attach($b->id, ['last_read_at' => null]);

        return [$a, $b, $c];
    }

    public function test_wizard_part_and_settings_show_three_options(): void
    {
        $this->actingAs($this->admin())->get('/setup-wizard/chat')->assertOk()
            ->assertSee('Simple refresh')->assertSee('Reverb (built-in live server)')->assertSee('Your own WebSocket service');
        $this->get('/settings/school-setup/chat')->assertOk()->assertSee('Test connection');
    }

    public function test_delivery_must_be_a_known_option(): void
    {
        $this->actingAs($this->admin())->post('/settings/school-setup/chat', ['chat_delivery' => 'carrier-pigeon'])->assertSessionHasErrors('chat_delivery');
        $this->post('/settings/school-setup/chat', ['chat_delivery' => 'custom'])->assertSessionHasErrors(['ws_host', 'ws_key', 'ws_secret']);
        $this->assertSame('poll', ChatDelivery::mode());
    }

    public function test_custom_secret_is_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->admin())->post('/settings/school-setup/chat', ['chat_delivery' => 'custom', 'ws_host' => 'ws.example.com', 'ws_port' => 443, 'ws_app_id' => '1', 'ws_key' => 'k1', 'ws_secret' => 'super-secret-value', 'ws_tls' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('custom', ChatDelivery::mode());
        $this->assertNotSame('super-secret-value', Setting::get('chat.ws_secret'));
        $this->assertSame('super-secret-value', ChatDelivery::secret());
        $this->get('/settings/school-setup/chat')->assertDontSee('super-secret-value');
        // Saving again without a secret keeps the old one.
        $this->post('/settings/school-setup/chat', ['chat_delivery' => 'custom', 'ws_host' => 'ws.example.com', 'ws_app_id' => '1', 'ws_key' => 'k1'])->assertSessionHasNoErrors();
        $this->assertSame('super-secret-value', ChatDelivery::secret());
    }

    public function test_test_connection_is_admin_only_and_throttled(): void
    {
        $body = ['ws_host' => '127.0.0.1', 'ws_port' => 1, 'ws_app_id' => '1', 'ws_key' => 'k', 'ws_secret' => 's', 'ws_tls' => 0];
        $this->actingAs(User::where('role', 'teacher')->first())->postJson('/settings/chat-test', $body)->assertForbidden();
        $this->actingAs($this->admin());
        $this->postJson('/settings/chat-test', $body)->assertOk()->assertJson(['ok' => false]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/settings/chat-test', $body);
        }
        $this->postJson('/settings/chat-test', $body)->assertStatus(429);
    }

    public function test_only_members_may_join_a_conversation_channel(): void
    {
        [$a, $b, $c] = $this->pair();
        $outsider = User::whereNotIn('id', [$a->id, $b->id])->where('role', 'student')->first();
        $channels = Broadcast::getChannels();
        $conv = $channels['conversation.{conversation}'];
        $this->assertTrue((bool) $conv($a, $c));
        $this->assertFalse((bool) $conv($outsider, $c));
        $inbox = $channels['chat.user.{id}'];
        $this->assertTrue($inbox($a, $a->id));
        $this->assertFalse($inbox($a, $b->id));
    }

    public function test_message_still_saved_when_live_server_is_down(): void
    {
        [$a, $b, $c] = $this->pair();
        Event::listen(MessageSent::class, fn () => throw new RuntimeException('Reverb is down'));
        $this->assertFalse(ChatController::broadcast(new MessageSent($c->messages()->create(['user_id' => $a->id, 'body' => 'x']), $a->name, [$b->id])));
        $this->actingAs($a)->postJson('/chat/'.$c->id, ['body' => 'Hello'])->assertOk();
        $this->actingAs($b)->getJson('/chat/'.$c->id)->assertOk()->assertJsonFragment(['body' => 'Hello']);
    }

    public function test_live_event_and_fetch_deliver_each_message_once(): void
    {
        [$a, $b, $c] = $this->pair();
        Event::fake([MessageSent::class]);
        $first = $this->actingAs($a)->postJson('/chat/'.$c->id, ['body' => 'One'])->json('id');
        $this->actingAs($a)->postJson('/chat/'.$c->id, ['body' => 'Two'])->assertOk();
        Event::assertDispatched(MessageSent::class, fn ($e) => $e->recipients === [$b->id] && $e->broadcastAs() === 'message.sent');

        $rows = $this->actingAs($b)->getJson('/chat/'.$c->id.'?with_seen=1&after='.$first)->assertOk()->json('messages');
        $this->assertSame(['Two'], array_column($rows, 'body'));

        // The receiver's list must survive the live event, the 'sent' whisper and polling arriving together:
        // fetches are serialized and de-duplicated by id (a duplicate x-for key froze the list until reload).
        $html = $this->actingAs($b)->get('/messages')->assertOk()->getContent();
        $this->assertStringContainsString('if (this.loading) { this.reload = true', $html);
        $this->assertStringContainsString('!this.msgs.some(x => x.id === m.id)', $html);
    }

    public function test_unread_count_and_badge(): void
    {
        [$a, $b, $c] = $this->pair();
        $this->actingAs($a)->postJson('/chat/'.$c->id, ['body' => 'One'])->assertOk();
        $this->postJson('/chat/'.$c->id, ['body' => 'Two'])->assertOk();
        $this->actingAs($b)->getJson('/chat')->assertJson(['unread_messages' => 2]);
        $this->getJson('/chat/'.$c->id)->assertOk();
        $this->getJson('/chat')->assertJson(['unread_messages' => 0]);
        $this->followingRedirects()->get('/dashboard')->assertOk()->assertSee('data-chat-badge', false);
    }

    public function test_chat_box_starts_once_and_never_appends_a_message_twice(): void
    {
        $html = $this->actingAs($this->admin())->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('chatBox(', $html);
        // Alpine runs init() on its own; an extra x-init would start two pollers and two live listeners.
        $this->assertDoesNotMatchRegularExpression('/x-data="chatBox\([^"]*"\s+x-init=/', $html);
        $this->assertStringContainsString('if (this.started) return;', $html);
        $this->assertStringContainsString('d.messages.filter(m => !have.has(m.id))', $html);
        $this->assertStringContainsString('if (this.loading) { this.reload = true; return }', $html);
    }
}
