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
            ['id'=>5,'is_prorata'=>true,'billing_type'=>'downgrade'],
            ['id'=>6,'is_prorata'=>true,'billing_type'=>'upgrade'],
        ]);
        $prorata = DB::table('prorata_test'); InvoiceProrataFilter::only($prorata);
        $regular = DB::table('prorata_test'); InvoiceProrataFilter::exclude($regular);
        $this->assertSame([1, 2], $prorata->orderBy('id')->pluck('id')->all());
        $this->assertSame([3, 4, 5, 6], $regular->orderBy('id')->pluck('id')->all());
    }

    public function test_prior_month_prorata_issued_in_current_month_enters_daftar_tagihan_while_current_prorata_stays_in_prorata_tab(): void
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
            ['id' => 1, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2026, 'period_month' => 11, 'issued_date' => '2026-12-01'],
            ['id' => 2, 'is_prorata' => false, 'billing_type' => 'pascabayar', 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2026-12-01'],
            ['id' => 3, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2027-01-01'], // TIA RUSMIATI: prorata Des terbit 1 Jan
            ['id' => 4, 'is_prorata' => false, 'billing_type' => 'pascabayar', 'period_year' => 2026, 'period_month' => 12, 'issued_date' => '2027-01-01'], // Tagihan pertama pascabayar terbit 1 Jan
            ['id' => 5, 'is_prorata' => false, 'billing_type' => 'pascabayar', 'period_year' => 2027, 'period_month' => 1, 'issued_date' => '2027-01-01'],  // Reguler Jan 2027
            ['id' => 6, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2027, 'period_month' => 1, 'issued_date' => '2027-01-01'],      // Prorata bulan Jan 2027
            ['id' => 7, 'is_prorata' => true, 'billing_type' => 'prorata', 'period_year' => 2027, 'period_month' => 1, 'issued_date' => '2027-02-01'],      // Prorata baru aktif Jan (terbit Feb)
        ]);

        // Daftar Tagihan Jan 2027 = reguler Jan (5) + prorata Des terbit Jan (3) + pascabayar pertama Des terbit Jan (4)
        $daftarJan = DB::table('prorata_period_test');
        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($daftarJan, '2027-01');
        $this->assertSame([3, 4, 5], $daftarJan->orderBy('id')->pluck('id')->all());

        // Tab Pelanggan Prorata Jan 2027 = khusus prorata milik periode Jan 2027 (6, 7)
        $prorataJan = DB::table('prorata_period_test');
        InvoiceProrataFilter::only($prorataJan);
        \App\Support\InvoiceListingPeriod::apply($prorataJan, '2027-01');
        $this->assertSame([6, 7], $prorataJan->orderBy('id')->pluck('id')->all());

        // Daftar Tagihan Des 2026 = reguler Des (2) + prorata Nov terbit Des (1) — tidak mengambil (3)/(4) yg terbit Jan
        $daftarDec = DB::table('prorata_period_test');
        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($daftarDec, '2026-12');
        $this->assertSame([1, 2], $daftarDec->orderBy('id')->pluck('id')->all());

        // Tab Lunas / Pendapatan Jan 2027 mencakup periode Jan yg sudah terbit (5,6) + prior terbit Jan (3,4) — id=7 belum terbit (Feb)
        $paidJan = DB::table('prorata_period_test');
        \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($paidJan, '2027-01');
        $this->assertSame([3, 4, 5, 6], $paidJan->orderBy('id')->pluck('id')->all());
    }
}
