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

    public function test_live_message_reaches_recipient_once_and_box_never_adds_it_twice(): void
    {
        [$a, $b, $c] = $this->pair();
        $sent = [];
        Event::listen(MessageSent::class, function (MessageSent $e) use (&$sent) {
            $sent[] = $e;
        });
        $first = $this->actingAs($a)->postJson('/chat/'.$c->id, ['body' => 'First'])->assertOk()->json('id');
        $this->assertCount(1, $sent);
        $this->assertSame(['private-chat.user.'.$b->id], array_map(fn ($ch) => $ch->name, $sent[0]->broadcastOn()));
        $this->assertSame($c->id, $sent[0]->broadcastWith()['conversation_id']);
        $this->postJson('/chat/'.$c->id, ['body' => 'Second'])->assertOk();
        // Two simultaneous refreshes (live event + "sent" whisper) ask with the same "after" id and get the same rows,
        // so the chat box must merge by id and run one load at a time.
        $rows = $this->actingAs($b)->getJson('/chat/'.$c->id.'?with_seen=1&after='.$first)->assertOk()->json('messages');
        $this->assertSame(['Second'], array_column($rows, 'body'));
        $html = $this->actingAs($a)->followingRedirects()->get('/dashboard')->getContent();
        $this->assertStringContainsString('addMsgs(list)', $html);
        $this->assertStringContainsString('if (this.loading) { this.loadAgain = true; return }', $html);
        $this->assertStringNotContainsString('this.msgs.push(m)', $html);
    }
}
