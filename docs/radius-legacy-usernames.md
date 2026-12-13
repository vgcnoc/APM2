# Legacy VIZBILL RADIUS usernames

The production FreeRADIUS 3 `filter_username` policy treats `@VIR576` as a
realm without a dot and rejects it before SQL password authentication. These
imported identifiers are local account names, not roaming realms.

`scripts/freeradius-legacy-username.mjs` makes one guarded change to the existing
realm-dot condition in `/etc/freeradius/3.0/policy.d/filter`. The imported family
`[name]@VIR<number>` is exempted, with an optional ASCII name (letters, numbers,
dot, underscore, hyphen and internal spaces), case-tolerant VIR tag, ASCII digits
and an absolute end-of-string anchor. Bare IDs such as `@VIR576` still work.
Examples include `WISNU@VIR404` and `Nama Pelanggan@VIR123`.
All other username checks, SQL account lookup, password
authentication, disabled-account controls and session limits remain unchanged.
There is no `Auth-Type := Accept`, user rename, password change or SQL data fix.

Local regression tests:

```powershell
node --test tests/js/freeradius-legacy-username.test.mjs
```

Deployment must first back up the live policy, check its hash against the audited
source, and validate with `freeradius -XC`. It requires a controlled FreeRADIUS
restart; it does not require restarting the VPS, OpenVPN or routers. Restore the
original file and restart FreeRADIUS if validation/authentication probes fail.
Do not overwrite a production policy from a generic template.

The patch supports both the original policy and the earlier bare-ID exception.
Missing, duplicated, unexpected or already-upgraded guards abort without changes.
An audit on 13 December 2026 found 115 registered accounts in this family,
including four named IDs that the bare-ID-only exception did not cover. Do not
disable realm validation globally or change these accounts' passwords to fix this.

Verified on VIZBILL, 10 December 2026:

- Before the change, correct-password PAP and CHAP requests were rejected.
- After the change, correct-password PAP and CHAP requests were accepted.
- Wrong password, an unregistered legacy ID, trailing-space username and another
  invalid realm remained rejected.
- The customer's free-hotspot CHAP authentication was accepted as well.
- Actual router logs subsequently reported `@VIR576` authenticated/connected,
  with matching accounting records from NAS `10.9.0.12`.

The probes send authentication requests only, never accounting start/stop or CoA
requests. They leave normal authentication audit rows; no temporary user accounts
are created. The localhost shared secret is read on the server, passed to
`radclient` through a protected temporary file, and removed in a `finally` block.
Passwords, secrets and raw debug output must not be printed or committed.

The production backup for this change is:
`/var/backups/vizbill-radius-username-z2VTQ1dI/filter.original`.

Verified upgrade on VIZBILL, 13 December 2026:

- Both PAP and CHAP accept the named family, internal-space names and mixed-case
  VIR tags, while bare IDs still authenticate. Wrong passwords (including trimmed
  versions), unregistered IDs, malformed realms, surrounding whitespace, control
  characters and explicitly blocked accounts remain rejected.
- All temporary test accounts and their authentication audit rows were removed.
- `WISNU@VIR404` received a real router Access-Accept and opened a new PPPoE
  accounting session on NAS `10.9.0.15` at 16:27:41 WIB. No customer password,
  invoice, status, router configuration or VPN service was changed by the rollout.
- Policy backup: `/var/backups/vizbill-radius-named-kgNLh5kj/filter.original`.
- The installed internal-space guard and other realm checks were preserved.
