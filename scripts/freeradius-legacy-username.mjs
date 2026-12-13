// Only the realm-dot check changes. SQL authorization, password authentication,
// whitespace and malformed-username checks remain mandatory.
export const legacyUsernamePattern = /^([A-Za-z0-9._-][A-Za-z0-9._ -]*)?@[Vv][Ii][Rr][0-9]+$(?![\s\S])/;

export function patchLegacyUsernamePolicy(source) {
    const oldCondition = 'if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/))';
    const previousCondition = 'if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/) && (&User-Name !~ /^@VIR[0-9]+\\z/))';
    const newCondition = 'if ((&User-Name =~ /@/) && (&User-Name !~ /@(.+)\\.(.+)$/) && (&User-Name !~ /^([A-Za-z0-9._-][A-Za-z0-9._ -]*)?@[Vv][Ii][Rr][0-9]+\\z/))';
    if (source.includes(newCondition)) throw new Error('Legacy username exception already installed; audit before changing it again.');
    const originalCount = source.split(oldCondition).length - 1;
    const previousCount = source.split(previousCondition).length - 1;
    if (originalCount + previousCount !== 1) throw new Error('Expected exactly one recognized realm-dot check.');
    if (previousCount === 1) {
        return source.replace(previousCondition, newCondition)
            .replace('# VIZBILL: imported @VIR<number> IDs are local SQL users, not realms.',
                '# VIZBILL: imported [name]@VIR<number> IDs are local SQL users, not realms.');
    }
    const newline = source.includes('\r\n') ? '\r\n' : '\n';
    return source.replace(oldCondition,
        '# VIZBILL: imported [name]@VIR<number> IDs are local SQL users, not realms.' + newline +
        '\t\t# SQL authorization and password authentication are still required.' + newline +
        '\t\t' + newCondition);
}
