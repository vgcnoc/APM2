<?php

namespace Tests\Unit;

use App\Http\Controllers\NetworkDataController;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Ont;
use Tests\TestCase;

class NetworkDataSerializationTest extends TestCase
{
    public function test_ont_reuses_parent_odp_without_exposing_or_reloading_it(): void
    {
        $olt = new Olt(['pon_vlans' => [[
            'port' => 1,
            'vlans' => [
                ['access_mode' => 'PPPOE', 'vlan_id' => 200],
                ['access_mode' => 'HOTSPOT', 'vlan_id' => 203],
            ],
        ]]]);
        $odc = new Odc(['pon_port' => 1]);
        $odc->setRelation('olt', $olt);
        $odp = new Odp(['total_ports' => 8, 'used_ports' => 1]);
        $odp->setRelation('odc', $odc);
        $ont = new Ont(['odp_id' => 42, 'port_number' => 1]);
        $odp->setRelation('onts', collect([$ont]));

        NetworkDataController::prepareOdpOntRelations(collect([$odp]));
        $serialized = $ont->toArray();

        $this->assertSame($odp, $ont->getRelation('odp'));
        $this->assertSame('200', $serialized['resolved_vlan_id']);
        $this->assertSame('203', $serialized['resolved_hotspot_vlan_id']);
        $this->assertArrayNotHasKey('odp', $serialized);
        $this->assertSame(1, $serialized['port_number']);
    }

    public function test_explicit_vlans_and_missing_network_are_preserved(): void
    {
        $odp = new Odp();
        $odp->setRelation('odc', null);
        $explicit = new Ont(['vlan_id' => '7', 'hotspot_vlan_id' => '8']);
        $empty = new Ont();
        $odp->setRelation('onts', collect([$explicit, $empty]));
        NetworkDataController::prepareOdpOntRelations(collect([$odp]));

        $this->assertSame('7', $explicit->toArray()['resolved_vlan_id']);
        $this->assertSame('8', $explicit->toArray()['resolved_hotspot_vlan_id']);
        $this->assertNull($empty->toArray()['resolved_vlan_id']);
        $this->assertNull($empty->toArray()['resolved_hotspot_vlan_id']);
    }
}
