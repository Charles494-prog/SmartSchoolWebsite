<?php

namespace Tests\Feature;

use App\Models\PaymentChannel;
use App\Models\StudentAccount;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_link_in_the_middle_of_the_home_page_opens_for_the_person_who_sees_it(): void
    {
        $this->seed(DemoSeeder::class);
        foreach (['admin', 'registrar', 'cashier', 'teacher'] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $page = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
            $main = substr($page, (int) strpos($page, '<main'));
            preg_match_all('~href="([^"#]+)"~', $main, $links);
            $this->assertNotEmpty($links[1]);
            foreach (array_unique($links[1]) as $link) {
                $link = html_entity_decode($link);
                if (str_starts_with($link, '/') || str_starts_with($link, url('/'))) {
                    $this->assertNotSame(403, $this->actingAs($user)->get($link)->getStatusCode(), "$role: $link");
                }
            }
        }
    }

    public function test_the_cash_note_says_also_only_next_to_another_way_to_pay(): void
    {
        $this->seed(DemoSeeder::class);
        $student = StudentAccount::all()->first(fn ($account) => $account->balance() > 0 && $account->enrollment?->student?->user)->enrollment->student->user;
        $address = route('portal.account', [], false);
        $this->assertSame(0, PaymentChannel::count());
        $this->actingAs($student)->get($address)->assertOk()->assertSee(__('payments.cash_only_note'))->assertDontSee(__('payments.cash_family_note'));
        PaymentChannel::create(['name' => 'GCash', 'kind' => 'gcash', 'provider' => 'gcash', 'account_name' => 'School', 'account_number' => '09170000000', 'is_active' => true]);
        $this->actingAs($student)->get($address)->assertOk()->assertSee(__('payments.cash_family_note'));
        PaymentChannel::query()->update(['is_active' => false]);
        $this->actingAs($student)->get($address)->assertOk()->assertSee(__('payments.cash_only_note'))->assertDontSee(__('payments.cash_family_note'));
    }
}
