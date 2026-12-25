<?php

use App\Models\AccountCharge;
use App\Models\Employee;
use App\Models\OnlineCheckout;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\PaymentProof;
use App\Models\Payroll;
use App\Models\SchoolService;
use App\Models\ServiceRequest;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\StudentAccount;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$name = (string) getenv('DB_DATABASE');
if (! str_contains($name, 'race')) {
    fwrite(STDERR, "Refusing: DB_DATABASE must be a throwaway database with \"race\" in its name.\n");
    exit(2);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('DB_CONNECTION') === 'sqlite') {
    touch($name);
}
Artisan::call('migrate:fresh', ['--force' => true]);
Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

$rounds = (int) (getenv('RACE_ROUNDS') ?: 4);
$only = getenv('RACE_ONLY') ?: '';
$failed = 0;

$send = function (array $jobs): array {
    $start = microtime(true) + 1.6 + 0.12 * count($jobs);
    $running = [];
    foreach ($jobs as [$user, $path, $data]) {
        $pipes = [];
        $p = proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) $user, $path, json_encode($data), sprintf('%.4F', $start)], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $running[] = [$p, $pipes[1]];
    }
    $out = [];
    foreach ($running as [$p, $pipe]) {
        $out[] = json_decode((string) stream_get_contents($pipe), true) ?? ['status' => 0, 'why' => 'no answer'];
        fclose($pipe);
        proc_close($p);
    }

    return $out;
};

$scenario = function (string $title, callable $prepare, callable $judge) use ($rounds, $only, $send, &$failed) {
    if ($only !== '' && ! preg_match('~'.$only.'~', $title)) {
        return;
    }
    $good = 0;
    $notes = [];
    for ($i = 0; $i < $rounds; $i++) {
        DB::table('cache')->delete();
        [$jobs, $state] = $prepare();
        $answers = $send($jobs);
        $crashes = array_values(array_filter($answers, fn ($a) => $a['status'] >= 500 || $a['status'] === 0));
        [$right, $note] = $judge($state, $answers);
        $good += $right && ! $crashes ? 1 : 0;
        $notes[] = $note.($crashes ? ' | '.count($crashes).' error page(s): '.mb_substr((string) $crashes[0]['why'], 0, 60) : '');
    }
    $failed += $good < $rounds ? 1 : 0;
    echo ($good === $rounds ? 'RIGHT' : 'WRONG')." $good/$rounds  $title\n";
    foreach (array_count_values($notes) as $note => $times) {
        echo "        {$times}x $note\n";
    }
};

$key = fn () => (string) Str::uuid();
$said = fn (array $answers, string $field) => count(array_filter($answers, fn ($a) => ! empty($a[$field])));
$student = StudentAccount::with('enrollment.student.user')->get()->first(fn ($a) => $a->enrollment->student->user && $a->enrollment->student->currentEnrollment()?->account?->id === $a->id);
$kid = $student->enrollment->student;
$buyer = $kid->guardians()->whereNotNull('user_id')->first()?->user_id ?? $kid->user_id;
$cashier = User::where('role', 'cashier')->value('id');
$cashiers = [$cashier, User::where('role', 'admin')->value('id')];
$store = User::where('role', 'bookstore')->value('id');
$owing = fn () => StudentAccount::with('enrollment')->get()->first(fn ($a) => $a->id !== $student->id && $a->balance() > 1000);
$placed = function (int $stock = 5) use ($kid, $student, $buyer) {
    $item = ShopItem::create(['name' => 'Race '.Str::random(5), 'category' => 'book', 'price' => 50, 'stock' => $stock]);
    $order = ShopOrder::create(['student_id' => $kid->id, 'student_account_id' => $student->id, 'ordered_by' => $buyer, 'total' => 100]);
    $order->lines()->create(['shop_item_id' => $item->id, 'name' => $item->name, 'qty' => 2, 'price' => 50]);

    return [$order, $item];
};

$scenario('last item: 6 people buy the only one left', function () use ($kid, $buyer, $key) {
    $item = ShopItem::create(['name' => 'Last '.Str::random(5), 'category' => 'book', 'price' => 50, 'stock' => 1]);

    return [array_map(fn () => [$buyer, "/portal/shop/{$kid->id}", ['_idem' => $key(), 'cart' => [['id' => $item->id, 'qty' => 1]]]], range(1, 6)), $item];
}, function ($item, $answers) use ($said) {
    $sold = ShopOrder::whereHas('lines', fn ($q) => $q->where('shop_item_id', $item->id))->count();
    $left = ShopItem::whereKey($item->id)->value('stock');

    return [$sold === 1 && $left === 0 && $said($answers, 'error') === 5, "sold $sold of 1, stock left $left, told sold out: ".$said($answers, 'error')];
});

