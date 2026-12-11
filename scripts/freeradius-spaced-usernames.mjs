// Patch only username whitespace validation. This never changes passwords,
// SQL authorization, session limits, or the legacy @VIR identifier exception.
export function hasInvalidUsernameWhitespace(username) {
    return /[\x00-\x1f\x7f]|^ | $/.test(username);
}

export function patchSpacedUsernamePolicy(source) {
    const before = 'if (&User-Name =~ / /)';
    const after = 'if ((&User-Name =~ /[\\x00-\\x1f\\x7f]/) || (&User-Name =~ /^ /) || (&User-Name =~ / $/))';
    const oldMessage = 'Rejected: User-Name contains whitespace';
    const newMessage = 'Rejected: User-Name contains control characters or surrounding spaces';
    if (source.includes(after)) throw new Error('Username-space policy already installed; audit before reapplying.');
    if (source.split(before).length !== 2 || source.split(oldMessage).length !== 2) {
        throw new Error('Expected exactly one original username whitespace check and rejection message.');
    }
    return source.replace(before, after).replace(oldMessage, newMessage)
        .replace('#  reject all whitespace', '#  VIZBILL: allow internal spaces; reject controls and surrounding spaces')
        .replace('#  e.g. "user@ site.com", or "us er", or " user", or "user "', '#  Passwords and SQL authentication are not modified by this policy.');
}
