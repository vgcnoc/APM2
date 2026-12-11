import test from 'node:test';
import assert from 'node:assert/strict';
import { hasInvalidUsernameWhitespace, patchSpacedUsernamePolicy } from '../../scripts/freeradius-spaced-usernames.mjs';

const fixture = `filter_username {
    if (&User-Name) {
        #  reject all whitespace
        #  e.g. "user@ site.com", or "us er", or " user", or "user "
        if (&User-Name =~ / /) {
            update request { &Module-Failure-Message += 'Rejected: User-Name contains whitespace' }
            reject
        }
        if (&User-Name =~ /@[^@]*@/) { reject }
        if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/)) { reject }
    }
}
`;
for (const username of ['dede mulyadi', 'user  double space', 'my user@vnet.id', '@VIR576', 'normal']) {
    test(`allows ordinary internal spaces: ${username}`, () => assert.equal(hasInvalidUsernameWhitespace(username), false));
}
for (const username of [' user', 'user ', ' ', 'user\tname', 'user\nname', 'user\rname', 'user\0name', 'user\x7fname', 'user\n']) {
    test(`rejects controls/edge spaces: ${JSON.stringify(username)}`, () => assert.equal(hasInvalidUsernameWhitespace(username), true));
}
test('changes only the whitespace guard, preserving mandatory authentication and other checks', () => {
    const patched = patchSpacedUsernamePolicy(fixture);
    assert.ok(patched.includes('if (&User-Name =~ /@[^@]*@/) { reject }'));
    assert.ok(patched.includes('User-Name !~ /@(.+)\\.(.+)$/'));
    assert.equal((patched.match(/\breject\b/g) || []).length, (fixture.match(/\breject\b/g) || []).length);
    assert.doesNotMatch(patched, /Auth-Type\s*:?=\s*Accept|update\s+(?:control|reply)|User-Password\s*:?=/);
});
test('preserves the already-deployed @VIR exception', () => {
    const legacyGuard = 'if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/) && (&User-Name !~ /^@VIR[0-9]+\\z/)) { reject }';
    const deployed = fixture.replace('if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/)) { reject }', legacyGuard);
    assert.notEqual(deployed, fixture);
    assert.ok(patchSpacedUsernamePolicy(deployed).includes(legacyGuard));
});
test('unexpected, duplicated and already-patched policies fail closed', () => {
    for (const source of ['', fixture + fixture, fixture.replace('contains whitespace', 'different message'), patchSpacedUsernamePolicy(fixture)]) assert.throws(() => patchSpacedUsernamePolicy(source));
});
test('preserves CRLF line endings', () => assert.equal(patchSpacedUsernamePolicy(fixture.replaceAll('\n', '\r\n')).replaceAll('\r\n', '').includes('\n'), false));
