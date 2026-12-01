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
}
