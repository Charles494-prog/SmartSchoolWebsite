<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StructuredNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_name_is_split_on_save(): void
    {
        $u = User::factory()->create(['name' => 'Juan dela Cruz Jr.']);
        $this->assertSame(['Juan', 'dela Cruz', 'Jr.'], [$u->first_name, $u->last_name, $u->suffix]);
    }

    public function test_parts_rebuild_display_name_and_no_middle_name_clears_it(): void
    {
        $u = User::factory()->create();
        $u->update(['first_name' => 'Ana', 'middle_name' => 'X', 'last_name' => 'Reyes', 'no_middle_name' => true]);
        $this->assertSame('Ana Reyes', $u->fresh()->name);
        $this->assertNull($u->fresh()->middle_name);
    }

    public function test_profile_saves_separate_name_fields(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $u = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($u)->get('/profile')->assertOk()->assertSee('name="first_name"', false)->assertSee('No middle name');
        $this->actingAs($u)->put('/profile', ['first_name' => 'Maria Cristina', 'middle_name' => 'Santos', 'last_name' => 'de los Reyes', 'suffix' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Maria Cristina Santos de los Reyes', $u->fresh()->name);
        $this->assertSame('de los Reyes, Maria Cristina S.', $u->fresh()->formattedName('last_first_mi'));
    }
}