$scenario('two baskets: same items in opposite order', function () use ($kid, $buyer, $key) {
    [$a, $b] = array_map(fn () => ShopItem::create(['name' => 'Pair '.Str::random(5), 'category' => 'book', 'price' => 50, 'stock' => 20]), [1, 2]);
    $jobs = array_map(fn ($i) => [$buyer, "/portal/shop/{$kid->id}", ['_idem' => $key(), 'cart' => array_map(fn ($x) => ['id' => $x->id, 'qty' => 1], $i % 2 ? [$a, $b] : [$b, $a])]], range(1, 6));

    return [$jobs, [$a, $b]];
}, function ($items) {
    $left = array_map(fn ($i) => ShopItem::whereKey($i->id)->value('stock'), $items);
    $sold = ShopOrder::whereHas('lines', fn ($q) => $q->where('shop_item_id', $items[0]->id))->count();

    return [$left === [14, 14] && $sold === 6, "orders $sold of 6, stock left {$left[0]} and {$left[1]} (should be 14 and 14)"];
});

$scenario('order approved 4 times at once', function () use ($placed, $store, $key) {
    [$order] = $placed();

    return [array_map(fn () => [$store, "/bookstore/orders/{$order->id}", ['_idem' => $key(), 'status' => 'approved']], range(1, 4)), $order];
}, function ($order) {
    $n = AccountCharge::where('shop_order_id', $order->id)->count();

    return [$n === 1, "charged $n time(s)"];
});

$scenario('order declined 4 times at once', function () use ($placed, $store, $key) {
    [$order, $item] = $placed();

    return [array_map(fn () => [$store, "/bookstore/orders/{$order->id}", ['_idem' => $key(), 'status' => 'cancelled', 'reason' => 'Damaged']], range(1, 4)), $item];
}, function ($item) {
    $n = ShopItem::whereKey($item->id)->value('stock');

    return [$n === 7, "stock back to $n (should be 7)"];
});

$scenario('order approved and declined at once', function () use ($placed, $store, $key) {
    [$order] = $placed();
    $path = "/bookstore/orders/{$order->id}";

    return [[[$store, $path, ['_idem' => $key(), 'status' => 'approved']], [$store, $path, ['_idem' => $key(), 'status' => 'cancelled', 'reason' => 'Damaged']],
        [$store, $path, ['_idem' => $key(), 'status' => 'approved']], [$store, $path, ['_idem' => $key(), 'status' => 'cancelled', 'reason' => 'Damaged']]], $order];
}, function ($order) {
    $status = $order->fresh()->status;
    $due = AccountCharge::where('shop_order_id', $order->id)->where('is_void', false)->count();

    return [$due === ($status === 'approved' ? 1 : 0), "order $status with $due open charge(s)"];
});

$scenario('payment proof approved 4 times at once', function () use ($owing, $cashiers, $key, $buyer) {
    $a = $owing();
    $proof = PaymentProof::create(['student_account_id' => $a->id, 'amount' => 100, 'reference' => 'R'.Str::random(6), 'paid_on' => today()->toDateString(), 'screenshot_path' => 'x.png', 'status' => 'pending', 'submitted_by' => $buyer]);

    return [array_map(fn ($i) => [$cashiers[$i % 2], "/finance/online/{$proof->id}", ['_idem' => $key(), 'action' => 'approve']], range(1, 4)), $proof];
}, function ($proof) {
    $n = Payment::where('reference', $proof->reference)->count();

    return [$n === 1, "$n official receipt(s)"];
});

$scenario('payment proof approved and rejected at once', function () use ($owing, $cashiers, $key, $buyer) {
    $a = $owing();
    $proof = PaymentProof::create(['student_account_id' => $a->id, 'amount' => 100, 'reference' => 'R'.Str::random(6), 'paid_on' => today()->toDateString(), 'screenshot_path' => 'x.png', 'status' => 'pending', 'submitted_by' => $buyer]);
    $path = "/finance/online/{$proof->id}";

    return [[[$cashiers[0], $path, ['_idem' => $key(), 'action' => 'approve']], [$cashiers[1], $path, ['_idem' => $key(), 'action' => 'reject', 'note' => 'Blurry']]], $proof];
}, function ($proof) {
    $status = $proof->fresh()->status;
    $n = Payment::where('reference', $proof->reference)->count();

    return [$n === ($status === 'approved' ? 1 : 0), "proof $status with $n receipt(s)"];
});

