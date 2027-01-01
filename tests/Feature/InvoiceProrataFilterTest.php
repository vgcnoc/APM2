<?php

namespace Tests\Feature;

use App\Support\InvoiceProrataFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InvoiceProrataFilterTest extends TestCase
{
    public function test_prorata_and_regular_are_separated_without_losing_nulls(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('prorata_test', function (Blueprint $table) {
            $table->id(); $table->boolean('is_prorata')->nullable(); $table->string('billing_type')->nullable();
        });
        DB::table('prorata_test')->insert([
            ['id'=>1,'is_prorata'=>true,'billing_type'=>null],
            ['id'=>2,'is_prorata'=>false,'billing_type'=>'prorata'],
            ['id'=>3,'is_prorata'=>null,'billing_type'=>null],
            ['id'=>4,'is_prorata'=>false,'billing_type'=>'regular'],
        ]);
        $prorata = DB::table('prorata_test'); InvoiceProrataFilter::only($prorata);
        $regular = DB::table('prorata_test'); InvoiceProrataFilter::exclude($regular);
        $this->assertSame([1, 2], $prorata->orderBy('id')->pluck('id')->all());
        $this->assertSame([3, 4], $regular->orderBy('id')->pluck('id')->all());
    }

    public function test_prorata_scoped_by_issue_month_surfaces_postpaid_first_cycle_in_issue_month_without_duplication(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('prorata_period_test', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_prorata')->nullable();
            $table->string('billing_type')->nullable();
            $table->integer('period_year');
            $table->integer('period_month');
            $table->date('issued_date')->nullable();
        });

        DB::table('prorata_period_test')->insert([
            ['id' => 1, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2026, 'period_month' => 10, 'issued_date' => '2026-11-01'],
            ['id' => 2, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2026, 'period_month' => 11, 'issued_date' => '2026-12-01'],
            ['id' => 3, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2027-01-01'],
            ['id' => 4, 'is_prorata' => false, 'billing_type' => 'regular', 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2026-12-01'],
            ['id' => 5, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2027, 'period_month' => 1, 'issued_date' => '2027-01-05'],
            ['id' => 6, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2027, 'period_month' => 1, 'issued_date' => null],
        ]);

        // Jan 2027 includes Dec-usage postpaid prorata issued 2027-01-01 (id=3), Jan-issued prorata (id=5), and null-issued fallback (id=6)
        $janQuery = DB::table('prorata_period_test');
        InvoiceProrataFilter::only($janQuery);
        \App\Support\InvoiceListingPeriod::applyForProrata($janQuery, '2027-01');
        $this->assertSame([3, 5, 6], $janQuery->orderBy('id')->pluck('id')->all());

        // Dec 2026 includes ONLY prorata issued in Dec 2026 (id=2), never duplicating id=3
        $decQuery = DB::table('prorata_period_test');
        InvoiceProrataFilter::only($decQuery);
        \App\Support\InvoiceListingPeriod::applyForProrata($decQuery, '2026-12');
        $this->assertSame([2], $decQuery->orderBy('id')->pluck('id')->all());

        // Nov 2026 includes ONLY prorata issued in Nov 2026 (id=1)
        $novQuery = DB::table('prorata_period_test');
        InvoiceProrataFilter::only($novQuery);
        \App\Support\InvoiceListingPeriod::applyForProrata($novQuery, '2026-11');
        $this->assertSame([1], $novQuery->orderBy('id')->pluck('id')->all());
    }
}
