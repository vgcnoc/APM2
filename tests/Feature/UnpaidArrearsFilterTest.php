<?php

namespace Tests\Feature;

use App\Support\UnpaidArrearsFilter;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnpaidArrearsFilterTest extends TestCase
{
    public function test_previous_period_and_current_period_isolation_cutoff(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'billing.timezone' => 'Asia/Jakarta']);
        DB::purge('sqlite');
        Schema::create('arrears_test', function (Blueprint $table) {
            $table->id(); $table->string('status'); $table->integer('period_year')->nullable(); $table->integer('period_month')->nullable(); $table->dateTime('isolation_at')->nullable(); $table->date('promise_date')->nullable();
        });
        DB::table('arrears_test')->insert([
            ['id'=>1,'status'=>'unpaid','period_year'=>2026,'period_month'=>11,'isolation_at'=>null],
            ['id'=>2,'status'=>'partial','period_year'=>2026,'period_month'=>12,'isolation_at'=>'2026-12-12 10:00:00'],
            ['id'=>3,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'isolation_at'=>'2026-12-12 10:00:01'],
            ['id'=>4,'status'=>'paid','period_year'=>2026,'period_month'=>11,'isolation_at'=>null],
            ['id'=>5,'status'=>'overdue','period_year'=>2027,'period_month'=>1,'isolation_at'=>'2026-12-01 00:00:00'],
            ['id'=>6,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'isolation_at'=>null],
            ['id'=>7,'status'=>'unpaid','period_year'=>2025,'period_month'=>12,'isolation_at'=>null],
            ['id'=>8,'status'=>'unpaid','period_year'=>2026,'period_month'=>11,'isolation_at'=>null],
        ]);
        DB::table('arrears_test')->where('id', 7)->update(['promise_date' => '2026-12-20']); // Active promise >= 2026-12-12 -> stays hidden from arrears
        DB::table('arrears_test')->where('id', 8)->update(['promise_date' => '2026-12-10']); // Expired promise < 2026-12-12 -> returns to arrears!
        $query = DB::table('arrears_test');
        UnpaidArrearsFilter::apply($query, Carbon::parse('2026-12-12 10:00:00', 'Asia/Jakarta'));
        $this->assertSame([1, 8], $query->orderBy('id')->pluck('id')->all());
    }

    public function test_current_due_only_after_isolation_and_without_verified_payment(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'billing.timezone' => 'Asia/Jakarta']);
        DB::purge('sqlite');
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->string('status'); $t->integer('period_year'); $t->integer('period_month'); $t->date('due_date')->nullable(); $t->dateTime('isolation_at')->nullable(); $t->date('promise_date')->nullable();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->integer('invoice_id'); $t->string('status'); $t->integer('amount');
        });
        DB::table('invoices')->insert([
            ['id'=>1,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-12','isolation_at'=>'2026-12-12 10:00:00'],
            ['id'=>2,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-12','isolation_at'=>'2026-12-12 10:00:01'],
            ['id'=>3,'status'=>'partial','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-01','isolation_at'=>'2026-12-01 00:00:00'],
            ['id'=>4,'status'=>'overdue','period_year'=>2026,'period_month'=>11,'due_date'=>'2026-11-12','isolation_at'=>'2026-11-12 00:00:00'],
            ['id'=>5,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-01','isolation_at'=>'2026-12-01 00:00:00'],
            ['id'=>6,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-01','isolation_at'=>'2026-12-01 00:00:00'],
            ['id'=>7,'status'=>'unpaid','period_year'=>2026,'period_month'=>12,'due_date'=>'2026-12-11','isolation_at'=>null], // null isolation_at & past due_date -> current due!
        ]);
        DB::table('payments')->insert([
            ['invoice_id'=>5,'status'=>'verified','amount'=>100],
            ['invoice_id'=>6,'status'=>'pending','amount'=>100],
        ]);
        $now = Carbon::parse('2026-12-12 10:00:00', 'Asia/Jakarta');
        $due = \App\Models\Invoice::query(); UnpaidArrearsFilter::applyCurrentDue($due, $now);
        $this->assertSame([1, 6, 7], $due->orderBy('id')->pluck('id')->all());
        $dueNextMonth = \App\Models\Invoice::query(); UnpaidArrearsFilter::applyCurrentDue($dueNextMonth, Carbon::parse('2027-01-01', 'Asia/Jakarta'));
        $this->assertSame([], $dueNextMonth->pluck('id')->all());
        $arrears = \App\Models\Invoice::query(); UnpaidArrearsFilter::apply($arrears, Carbon::parse('2027-01-01', 'Asia/Jakarta'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $arrears->orderBy('id')->pluck('id')->all());
    }
}
