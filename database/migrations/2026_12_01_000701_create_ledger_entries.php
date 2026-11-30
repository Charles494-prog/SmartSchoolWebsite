<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: one append-only ledger per student account, money in integer centavos.
 * Existing assessments, charges and payments (voided ones too) are copied in; nothing is changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_account_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // assessment, charge, payment, adjustment, reversal
            $t->bigInteger('amount_cents'); // + adds to what is owed, - reduces it
            $t->string('description', 160);
            $t->unsignedBigInteger('payment_id')->nullable()->index(); // plain columns: a FK action would have to UPDATE an immutable row
            $t->unsignedBigInteger('account_charge_id')->nullable()->index();
            $t->foreignId('reverses_id')->nullable()->unique()->constrained('ledger_entries')->cascadeOnDelete();
            $t->string('idempotency_key', 80)->unique();
            $t->unsignedBigInteger('created_by')->nullable()->index();
            $t->date('posted_on');
            $t->timestamp('created_at')->nullable();
            $t->index(['student_account_id', 'id']);
            $t->index('posted_on');
        });

        Schema::table('student_accounts', function (Blueprint $t) {
            $t->timestamp('plan_chosen_at')->nullable();
            $t->unsignedBigInteger('plan_chosen_by')->nullable(); // user id; no FK so rollback never rebuilds the table
        });

        $this->backfill();
        $this->guardTrigger();
    }

    private function backfill(): void
    {
        $now = now();
        $cents = fn ($v) => (int) round(((float) $v) * 100);
        $day = fn ($v) => substr((string) ($v ?? $now), 0, 10);
        $base = ['payment_id' => null, 'account_charge_id' => null, 'reverses_id' => null, 'created_by' => null, 'created_at' => $now];

        foreach (DB::table('student_accounts')->orderBy('id')->get() as $a) {
            if ($cents($a->net_amount) !== 0) {
                DB::table('ledger_entries')->insert(['student_account_id' => $a->id, 'type' => 'assessment', 'amount_cents' => $cents($a->net_amount),
                    'description' => 'Tuition and school fees', 'idempotency_key' => "assess:{$a->id}:legacy", 'posted_on' => $day($a->created_at)] + $base);
            }
            foreach (DB::table('account_charges')->where('student_account_id', $a->id)->orderBy('id')->get() as $c) {
                $id = DB::table('ledger_entries')->insertGetId(['student_account_id' => $a->id, 'type' => 'charge', 'amount_cents' => $cents($c->amount),
                    'description' => mb_substr((string) $c->description, 0, 160), 'idempotency_key' => "charge:{$c->id}", 'posted_on' => $day($c->created_at),
                    'account_charge_id' => $c->id] + $base);
                if ($c->is_void) {
                    DB::table('ledger_entries')->insert(['student_account_id' => $a->id, 'type' => 'reversal', 'amount_cents' => -$cents($c->amount),
                        'description' => 'Cancelled: '.mb_substr((string) $c->description, 0, 140), 'idempotency_key' => "reverse:$id",
                        'posted_on' => $day($c->updated_at), 'account_charge_id' => $c->id, 'reverses_id' => $id] + $base);
                }
            }
            foreach (DB::table('payments')->where('student_account_id', $a->id)->orderBy('id')->get() as $p) {
                $id = DB::table('ledger_entries')->insertGetId(['student_account_id' => $a->id, 'type' => 'payment', 'amount_cents' => -$cents($p->amount),
                    'description' => 'Payment, OR '.$p->or_number, 'idempotency_key' => "payment:{$p->id}", 'posted_on' => $day($p->paid_on),
                    'payment_id' => $p->id, 'created_by' => $p->received_by] + $base);
                if ($p->is_void) {
                    DB::table('ledger_entries')->insert(['student_account_id' => $a->id, 'type' => 'reversal', 'amount_cents' => $cents($p->amount),
                        'description' => mb_substr('Voided OR '.$p->or_number.($p->void_reason ? ': '.$p->void_reason : ''), 0, 160), 'idempotency_key' => "reverse:$id",
                        'posted_on' => $day($p->updated_at), 'payment_id' => $p->id, 'reverses_id' => $id] + $base);
                }
            }
        }
    }

    /** Database-level guard: ledger rows can never be edited. */
    private function guardTrigger(): void
    {
        try {
            match (DB::getDriverName()) {
                'sqlite' => DB::unprepared("CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries BEGIN SELECT RAISE(ABORT, 'ledger entries are append-only'); END"),
                'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger entries are append-only'"),
                default => null,
            };
        } catch (Throwable $e) {
            // Some hosts forbid triggers (no SUPER privilege / binlog rules). The model guard still applies.
            Log::warning('ledger trigger not created', ['error' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_update');
        Schema::table('student_accounts', function (Blueprint $t) {
            $t->dropColumn(['plan_chosen_at', 'plan_chosen_by']);
        });
        Schema::dropIfExists('ledger_entries');
    }
};
