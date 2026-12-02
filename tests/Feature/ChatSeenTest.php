<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Chat;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatSeenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    /** @return array{User, User, Conversation} */
    private function pair(): array
    {
        $a = User::where('role', 'teacher')->first();
        $b = Chat::contacts($a)->first();
        $c = Conversation::create(['subject' => '']);
        $c->users()->attach($a->id, ['last_read_at' => now()]);
        $c->users()->attach($b->id, ['last_read_at' => null]);

        return [$a, $b, $c];
    }

    public function test_seen_upto_follows_the_other_persons_reads(): void
    {
        [$a, $b, $c] = $this->pair();
        $first = $this->actingAs($a)->postJson("/chat/{$c->id}", ['body' => 'Hello'])->assertOk()->json('id');

        $this->getJson("/chat/{$c->id}?with_seen=1")->assertOk()
            ->assertJsonPath('seen_upto', 0)->assertJsonPath('seen_at', null)->assertJsonCount(1, 'messages');

        // The other person opens the chat: my message is now seen.
        $this->travel(1)->minutes();
        $this->actingAs($b)->getJson("/chat/{$c->id}?with_seen=1")->assertOk()->assertJsonPath('messages.0.mine', false);
        $this->actingAs($a)->getJson("/chat/{$c->id}?with_seen=1")->assertJsonPath('seen_upto', $first)
            ->assertJsonPath('seen_at', fn ($v) => is_string($v) && preg_match('/(AM|PM)$/', $v) === 1);

        // A newer message is not seen until they read again.
        $this->travel(1)->minutes();
        $second = $this->postJson("/chat/{$c->id}", ['body' => 'Are you there?'])->json('id');
        $this->getJson("/chat/{$c->id}?with_seen=1")->assertJsonPath('seen_upto', $first);
        $this->travel(1)->minutes();
        $this->actingAs($b)->getJson("/chat/{$c->id}?with_seen=1&after={$first}")->assertJsonCount(1, 'messages');
        $this->actingAs($a)->getJson("/chat/{$c->id}?with_seen=1&after={$second}")
            ->assertJsonPath('seen_upto', $second)->assertJsonCount(0, 'messages');
    }

    public function test_without_with_seen_the_plain_list_is_returned(): void
    {
        [$a, , $c] = $this->pair();
        $this->actingAs($a)->postJson("/chat/{$c->id}", ['body' => 'Hi'])->assertOk();
        $this->getJson("/chat/{$c->id}")->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Hi');
    }

    public function test_outsiders_cannot_read_or_mark_seen(): void
    {
        [$a, $b, $c] = $this->pair();
        $this->actingAs($a)->postJson("/chat/{$c->id}", ['body' => 'Private']);
        $outsider = User::whereNotIn('id', [$a->id, $b->id])->first();
        $this->actingAs($outsider)->getJson("/chat/{$c->id}?with_seen=1")->assertForbidden();
        $this->actingAs($outsider)->postJson("/chat/{$c->id}", ['body' => 'x'])->assertForbidden();
        $this->assertNull($c->users()->where('users.id', $b->id)->first()->pivot->last_read_at);
        $this->actingAs($a)->getJson("/chat/{$c->id}?with_seen=1")->assertJsonPath('seen_upto', 0);
    }

    public function test_people_carry_their_photo_when_they_have_one(): void
    {
        Storage::fake('local');
        [$a, $b] = $this->pair();
        Storage::disk('local')->put('avatars/b.jpg', 'img');
        $b->update(['avatar_path' => 'avatars/b.jpg']);

        $url = $this->actingAs($a)->getJson('/chat')->assertOk()->json('conversations.0.with.photo');
        $this->assertStringContainsString('/profile/photo/'.$b->id, (string) $url);
        $this->postJson('/chat/start', ['to' => $b->id])->assertJsonPath('with.photo', $url);
        $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->assertOk();

        $b->update(['avatar_path' => null]);
        $this->getJson('/chat')->assertJsonPath('conversations.0.with.photo', null)
            ->assertJsonPath('conversations.0.with.initials', fn ($v) => $v !== '');
    }

    public function test_chat_markup_has_photo_avatars_and_one_box_per_page(): void
    {
        [$a] = $this->pair();
        $html = $this->actingAs($a)->get('/messages')->assertOk()->getContent();
        $this->assertStringContainsString('data-chat-page', $html);
        $this->assertStringContainsString('current.with.photo', $html);
        $this->assertStringContainsString('data-seen-marker', $html);
        $this->assertSame(1, substr_count($html, 'x-data="chatBox('));
    }
}
