# ONT remote

## Busy-router timeout fix (18 December 2026)

The first production attempt on CBDS VIRUZS reached the API successfully but
timed out reading its approximately 39k-entry connection table. Initial opening
now skips cleanup for the unused `192.0.2.1` template. Actual cleanup runs a
temporary native snapshot query on the router, selecting only the exact NAS
entry port and old ONT HTTP destination, never returning the full table to PHP.
Only that operation receives a 30-second read timeout; normal API requests keep
their existing short timeout. On expiry the watchdog disables itself before
cleanup to avoid overlapping jobs. No PPP/Hotspot sessions are disconnected.

Both classic `address:port` and newer separate address/port conntrack layouts are
handled. Timed-out API sockets are closed so a late reply cannot be confused
with a subsequent NAT write. Failed attempts retain ownership for safe recovery;
an unused failed reservation can be closed without scanning the table. Local
regression coverage includes stream framing, `!empty`/`!done`, traps, late/closed
connections, and placeholder/actual-cleanup paths.

CBDS VIRUZS additionally runs ROS 7.19.6 with `mode=home`, `scheduler=no` and
`flagged=no`. Remote opening now checks that restriction before reserving or
writing router configuration and reports it clearly. The router is NOT changed
to a less restrictive mode automatically. Enabling Scheduler requires an
authorized operator, physical confirmation and a maintenance window because
confirmation reboots the router. See [MikroTik device-mode](https://manual.mikrotik.com/docs/system-information-and-utilities/device-mode/).
Normal and Force scripts prepare one exact-comment `Vizbill ONT` DST-NAT rule:
TCP router port 8088 to ONT port 80. It is created **disabled**, with reserved
documentation placeholder `192.0.2.1` and `dst-address-type=local`. Per the revised
request, there is **no source-IP allowlist**. While enabled in direct/public mode,
anyone able to reach the public IP can reach the ONT's HTTP login on port 8088;
application login does not authenticate direct connections to that port. The
feature remains opt-in and initially disabled. It does not change WebFig's port
or affect DHCP, PPPoE or VPN. Port 8088 avoids WebFig's default port; audit existing
services, forwarding and firewall rules for any other use of 8088.

Duplicate rules or an existing comment with a different definition cause Normal
and Force installers to warn and skip only ONT preparation. Their final output
explicitly reports that remote ONT is not ready; the API/RADIUS/SNMP installation
can continue. Standalone ONT preparation still aborts on these conflicts before
writes. Reinstall and Force preserve an existing managed rule's target/disabled
state; neither deletes it. The previous built-in `VIZBILL-ONT-ADMINS` ACL is accepted
for migration but cleared only on a validated application open action. Custom
source allowlists are not silently removed.
Failover-only does not install it. `buildOntRemoteNatScript()` prepares just this
rule on an existing router without reinstalling VPN/RADIUS integration.

The RADIUS Online Users IP now offers an explicit remote confirmation, followed
by a browser link and **Tutup Remote**. Only network-management users
(`menu_routers` / `menu_radius_nas`, or holding super admin) can use POST actions;
read-only online-user access is insufficient. The backend derives the target
from fresh accounting, current-company NAS/router ownership and the actual
MikroTik PPP session, or Hotspot session with matching IP/username/MAC. It never
accepts a target IP or redirect URL from the browser. The returned entry is
`http://<NAS connection IP>:8088`, matching existing NAS/API transport:

- Non-empty valid `vpn_ip`: use that VPN IP for both API and the remote entry.
- No VPN IP: use the registered direct/public NAS IP (`nasname`).
- Invalid configured VPN or unreachable API: fail clearly; do not silently fall
  back to public IP or change any RADIUS/VPN configuration.

The optional isolated-origin, login-protected VPS proxy is documented separately
in [ont-remote-proxy.md](ont-remote-proxy.md). It now applies only to NAS with a configured
VPN IP. Public NAS keeps direct-link mode even when the VPN proxy is enabled.
The following describes direct-link mode.

For VPN mode, the browser's computer needs a VPN route and the router needs a
return route to the source. A router-to-VPS tunnel alone does **not** make this URL
reachable from an ordinary public browser. This implementation is a direct link,
not an HTTP reverse proxy through the application. Such a proxy would need an
isolated origin and separate security design, not exposure of untrusted ONT pages
under the authenticated application's origin.

In direct/public mode, the NAS IP must be assigned on a router interface and
8088 must be reachable. Source NAT/CGNAT alone does not provide inbound access.
When the NAS public IP is not a local interface IP, this version refuses opening
an unmatched rule and reports that explicit upstream port mapping or VPN is
needed. It does not guess or modify ISP gateway NAT mappings. A Hotspot IP can
belong to a phone rather than an ONT. The target must expose web management on
its session IP at port 80; forwarding cannot enable that management service.

Activation checklist (not performed on production by this implementation):

1. In the Data Router script modal or RADIUS/NAS script panel, choose **NAT Remote
   ONT Saja**. Review/copy that standalone preparation, not Force/reinstall of all
   integration. It never runs a router command from the web application itself.
   A pre-existing port-80 rule causes a preflight refusal: first inspect/disable
   that old rule and deliberately migrate its `dst-port` to 8088 in Winbox.
2. Review the public exposure warning. Keep the NAT disabled until a validated
   open action fills its exact destination interface IP and live customer target.
   No admin address-list entries are required, queried or created.
3. Ensure the router API account may create/run a scheduler with the existing
   `read,write,test` policies; do not grant unrelated policies automatically.
4. Set `RADIUS_ONT_REMOTE_ENABLED=true` only on the ONE active web node, then
   refresh Laravel configuration. Leave it false on the standby. This version
   uses an application-cache mutex and persistent owner reservation, **not** a
   cross-datacenter distributed lock; active-active control is unsupported.
   If changing active web nodes, first wait for/close all router remote sessions.
5. Test both transports with an ONT that permits HTTP management. For VPN mode,
   use a computer with the appropriate route. For public mode, verify actual
   inbound reachability and understand that source access is unrestricted during
   the short remote session. Confirm internet and WebFig remain unchanged.

A shared rule has one target. Another admin or target cannot take it over until
the owner closes it. Opening installs `VIZBILL-ONT-WATCH` on the router: every
10 seconds it checks the original live session ID/address/username, and after
30 runs (approximately five minutes) disables the remote rule, removes only its
matching TCP remote flows, then removes itself. It also closes when the
session disappears. It uses native commands compatible with ROS 6/7 and does not
require the web server to remain online. A router reboot resets scheduler
run-count; the live-session check still applies. Treat this as a bounded remote
convenience, not a replacement for management-VPN/firewall access controls.

Closing the browser tab alone does not immediately close the NAT. Use **Tutup
Remote**, even after automatic expiry, to release the persistent reservation.
On an API timeout, ownership remains reserved, the backend attempts to disable
the rule, and the router watchdog remains as fallback. If the cache was lost or
a rule/scheduler was manually altered, refuse takeover and inspect in Winbox.
Manual recovery: disable the exact `Vizbill ONT` rule, clear only the matching
NAS-entry:8088 → old-target:80 TCP connections, inspect/remove only
`VIZBILL-ONT-WATCH`, then clear the matching application cache reservation. Never
clear the entire conntrack table or disconnect a PPP/Hotspot customer to remote.

Initial preparation verification: 179 generator tests passed. Full generated
normal/Force/failover scripts compiled with `:parse` on both real ROS 6 and ROS 7
routers; every temporary parser job was removed. No compiled configuration or
remote NAT rule was installed by those checks. Later backend/UI tests are
recorded with the implementation handoff; parser checks alone are not proof of
browser reachability, scheduler runtime permissions or ONT HTTP availability.

Revised transport/source behavior: 30 backend tests / 160 assertions and 415
frontend/generator regression tests passed after merging with the current main
(including universal RouterOS and v6/v7 groups); the production frontend build
succeeded. These cover public/VPN endpoint
selection, no allowlist requirement, migration of only the built-in legacy ACL,
invalid-VPN no-fallback, CGNAT refusal, conflicting router services/NAT ports,
roles/company isolation, session matching, timeout reservation and exact-flow
cleanup. No production remote was activated or deployed for this revision.
