import test from 'node:test';
import assert from 'node:assert/strict';
import {buildOntRemoteNatScript,buildRouterOsScript} from '../../resources/js/Utils/routeros-script.mjs';
const nas={shortname:'TEST',api_user:'test-api',api_password:'own-test-password',secret:'own-radius-secret',vpn_user:'test-vpn',vpn_password:'own-vpn-password',vpn_ip:'10.9.0.10'};
test('standalone ONT NAT is dormant, exact-commented, router-local and has no source allowlist',()=>{
 const s=buildOntRemoteNatScript();
 assert.match(s,/comment="Vizbill ONT"/);
 assert.match(s,/chain=dstnat action=dst-nat protocol=tcp dst-port=8088 dst-address-type=local to-addresses=192\.0\.2\.1 to-ports=80 disabled=yes/);
 assert.doesNotMatch(s,/src-address-list=|src-address=/);
 assert.doesNotMatch(s,/\/ip firewall address-list add|disabled=no|\/interface|\/radius|\/user|\/ip dhcp|\/ip pool/);
 assert.ok(s.startsWith('# VIZBILL'));assert.ok(s.endsWith('\n}'));
});
test('existing NAT targets and enabled states are never overwritten or deleted on reinstall',()=>{
 const s=buildOntRemoteNatScript();
 assert.match(s,/:if \(\[:len \$vizbillOntNatIds\] = 0\) do=/);
 assert.doesNotMatch(s,/\/ip firewall nat (set|remove|rem) |find comment~/);
 assert.ok(s.indexOf('rule Vizbill ONT duplikat')<s.indexOf('/ip firewall nat add'));
 assert.ok(s.indexOf('berbeda dari standar')<s.indexOf('/ip firewall nat add'));
});
for(const osVersion of ['universal','v6-legacy','v6-modern','v6','v7-legacy','v7-modern'])for(const force of [false,true])for(const vpnOn of [false,true])test(`ONT preparation ${osVersion} force=${force} VPN=${vpnOn}`,()=>{
 const s=buildRouterOsScript({nasItem:nas,osVersion,force,serverIp:'139.190.109.74',vpn:{enabled:vpnOn,gateway:'10.9.0.1',endpoints:['139.190.109.74','157.66.140.17']}});
 assert.ok(s.includes('comment="Vizbill ONT"'));
 assert.equal(s.split('to-addresses=192.0.2.1 to-ports=80 disabled=yes comment="Vizbill ONT"').length-1,2); // addFirst branches
 assert.ok(s.indexOf('rule Vizbill ONT duplikat')<s.indexOf('/system identity set'));
 assert.equal(s.split(':local vizbillOntNatIds ').length-1,1);
 const duplicateGuard=s.split('\n').find(line=>line.includes('rule Vizbill ONT duplikat'));
 assert.match(duplicateGuard,/:set vizbillOntReady false; :put "PERINGATAN:/);
 assert.doesNotMatch(duplicateGuard,/:error/);
 assert.match(s,/:if \(\$vizbillOntReady\) do=\{\n:if \(\[:len \$vizbillOntNatIds\] = 0\) do=/);
 assert.match(s,/konfigurasi selesai dengan peringatan\. Remote ONT BELUM siap/);
 assert.doesNotMatch(s,/\/ip firewall nat (?:set|remove|rem) \$vizbillOntNatIds/);
 assert.doesNotMatch(s,/\/ip firewall nat remove \[find comment="Vizbill ONT"\]/);
 if(force)assert.ok(s.indexOf('berbeda dari standar')<s.indexOf('### HAPUS HANYA'));
});

test('standalone ONT preparation still refuses conflicting rules instead of reporting success',()=>{
 const s=buildOntRemoteNatScript();
 assert.match(s,/:error "Script dibatalkan: rule Vizbill ONT duplikat/);
 assert.match(s,/:error "Script dibatalkan: rule Vizbill ONT berbeda dari standar/);
 assert.doesNotMatch(s,/PERINGATAN:|konfigurasi selesai/);
});
test('failover-only does not introduce a NAT/firewall change',()=>{
 const s=buildRouterOsScript({nasItem:nas,osVersion:'v6',serverIp:'139.190.109.74',failoverOnly:true,vpn:{enabled:true,gateway:'10.9.0.1',endpoints:['139.190.109.74','157.66.140.17']}});
 assert.doesNotMatch(s,/Vizbill ONT|\/ip firewall nat/);
});
