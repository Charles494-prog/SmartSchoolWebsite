<?php

namespace Tests\Feature;

use App\Models\IdentifierType;
use App\Models\Setting;
use App\Models\User;
use App\Support\CountryPack;
use App\Support\Identifiers;
use App\Support\IdPattern;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentifiersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_lrn_is_seeded_as_a_registry_entry_with_plain_messages(): void
    {
        $t = IdentifierType::where('key', 'lrn')->firstOrFail();
        $this->assertSame('Enter a 12-digit LRN.', Identifiers::problem($t, '12345'));
        $this->assertSame('Use numbers only for the LRN.', Identifiers::problem($t, '12345678901A'));
        $this->assertNull(Identifiers::problem($t, '123456789012'));
    }

    public function test_duplicate_and_checksum_rules(): void
    {
        $t = IdentifierType::create(['key' => 'card', 'label' => 'Card No.', 'digits_only' => true, 'checksum' => 'luhn', 'unique_scope' => 'system']);
        $this->assertNull(Identifiers::problem($t, '79927398713'));
        $this->assertStringContainsString('typo', Identifiers::problem($t, '79927398710'));
    }

    public function test_patterns_never_reuse_numbers(): void
    {
        Setting::put('student_no_pattern', 'S{YY}-{SEQ:4}');
        $a = IdPattern::next('student', ['year' => '2027']);
        $b = IdPattern::next('student', ['year' => '2027']);
        $this->assertSame(['S27-0001', 'S27-0002'], [$a, $b]);
        $this->assertTrue(IdPattern::valid('{YEAR}-{SEQ:5}'));
        $this->assertFalse(IdPattern::valid('{YEAR}-fixed'));
    }

    public function test_switching_country_pack_previews_and_keeps_data(): void
    {
        $preview = CountryPack::preview('generic');
        $this->assertContains('National student ID', $preview['new_identifiers']);
        $this->actingAs($this->admin())->post(route('country-pack.apply'), ['pack' => 'generic'])->assertRedirect();
        $this->assertSame('generic', Setting::get('country_pack'));
        $this->assertSame('$', Setting::get('currency_symbol'));
        $this->assertTrue(IdentifierType::where('key', 'lrn')->exists()); // nothing deleted
    }

    public function test_admin_can_manage_id_types_and_others_cannot(): void
    {
        $this->actingAs($this->admin())->get(route('crud.index', 'identifier-types'))->assertOk()->assertSee('Country preset')->assertSee('LRN');
        $this->actingAs(User::factory()->create(['role' => 'registrar', 'is_active' => true, 'onboarded_at' => now()]))
            ->get(route('crud.index', 'identifier-types'))->assertForbidden();
    }
}
