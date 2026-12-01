<?php

namespace Tests\Feature;

use App\Support\InvoiceListingPeriod;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoiceListingPeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'billing.timezone' => 'Asia/Jakarta']);
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::parse('2026-12-01 01:00:00', 'Asia/Jakarta'));
        Schema::create('listing_invoices', function (Blueprint $table) {
            $table->id(); $table->integer('period_year')->nullable(); $table->integer('period_month')->nullable(); $table->date('issued_date')->nullable();
        });
        DB::table('listing_invoices')->insert([
            ['id' => 1, 'period_year' => 2026, 'period_month' => 11, 'issued_date' => '2026-12-01'],
            ['id' => 2, 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2026-12-01'],
            ['id' => 3, 'period_year' => 2025, 'period_month' => 12, 'issued_date' => '2025-12-01'],
        ]);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    public function test_default_period_uses_billing_month_not_issue_date(): void
    {
        $period = InvoiceListingPeriod::resolve(Request::create('/invoices'));
        $query = DB::table('listing_invoices'); InvoiceListingPeriod::apply($query, $period);
        $this->assertSame('2026-12', $period);
        $this->assertSame([2], $query->pluck('id')->all());
    }

    public function test_prior_period_remains_available_when_selected(): void
    {
        $period = InvoiceListingPeriod::resolve(Request::create('/invoices', 'GET', ['period' => '2026-11']));
        $query = DB::table('listing_invoices'); InvoiceListingPeriod::apply($query, $period);
        $this->assertSame([1], $query->pluck('id')->all());
    }

    public function test_current_paid_period_uses_billing_timezone_and_year_boundary(): void
    {
        $query = DB::table('listing_invoices'); InvoiceListingPeriod::applyCurrent($query);
        $this->assertSame([2], $query->pluck('id')->all());
        Carbon::setTestNow(Carbon::parse('2025-12-31 18:00:00', 'UTC'));
        DB::table('listing_invoices')->insert(['id' => 4, 'period_year' => 2026, 'period_month' => 1, 'issued_date' => '2026-01-01']);
        $newYear = DB::table('listing_invoices'); InvoiceListingPeriod::applyCurrent($newYear);
        $this->assertSame([4], $newYear->pluck('id')->all());
    }

    public function test_invalid_month_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        InvoiceListingPeriod::resolve(Request::create('/invoices', 'GET', ['period' => '2026-13']));
    }
}
