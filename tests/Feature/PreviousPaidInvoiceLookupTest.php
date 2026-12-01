<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\PreviousPaidInvoiceLookup;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PreviousPaidInvoiceLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','session.driver'=>'array']);DB::purge('sqlite');
        Schema::create('invoices',function(Blueprint $t){$t->id();$t->integer('company_id')->nullable();$t->integer('customer_id');$t->integer('period_year');$t->integer('period_month');$t->string('invoice_number')->nullable();$t->string('status');$t->boolean('is_reseller_balance')->default(false);});
        Schema::create('payments',function(Blueprint $t){$t->id();$t->integer('company_id')->nullable();$t->integer('invoice_id');$t->integer('customer_id')->nullable();$t->date('payment_date')->nullable();$t->string('status');$t->string('payment_method')->nullable();$t->text('notes')->nullable();$t->integer('collected_by')->nullable();$t->string('proof_image')->nullable();});
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('invoices')->insert([
            ['id'=>1,'company_id'=>1,'customer_id'=>10,'period_year'=>2026,'period_month'=>11,'invoice_number'=>'INV-NOV','status'=>'paid','is_reseller_balance'=>0],
            ['id'=>2,'company_id'=>1,'customer_id'=>10,'period_year'=>2026,'period_month'=>12,'invoice_number'=>'INV-DEC','status'=>'unpaid','is_reseller_balance'=>0],
            ['id'=>3,'company_id'=>1,'customer_id'=>11,'period_year'=>2026,'period_month'=>11,'invoice_number'=>'INV-PARTIAL','status'=>'partial','is_reseller_balance'=>0],
            ['id'=>4,'company_id'=>1,'customer_id'=>11,'period_year'=>2026,'period_month'=>12,'invoice_number'=>'INV-NEXT','status'=>'unpaid','is_reseller_balance'=>0],
            ['id'=>5,'company_id'=>1,'customer_id'=>10,'period_year'=>2027,'period_month'=>1,'invoice_number'=>'INV-JAN','status'=>'unpaid','is_reseller_balance'=>0],
        ]);
        DB::table('payments')->insert([
            ['id'=>1,'company_id'=>1,'invoice_id'=>1,'customer_id'=>10,'payment_date'=>'2026-11-10','status'=>'verified','payment_method'=>'cash'],
            ['id'=>2,'company_id'=>1,'invoice_id'=>1,'customer_id'=>10,'payment_date'=>'2026-12-01','status'=>'verified','payment_method'=>'transfer'],
            ['id'=>3,'company_id'=>1,'invoice_id'=>1,'customer_id'=>10,'payment_date'=>'2026-12-02','status'=>'pending','payment_method'=>'cash'],
            ['id'=>4,'company_id'=>1,'invoice_id'=>3,'customer_id'=>11,'payment_date'=>'2026-11-20','status'=>'verified','payment_method'=>'cash'],
        ]);
    }

    public function test_only_latest_verified_payment_of_paid_previous_period_is_selected(): void
    {
        $rows=Invoice::whereIn('id',[2,4,5])->get();$lookup=app(PreviousPaidInvoiceLookup::class)->forInvoices($rows);
        $this->assertSame('01 Dec 2026',$lookup['10:2026-11']['date']);
        $this->assertSame('transfer',$lookup['10:2026-11']['method']);
        $this->assertSame('INV-NOV',$lookup['10:2026-11']['invoice_number']);
        $this->assertArrayNotHasKey('11:2026-11',$lookup);
        $this->assertArrayNotHasKey('10:2026-12',$lookup);
        $this->assertSame('10:2026-12',PreviousPaidInvoiceLookup::priorKey($rows->firstWhere('id',5)));
    }
}
