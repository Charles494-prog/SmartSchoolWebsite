<?php

namespace Tests\Feature;

use App\Models\User;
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
}
