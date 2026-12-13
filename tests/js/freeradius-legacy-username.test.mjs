import test from 'node:test';
import assert from 'node:assert/strict';
import {legacyUsernamePattern, patchLegacyUsernamePolicy} from '../../scripts/freeradius-legacy-username.mjs';
import {hasInvalidUsernameWhitespace, patchSpacedUsernamePolicy} from '../../scripts/freeradius-spaced-usernames.mjs';

const condition = 'if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/))';
const fixture = `filter_username {\n\tif (&User-Name) {\n\t\tif (&User-Name =~ / /) { reject }\n\t\tif (&User-Name =~ /@[^@]*@/) { reject }\n\t\t${condition} {\n\t\t\tupdate request { &Module-Failure-Message += 'Rejected: Realm does not have at least one dot separator' }\n\t\t\treject\n\t\t}\n\t}\n}\n`;

test('patch adds one narrow exception, preserving every original check and action', () => {
    const result = patchLegacyUsernamePolicy(fixture);
    assert.equal((result.match(/\breject\b/g)||[]).length,3);
    assert.equal(result.replace(/# VIZBILL:[^\n]*\n\t\t# SQL[^\n]*\n\t\t/, '').replace(' && (&User-Name !~ /^([A-Za-z0-9._-][A-Za-z0-9._ -]*)?@[Vv][Ii][Rr][0-9]+\\z/)', ''),fixture);
    assert.doesNotMatch(result, /Auth-Type\s*:?=\s*Accept|\breturn\b/);
    assert.match(result, /SQL authorization and password authentication are still required/);
});
for (const username of ['@VIR576','@VIR1','@VIR000123','@vir576','WISNU@VIR404','NUR@VIR337','OYON@VIR482','PITRI@VIR147','Nama Pelanggan@VIR9','Nama  Pelanggan@VIR9','user._-1@vIr12']) test(`legacy format allowed to reach authentication: ${username}`,()=>assert.equal(legacyUsernamePattern.test(username),true));
for (const username of ['@','@VIR','@VIR576 ',' @VIR576','@VIR576@other','@VIR576/','@VIR576;','user@realm','@OTHER576',"@VIR576' OR 1=1",'@VIR576\n','WISNU@VIR404\n','user\tname@VIR1','user/name@VIR1','user@VIR404@invalid','user@VIR404.example.com','user@VIR-1',"user' OR 1=1@VIR2",'nama%20@VIR2']) test(`not exempted: ${JSON.stringify(username)}`,()=>assert.equal(legacyUsernamePattern.test(username),false));
test('duplicate/missing checks fail closed',()=>{
    assert.throws(()=>patchLegacyUsernamePolicy('filter_username {}'));
    assert.throws(()=>patchLegacyUsernamePolicy(fixture+fixture));
    assert.throws(()=>patchLegacyUsernamePolicy(patchLegacyUsernamePolicy(fixture)));
});
test('CRLF policy preserves line endings',()=>{
    const result=patchLegacyUsernamePolicy(fixture.replaceAll('\n','\r\n'));
    assert.equal(result.replaceAll('\r\n','').includes('\n'),false);
});

test('upgrades the deployed bare-ID exception and preserves all surrounding policy bytes',()=>{
    const previous='if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/) && (&User-Name !~ /^@VIR[0-9]+\\z/))';
    const deployed=fixture.replace(condition,previous);
    const upgraded=patchLegacyUsernamePolicy(deployed);
    assert.equal(upgraded.replace(' && (&User-Name !~ /^([A-Za-z0-9._-][A-Za-z0-9._ -]*)?@[Vv][Ii][Rr][0-9]+\\z/)', ''),fixture);
    assert.throws(()=>patchLegacyUsernamePolicy(deployed+fixture));
    assert.throws(()=>patchLegacyUsernamePolicy(deployed+deployed));
    assert.throws(()=>patchLegacyUsernamePolicy(upgraded));
});

test('preserves the installed space guard and composes with the space patch in either order',()=>{
    const fixtureWithMessage=fixture.replace('if (&User-Name =~ / /) { reject }',"if (&User-Name =~ / /) { update request { &Module-Failure-Message += 'Rejected: User-Name contains whitespace' } reject }");
    assert.equal(patchLegacyUsernamePolicy(patchSpacedUsernamePolicy(fixtureWithMessage)),patchSpacedUsernamePolicy(patchLegacyUsernamePolicy(fixtureWithMessage)));
    for(const name of ['WISNU@VIR404','name  name@VIR2','@VIR576'])assert.equal(hasInvalidUsernameWhitespace(name),false);
    for(const name of [' WISNU@VIR404','WISNU@VIR404 ','user\tname@VIR2'])assert.equal(hasInvalidUsernameWhitespace(name),true);
});
