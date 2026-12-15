<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use App\Support\CountryPack;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatHealthCrudI18nTest extends TestCase
{
    use RefreshDatabase;

    private function filAdmin(): User
    {
        $this->seed(DemoSeeder::class);
        $u = User::where('role', 'admin')->first();
        $u->update(['preferences' => array_merge($u->preferences ?? [], ['locale' => 'fil'])]);

        return $u;
    }

    private function assertNoEnglish($res, array $literals): void
    {
        foreach ($literals as $l) {
            $res->assertDontSee($l, false);
        }
    }

    public function test_system_health_and_chat_render_in_filipino(): void
    {
        $res = $this->actingAs($this->filAdmin())->get(route('system-health.index'))->assertOk()
            ->assertSee(__('health.open_db', [], 'fil'))
            ->assertSee(__('chat.type_message', [], 'fil'), false);

        $this->assertNoEnglish($res, [
            'No database check yet.', 'Open database health', 'No chats yet.', '>Start a chat<',
            'Say hello to start the conversation.', 'placeholder="Type a message…"',
            'Pick a chat on the left', 'title="Back"', 'title="Close"',
        ]);
    }

    public function test_crud_panels_and_form_render_in_filipino(): void
    {
        $u = $this->filAdmin();

        $rooms = $this->actingAs($u)->get(route('crud.index', 'rooms'))->assertOk();
        $this->assertNoEnglish($rooms, ['Generate rooms for a grade level', 'Extra spare rooms', '>Generate rooms<']);

        $ids = $this->actingAs($u)->get(route('crud.index', 'identifier-types'))->assertOk();
        $this->assertNoEnglish($ids, ["Loads that country's IDs", 'See what changes', '>Country preset<']);

        $form = $this->actingAs($u)->get(route('crud.create', 'rooms'))->assertOk();
        $this->assertNoEnglish($form, ['are required.', 'class="btn min-h-11">Cancel</a>']);
    }

    public function test_crud_flash_messages_and_setup_headings_are_in_filipino(): void
    {
        $u = $this->filAdmin();
        $room = Room::create(['name' => 'ZzRoom'.random_int(1000, 9999)]);
        $this->actingAs($u)->delete(route('crud.destroy', ['rooms', $room->id]))
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Na-delete') || str_contains($m, 'Nailipat sa trash'));
        $this->actingAs($u)->post(route('crud.bulk-destroy', 'rooms'), [])
            ->assertSessionHasErrors(['ids' => __('crud.flash_select_rows', [], 'fil')]);
        $this->actingAs($u)->post(route('country-pack.apply'), ['pack' => array_key_first(CountryPack::all())])
            ->assertSessionHas('ok', __('crud.flash_country_pack', [], 'fil'));
        $this->actingAs($u)->get(route('school-setup.edit', 'chat'))->assertOk()
            ->assertSee(__('setup.sections.chat.desc', [], 'fil'))
            ->assertSee(__('setup.sections.data.title', [], 'fil'))
            ->assertDontSee('How chat messages reach people.');
        $this->assertNotSame(__('crud.flash_in_use', ['thing' => 'x'], 'en'), __('crud.flash_in_use', ['thing' => 'x'], 'fil'));
    }

    public function test_chat_box_never_adds_the_same_message_twice(): void
    {
        $html = $this->actingAs($this->filAdmin())->get('/messages')->assertOk()->getContent();
        // Concurrent live event + whisper + poll must not push duplicate ids (duplicate x-for keys froze the list).
        $this->assertStringContainsString('fetchMsgs(scroll)', $html);
        $this->assertStringContainsString('const fresh = d.messages.filter(m => !have.has(m.id))', $html);
        $this->assertStringContainsString('if (this.loading) { this.reload = true', $html);
        $this->assertSame(substr_count($html, 'this.msgs.push(m)'), substr_count($html, 'if (!this.msgs.some(x => x.id === m.id)) this.msgs.push(m)'));
    }
}
