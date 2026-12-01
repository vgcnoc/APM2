<?php

namespace Tests\Feature;

use App\Http\Controllers\PgkController;
use App\Http\Controllers\PgsController;
use App\Models\CustomerMaterialDismantle;
use App\Models\PgkTicket;
use App\Models\PgsTicket;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TicketReportRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Schema::create('onts', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); });
        Schema::create('material_transactions', function (Blueprint $t) { $t->id(); $t->string('source_type'); $t->integer('source_id'); $t->string('type'); $t->string('request_type'); $t->string('status'); });
        Schema::create('pgk_materials', function (Blueprint $t) { $t->id(); $t->integer('pgk_ticket_id'); $t->decimal('quantity_used'); $t->decimal('quantity_returned'); });
        Schema::create('pgs_materials', function (Blueprint $t) { $t->id(); $t->integer('pgs_ticket_id'); $t->decimal('quantity_used'); $t->decimal('quantity_returned'); });
        Schema::create('customer_material_dismantles', function (Blueprint $t) { $t->id(); $t->string('ticket_type'); $t->integer('ticket_id'); $t->string('item_name'); });
    }

    private function request(array $data): Request
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->id = 1;
        $user->role = 'admin';
        $user->shouldReceive('can')->andReturn(true);
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    public function test_ont_dismantle_lookup_works_without_an_ont_id_column(): void
    {
        DB::table('customer_material_dismantles')->insert(['ticket_type' => 'pgk', 'ticket_id' => 267, 'item_name' => 'ONT lama']);
        $this->assertTrue(CustomerMaterialDismantle::where('ticket_type', 'pgk')->where('ticket_id', 267)->where(fn ($q) => $q->where('item_name', 'like', '%ont%')->orWhere('item_name', 'like', '%modem%'))->exists());
    }

    public function test_changed_approved_material_is_rejected_before_reprocessing(): void
    {
        DB::table('onts')->insert(['id' => 8, 'customer_id' => 10]);
        DB::table('material_transactions')->insert(['source_type' => 'pgk', 'source_id' => 267, 'type' => 'in', 'request_type' => 'return_handover', 'status' => 'approved']);
        DB::table('pgk_materials')->insert(['id' => 5, 'pgk_ticket_id' => 267, 'quantity_used' => 0, 'quantity_returned' => 1]);
        $ticket = new PgkTicket(); $ticket->id = 267; $ticket->customer_id = 10; $ticket->status = 'scheduled'; $ticket->ont_replacement_status = 'installed'; $ticket->prepared_ont_id = 8;
        $response = app(PgkController::class)->submitReport($this->request(['action_taken' => 'Selesai', 'materials' => [['id' => 5, 'quantity_used' => 1, 'quantity_returned' => 0]]]), $ticket);
        $this->assertStringContainsString('Retur material sudah disetujui', session('error'));
        $this->assertSame(1, DB::table('material_transactions')->count());
        $this->assertSame(0.0, (float) DB::table('pgk_materials')->value('quantity_used'));
    }

    public function test_pgs_inconsistent_ont_is_rejected_before_material_changes(): void
    {
        DB::table('onts')->insert(['id' => 8, 'customer_id' => 11]);
        $ticket = new PgsTicket(); $ticket->id = 268; $ticket->customer_id = 10; $ticket->status = 'scheduled'; $ticket->ont_replacement_status = 'installed'; $ticket->prepared_ont_id = 8;
        $response = app(PgsController::class)->submitReport($this->request(['action_taken' => 'Selesai']), $ticket);
        $this->assertStringContainsString('Status pergantian ONT', session('error'));
        $this->assertSame(0, DB::table('material_transactions')->count());
    }
}
