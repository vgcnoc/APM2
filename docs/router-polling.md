# Shared router polling

For routers configured with `noc_protocol=snmp`, realtime traffic and CPU use the
background SNMP collector's current snapshot. Missing/stale SNMP telemetry is
unavailable, never a synthetic zero or a reason to poll traffic through API.

Customer PPPoE/Hotspot sessions continue to come from RouterOS API. A read-only
per-NAS snapshot is shared by realtime, customer connections, GIS, and routine
NAS health checks. Its 30-second lifetime preserves the existing session polling
cadence. Account/IP/MAC/uptime information and multiple Hotspot devices are kept.
Cache identities include tenant, NAS, host, port, and credentials; credential or
target changes cannot reuse an old snapshot.

A per-NAS lock prevents duplicate session logins when readers overlap. A busy,
unreachable, or permission-denied collector is not treated as a successful empty
session list. Existing RADIUS accounting fallback behavior is unchanged; this
optimization does not replace API sessions with SNMP or accounting.

For API-traffic routers, a traffic connection also publishes its full session
rows so subsequent customer readers do not log in again for the same sample.
The ordinary scheduler and UI consumers share the same per-NAS snapshots even
when they rebuild separate holding/partner aggregate caches.

API login/logout events remain visible in MikroTik logs whenever a new sample
or management action opens an API connection. This reduces duplicate polling;
it does not promise zero logins or suppress security logging. No API, firewall,
SNMP agent, VPN, RADIUS, or customer credentials are reconfigured by this change.