$scenario('cashier: same form sent 4 times at once', function () use ($owing, $cashier, $key) {
    $a = $owing();
    $data = ['_idem' => $key(), 'amount' => 100, 'method' => 'bank', 'reference' => 'S'.Str::random(6)];

    return [array_map(fn () => [$cashier, "/finance/accounts/{$a->enrollment_id}/pay", $data], range(1, 4)), $data['reference']];
}, function ($ref, $answers) use ($said) {
    $n = Payment::where('reference', $ref)->count();
    $same = count(array_unique(array_filter(array_column($answers, 'ok'))));

    return [$n === 1 && $same === 1 && $said($answers, 'ok') === 4, "$n receipt(s), ".$said($answers, 'ok')." told it was saved, $same different answer(s)"];
});

$scenario('two cashiers take the full balance at once', function () use ($owing, $cashiers, $key) {
    $a = $owing();
    $ref = 'F'.Str::random(6);

    return [array_map(fn ($i) => [$cashiers[$i % 2], "/finance/accounts/{$a->enrollment_id}/pay", ['_idem' => $key(), 'amount' => $a->balance(), 'method' => 'bank', 'reference' => $ref]], range(1, 4)), [$a, $ref]];
}, function ($s) {
    $n = Payment::where('reference', $s[1])->count();
    $left = $s[0]->fresh()->balance();

    return [$n === 1 && abs($left) < 0.01, "$n receipt(s), balance ".($left < 0 ? 'below zero' : ($left > 0 ? 'still owed' : 'zero'))];
});

$scenario('cashiers paying different students at once', function () use ($cashiers, $key, $student) {
    $all = StudentAccount::get()->filter(fn ($a) => $a->id !== $student->id && $a->balance() > 100)->take(5)->values();
    $ref = 'D'.Str::random(6);

    return [$all->map(fn ($a, $i) => [$cashiers[$i % 2], "/finance/accounts/{$a->enrollment_id}/pay", ['_idem' => $key(), 'amount' => 10, 'method' => 'bank', 'reference' => $ref]])->all(), [$ref, $all->count()]];
}, function ($s) {
    $n = Payment::where('reference', $s[0])->count();

    return [$n === $s[1], "$n of {$s[1]} payments saved"];
});

$gateway = PaymentGateway::paymongo();
$gateway->update(['enabled' => true, 'mode' => 'test', 'methods' => ['gcash'], 'test_secret_key' => 'sk_test_race', 'test_public_key' => 'pk_test_race', 'test_webhook_secret' => 'whsk_race', 'test_webhook_id' => 'hook_race']);
$amount = 100;
foreach (['same form' => true, 'two tabs' => false] as $label => $same) {
    $scenario("online checkout opened 4 times at once ($label)", function () use ($kid, $buyer, $key, $same, &$amount) {
        $amount++;
        $one = $key();
        if ($kid->currentEnrollment()->account->balance() < 500) {
            AccountCharge::create(['student_account_id' => $kid->currentEnrollment()->account->id, 'description' => 'Race', 'amount' => 5000]);
        }

        return [array_map(fn () => [$buyer, "/portal/pay-gateway/{$kid->id}/paymongo", ['_idem' => $same ? $one : $key(), 'amount' => $amount, 'purpose' => 'Race']], range(1, 4)), $amount];
    }, function ($amount, $answers) {
        $n = OnlineCheckout::where('amount', $amount)->count();
        $links = count(array_unique(array_filter(array_column($answers, 'to'), fn ($to) => str_contains((string) $to, 'checkout.paymongo.com'))));

        return [$n === 1 && $links === 1, "$n checkout(s) opened, $links different payment page(s)"];
    });
}

$scenario('document request sent 4 times at once', function () use ($kid, $buyer, $key) {
    $service = SchoolService::create(['name' => 'Race doc '.Str::random(5), 'fee' => 50, 'days' => 1, 'is_active' => true]);
    $data = ['_idem' => $key(), 'school_service_id' => $service->id, 'copies' => 1];

    return [array_map(fn () => [$buyer, "/portal/services/{$kid->id}", $data], range(1, 4)), $service];
}, function ($service, $answers) use ($said) {
    $n = ServiceRequest::where('school_service_id', $service->id)->count();
    $c = AccountCharge::where('description', $service->name)->count();

    return [$n === 1 && $c === 1 && $said($answers, 'ok') === 4, "$n request(s), $c charge(s), ".$said($answers, 'ok').' told it was saved'];
});

$checkout = fn ($a, $amount) => OnlineCheckout::create(['provider' => 'paypal', 'checkout_id' => 'o'.Str::random(10), 'student_account_id' => $a->id, 'user_id' => $buyer, 'amount' => $amount, 'description' => 'Race', 'livemode' => false, 'is_test' => false, 'status' => 'pending']);

