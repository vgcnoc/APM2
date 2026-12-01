<?php

namespace Tests\Feature;

use App\Support\IsolatedInvoiceListing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IsolatedInvoiceListingTest extends TestCase
{
    public function test_one_row_per_customer_prefers_latest_outstanding_among_filtered_invoices(): void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']); DB::purge('sqlite');
        Schema::create('invoices', function (Blueprint $t) { $t->id(); $t->integer('customer_id'); $t->string('status'); $t->integer('period_month'); });
        DB::table('invoices')->insert([
            ['id'=>1,'customer_id'=>1,'status'=>'unpaid','period_month'=>10],
            ['id'=>2,'customer_id'=>1,'status'=>'partial','period_month'=>11],
            ['id'=>3,'customer_id'=>1,'status'=>'paid','period_month'=>12],
            ['id'=>4,'customer_id'=>2,'status'=>'paid','period_month'=>11],
            ['id'=>5,'customer_id'=>2,'status'=>'paid','period_month'=>12],
        ]);
        $query=DB::table('invoices'); IsolatedInvoiceListing::onePerCustomer($query);
        $this->assertSame([2,5], $query->orderBy('id')->pluck('id')->all());
        $filtered=DB::table('invoices')->where('period_month',10); IsolatedInvoiceListing::onePerCustomer($filtered);
        $this->assertSame([1], $filtered->pluck('id')->all());
    }
}