$scenario('confirmed online payment arrives 4 times at once', function () use ($owing, $checkout) {
    $c = $checkout($owing(), 100);
    $ref = 'G'.Str::random(8);

    return [array_fill(0, 4, [0, "settle:{$c->id}:$ref", []]), [$c, $ref]];
}, function ($s) {
    $n = Payment::where('reference', $s[1])->count();

    return [$n === 1 && $s[0]->fresh()->status === 'paid', "$n official receipt(s), checkout ".$s[0]->fresh()->status];
});

$scenario('confirmed online payment while a cashier takes the same balance', function () use ($owing, $checkout, $cashiers, $key) {
    $a = $owing();
    $c = $checkout($a, 100);
    $ref = 'M'.Str::random(8);
    $full = [$cashiers[0], "/finance/accounts/{$a->enrollment_id}/pay", ['_idem' => $key(), 'amount' => $a->balance(), 'method' => 'bank', 'reference' => $ref.'C']];

    return [[[0, "settle:{$c->id}:$ref", []], $full, [0, "settle:{$c->id}:$ref", []]], [$a, $ref]];
}, function ($s) {
    $online = Payment::where('reference', $s[1])->count();
    $cash = Payment::where('reference', $s[1].'C')->count();
    $left = round($s[0]->fresh()->balance(), 2);

    return [$online === 1 && ($cash ? $left === -100.0 : $left > 0), "$online online receipt(s), $cash cashier receipt(s), balance ".($left < 0 ? $left : 'still owed')];
});

$scenario('receipt voided 4 times at once', function () use ($owing, $key) {
    $a = $owing();
    $before = $a->balance();
    $p = $a->payments()->create(['amount' => 100, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'or_number' => 'V-'.Str::random(8)]);
    $admin = User::where('role', 'admin')->value('id');

    return [array_map(fn () => [$admin, route('finance.void', $p, false), ['_idem' => $key(), 'void_reason' => 'Race']], range(1, 4)), [$a, $before]];
}, function ($s) {
    $now = $s[0]->fresh()->balance();

    return [abs($now - $s[1]) < 0.01, 'balance back to what it was: '.(abs($now - $s[1]) < 0.01 ? 'yes' : 'no')];
});

$scenario('order handed over and declined at once', function () use ($placed, $store, $key, $student) {
    [$order, $item] = $placed();
    ShopOrder::withoutStepChecks(fn () => $order->update(['status' => 'ready', 'student_account_id' => $student->id]));
    $charge = AccountCharge::create(['student_account_id' => $student->id, 'shop_order_id' => $order->id, 'description' => 'Race order', 'amount' => 0]);
    $path = "/bookstore/orders/{$order->id}";

    return [[[$store, $path, ['_idem' => $key(), 'status' => 'released']], [$store, $path, ['_idem' => $key(), 'status' => 'cancelled', 'reason' => 'Race']],
        [$store, $path, ['_idem' => $key(), 'status' => 'released']], [$store, $path, ['_idem' => $key(), 'status' => 'cancelled', 'reason' => 'Race']]], [$order, $item, $charge]];
}, function ($s) {
    $status = $s[0]->fresh()->status;
    $stock = ShopItem::whereKey($s[1]->id)->value('stock');

    return [in_array($status, ['released', 'cancelled'], true) && $stock === ($status === 'released' ? 5 : 7), "order $status, stock $stock"];
});

$scenario('two people edit the same payslip at once', function () use ($key) {
    $payroll = Payroll::create(['period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'prepared_by' => 1]);
    $form = ['basic_pay' => 1000, 'allowances' => 0, 'sss' => 10, 'philhealth' => 10, 'pagibig' => 10, 'withholding_tax' => 0, 'other_deductions' => 0];
    $item = $payroll->items()->create($form + ['employee_id' => Employee::value('id'), 'net_pay' => 970]);
    $admin = User::where('role', 'admin')->value('id');

    return [array_map(fn ($change) => [$admin, "/payroll/items/{$item->id}", ['_method' => 'PUT', '_idem' => $key()] + $change + $form], [['basic_pay' => 2000], ['sss' => 50], ['basic_pay' => 2000], ['sss' => 50]]), $item];
}, function ($item) {
    $i = $item->fresh();
    $sum = $i->basic_pay + $i->allowances - $i->sss - $i->philhealth - $i->pagibig - $i->withholding_tax - $i->other_deductions;

    return [abs($sum - $i->net_pay) < 0.01 && in_array((float) $i->net_pay, [1970.0, 930.0], true), 'net pay '.(abs($sum - $i->net_pay) < 0.01 ? 'matches' : 'does not match').' the amounts'];
});

echo $failed ? "\n$failed scenario(s) WRONG\n" : "\nAll scenarios RIGHT\n";
exit($failed ? 1 : 0);
