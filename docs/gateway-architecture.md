# NIZAM School-Local Edge Gateway — Architecture & Operations

Status: implemented and acceptance-tested (`tests/gateway-bridge.php`, 28/28).
This document covers the gateway itself, the same-canonical-link network design,
the three offline levels, reconciliation policy, and the operational runbook.

---

## 1. What the gateway is

The gateway is **the same NIZAM codebase and the same database schema** running
on school-owned hardware with its own local database (MariaDB/MySQL or
PostgreSQL). It is not a second school-management system: there is one
implementation of leases, change capture, permissions and conflict rules
(`SyncDeviceService`, `SyncPullService`, `SyncPushService`), and the cloud on
Railway remains the single authority for official data.

The gateway exists for one scenario: **the external internet is down but the
school LAN is up.** Authorized devices keep working against the local replica;
when the internet returns, the gateway relays local operations to the cloud,
which judges each one against the owner's *current* permissions, and the
gateway reconciles its local state to the cloud verdicts.

### Core components

| Piece | File | Role |
|---|---|---|
| Cloud gateway doors | `app/services/SyncGatewayService.php` | Full-row pull, reference tables, single-entity fetch (bearer + `platform=gateway` + `settings.manage` only) |
| Cloud relay judge | `app/services/SyncRelayService.php` | Re-runs every relayed operation through `SyncPushService::push()` as its **original owner**, with the owner's current cloud permissions |
| Gateway bridge | `app/services/GatewayBridgeService.php` | Reference refresh → pull pass → relay pass → reconciliation; keeps `sync_gateway_state` cursor |
| Provisioning CLI | `database/gateway.php` | `provision`, `sync [--loop=N] [--force-reference]`, `status`, `revoke` |
| Link config | `config/gateway.php` (gitignored, never packaged) | `enabled`, `cloud_url`, one-time bearer `token`, `device_uid` |
| Schema | migration `122_gateway_bridge.sql` (MySQL + PostgreSQL twins) | `sync_gateway_state`, `sync_operations.relayed_at` |

### How a bridge pass works

1. **Reference refresh** (at provision, on `--force-reference`, or when older
   than 15 minutes): school row, roles/permissions/role_permissions, member
   accounts (auth fields only), academic years, grades, buildings/floors/rooms,
   terms, exams, announcement templates, and device registrations. Identity
   ids are aligned to the cloud vocabulary; members missing from the cloud
   snapshot are deactivated locally. Password **hashes** and `session_epoch`
   replicate so previously provisioned devices can authenticate offline and a
   cloud password reset kills gateway leases too.
2. **Pull pass**: `GET /api/v1/sync/pull?mode=full` streams the change log in
   batches of 200, but each entry carries the **current full row** (minimized),
   not a historical diff. The local capture triggers re-log every applied row,
   so LAN devices pull from the gateway's *own* change log with the same API
   contract they use against the cloud. The cursor (`cloud_seq`) advances only
   after a batch is fully applied; self-referencing rows get a deferred retry
   round, and a missing FK target forces a reference refresh and retry.
3. **Relay pass**: every local operation with `relayed_at IS NULL` (plus
   conflicted/pending ones, so later cloud resolutions propagate) is forwarded
   to `POST /api/v1/sync/relay`. The cloud looks up the operation's `user_id`,
   re-reads that member's **current** roles/permissions, and replays the
   operation through the ordinary push engine. The gateway token only opens
   the door; it never authorizes the write itself.
4. **Reconciliation**: the cloud verdict replaces the local one.
   - `accepted` → fetch the cloud row (`/api/v1/sync/entity`) and adopt it,
     including the cloud id (attendance merges by student+date natural key;
     homework/announcements remap provisional local ids).
   - `rejected` → undo the provisional local write (attendance deleted by
     natural key; an announcement update restores the previous cloud row).
   - `conflicted` → undo if locally accepted, store the server row in the
     operation's `conflict` payload; the cloud conflict workspace
     (`/sync/workspace`, `settings.manage`) resolves it and the resolution
     propagates on the next pass.

A queued operation is **never** shown as officially completed before the cloud
(or, for LAN-only reads, the gateway) has accepted it. Local acceptance is
provisional and labeled as such in every client.

---

## 2. What replicates — and what never does

**Replicated entities** (change log, minimized): classes, subjects, students,
student_enrollments, teachers, teacher_assignments, timetables,
homework_assignments, attendance_records, exam_sittings, exam_scores,
announcements.

**Minimization** (same list as the migration-121 capture triggers):
`national_id`, `source_student_code`, `gender`, `gender_source`,
`date_of_birth`, `religion`, `inclusion_category`, `religion_source`,
`second_language`, `second_language_source`, `phone`, `guardian_phone`,
`address`, `class_attribute_raw`, `import_source`, `class_attribute_source`,
`email` — plus free-text `notes` on students/teachers — never reach the
replica or any device pull. Sensitive roster fields stay cloud-only.

**Reference tables** replicate because the local schema has FKs to them and
offline authentication needs them: schools (own row, contact fields excluded),
roles, permissions, role_permissions, users (school-scoped auth fields:
username, password **hash**, full_name, role_id, is_active, session_epoch,
must_change_password, activated_at, mfa fields), academic_years, grades,
sync_devices (school-scoped, **digest-only** tokens), buildings, floors, rooms,
academic_terms, exams, announcement_templates.

**Never local:**
- New account provisioning, activation, role changes, password resets,
  recovery-code management — online only, cloud only.
- New device registration: the gateway's login door answers
  `403 gateway_mode`. Devices register against the cloud and replicate down.
- Privileged writes (final grades, financial posting, placements, guardian
  relationships, permissions). The offline write surface is exactly the
  push engine's allow-list: `attendance.record`, `homework.create` (draft),
  `announcement.create`, `announcement.update` (optimistic `base_version`).
  Everything else requires the online cloud.
- Notifications are not replicated (no local delivery claims).

---

## 3. Provisioning & operations runbook

Prerequisites: school hardware with PHP 8.2+, the same NIZAM release as the
cloud, a local database, and a member with `settings.manage` who performs the
one-time link. The release package (`package.ps1`) never ships
`config/config.php` or `config/gateway.php`.

```bash
# 1. Install the release, create config/config.php for the LOCAL database,
#    then apply all migrations (same schema as the cloud):
php database/migrate.php

# 2. One-time link (registers a 'gateway' platform device on the cloud,
#    writes config/gateway.php, runs the first full sync):
php database/gateway.php provision --cloud=https://nizam.example.school \
    --username=<settings.manage member> --name="School gateway"
#    (password is prompted on STDIN; never pass it in shell history)

# 3. Keep it fresh — cron / Task Scheduler every 5 minutes:
php database/gateway.php sync

#    or a resident loop (minimum 5s between passes):
php database/gateway.php sync --loop=30

# 4. Inspect:
php database/gateway.php status

# 5. Decommission (revokes the cloud device, disables the link):
php database/gateway.php revoke
```

`sync` summary fields: `reference` (refreshed?), `pulled`, `relayed`,
`cloud_seq`, `error`. A network failure is recorded in
`sync_gateway_state.last_error` and retried on the next pass — the gateway
never blocks LAN service because the cloud is unreachable.

**Lost/stolen gateway hardware:** run `revoke` from any installation (or
revoke the gateway device in the cloud's device management). The bearer token
is stored only as a digest on the cloud; revocation is immediate. Re-provision
replacement hardware with a fresh link.

---

## 4. Same canonical link (split-horizon design)

Target: **one canonical URL**, e.g. `https://nizam.example.school`, that
answers from Railway when reached from the internet and from the gateway when
reached from the school LAN. This is a *deployment design* for managed school
networks — it requires control of the domain's DNS and the school's resolver.
The default `*.up.railway.app` hostname cannot do this.

### 4.1 DNS

- **Public DNS:** `nizam.example.school` A/AAAA (or CNAME) → Railway custom
  domain, TLS terminated by Railway.
- **School resolver (split-horizon):** the school's DNS server (router,
  Windows DNS, dnsmasq, Pi-hole…) serves an override zone answering
  `nizam.example.school` → gateway LAN IP. All school DHCP clients use that
  resolver. Outside the school, public DNS is unaffected.
- The gateway must have a **stable LAN IP** (DHCP reservation).

### 4.2 Local TLS

The gateway must present a certificate valid for the *same hostname*:
- Preferred: a public certificate for `nizam.example.school` obtained via
  DNS-01 challenge (works even though the HTTP-01 path points at Railway),
  installed on the gateway's reverse proxy (Caddy/nginx/Apache) and renewed
  automatically; or
- A school-internal CA certificate for the hostname, with the CA root
  distributed to managed school devices.

Never disable certificate verification in clients to make this work. The
Flutter app and PWA both require valid TLS for the canonical origin.

### 4.3 Health detection & failover

- Liveness: `GET /healthz` (no database touch). Deep readiness: `GET /readyz`
  (database connectivity **and** current schema present). Both exist on every
  installation, cloud and gateway alike.
- The school resolver/monitor probes the gateway's `/readyz`. If the gateway
  fails, the override is withdrawn (short TTL, e.g. 30–60s) so the hostname
  resolves to Railway again — *provided the internet is actually up*.
- If both the gateway and the internet are down, clients fall back to
  **device-local offline mode** (level 1 below). Clients never silently
  switch origins: the PWA is same-origin by construction, and the Flutter app
  uses the canonical origin with the endpoint-selection strategy in §4.4.

### 4.4 Session & sync continuity

- **Bearer device tokens work on both installations**: `sync_devices`
  (digest-only) replicates to the gateway, so a provisioned native device
  authenticates against either answerer of the hostname.
- **PHP web sessions do not replicate.** A browser that was logged in against
  the cloud and now reaches the gateway must sign in again (credentials verify
  against replicated hashes). This is honest, documented behavior — not a
  silent session transfer.
- **Sequence spaces are per-installation.** The cloud and the gateway each
  have their own `sync_changes` log. Every device pull response therefore
  carries `origin: "cloud" | "gateway"`, and clients persist it with their
  cursor. When the origin changes — or the reported school sequence regresses
  (fresh/replaced gateway) — the client **re-baselines with `since=0`**.
  Re-pulling is safe: payloads are current rows applied as idempotent upserts,
  and pushes are idempotent by `operation_id`. The Flutter client must
  implement the same rule (see `public/assets/js/sync-client.js` for the
  reference implementation).
- The gateway's own bridge cursor (`cloud_seq`) is separate from any device
  cursor and always refers to the cloud log.

---

## 5. The three offline levels (honest limits)

| Level | What works | What does not |
|---|---|---|
| **1. Device-local** (no LAN, no internet) | Previously synced data readable from the local store; approved operations queued in the durable outbox with provisional status; lease expiry enforced | No new sign-in (no server to verify against), no shared data with other devices, no privileged operations, nothing officially completed |
| **2. School LAN** (internet down, gateway up) | Everything in level 1 **plus** shared school data: multiple authorized devices read/write against the gateway replica; operations accepted locally and relayed later; conflicts tracked | Cloud-only data (sensitive fields, notifications, finance, final grades) unavailable; local acceptance is provisional until relay; no new accounts/devices |
| **3. Fully disconnected school** (no gateway, no internet) | Each device independently at level 1 | **Devices cannot share data with each other.** There is no device-to-device channel; claiming otherwise would be false |

Two disconnected devices never communicate without a LAN and a gateway.
A first-time browser that never cached the PWA cannot install it offline.

---

## 6. Feature parity: cloud vs gateway

| Capability | Cloud | Gateway |
|---|---|---|
| Sign-in of previously provisioned members/devices | yes | yes (replicated hashes, epoch binding) |
| New account provisioning / activation / recovery | yes | **no** (`gateway_mode` / online-only) |
| New device registration | yes | **no** — register on cloud, replicates down |
| Full web administration (all portals) | yes | same codebase, but data limited to the replica; cloud-only modules show honest empty/unavailable states |
| Sync pull/push/status/resolve API | yes | yes, identical contracts |
| Offline write surface | attendance, homework draft, announcements | same allow-list, provisional until relayed |
| Privileged writes (grades, finance, roles, placement, guardians) | yes (online) | **no** — relayed ops are judged by current cloud permissions; these actions are not in the offline allow-list at all |
| Sensitive roster fields | yes | **never replicated** |
| Notifications | yes | not replicated |
| Conflict workspace | authoritative | mirrors cloud verdicts |
| Audit | cloud `activity_logs` + sync ledger | local ledger + relayed ops attributed to original owner on cloud |

---

## 7. Security boundaries

- Gateway link token: 256-bit random bearer, stored **digest-only** on the
  cloud, held only in gitignored/packaging-excluded `config/gateway.php`.
- Gateway doors (`reference`, `entity`, `relay`, `mode=full`) require a bearer
  context whose device is `platform=gateway` **and** whose owner has
  `settings.manage` (`SyncGatewayService::guard`). Android/PWA tokens get 403;
  anonymous callers get 401.
- Relay never trusts the gateway's word: each operation is re-judged as its
  original owner with the owner's **current** cloud permissions. A revoked
  permission rejects the relay and the provisional local row is undone
  (acceptance-tested).
- Leases: 7-day expiry, role/permission/operation snapshot, `session_epoch`
  binding; a cloud password reset invalidates gateway leases on the next
  reference refresh (acceptance-tested).
- Local data protection: the replica holds no sensitive roster fields, no
  plaintext passwords, no plaintext recovery codes, no plaintext device
  tokens. The gateway host itself must be physically secured, disk-encrypted
  where possible, and its database not exposed beyond the LAN.
- Uploads execution lockout (`.htaccess`, O-18) ships with every installation.

---

## 8. Backup & recovery

- **Cloud:** Railway PostgreSQL backups per `docs/disaster-recovery.md` —
  unchanged; the gateway adds no new cloud backup burden.
- **Gateway:** scheduled local database dumps (`mysqldump` / `pg_dump`) plus
  `config/config.php` and `config/gateway.php` (the link token is a secret —
  store backups encrypted, off the gateway host). The replica is *derivable*:
  a lost gateway can be rebuilt from scratch by re-installing the release,
  re-running migrations, and re-provisioning (fresh link + full pull). Local
  operations that were never relayed are the only irreplaceable gateway data —
  back up `sync_operations` frequently (every pass is cheap).
- **Recovery order:** restore cloud first if both were lost; the gateway
  re-syncs from the cloud authority. Never restore a gateway backup over a
  newer cloud state and relay it blindly — relayed operations are idempotent
  by `operation_id`, and the cloud ledger replays answered operations, but
  re-provisioning is the cleaner path when in doubt.

---

## 9. Acceptance evidence

`tests/gateway-bridge.php` spins up a real second installation (separate
database + separate PHP server + separate data path) against the dev cloud and
verifies, end to end: provisioning, full replication counts, minimization,
hash-only credentials, digest-only devices, the `gateway_mode` login door,
all four gateway-door guards, LAN pull from the gateway's own log, provisional
local acceptance, cross-device LAN visibility, relay under the original owner,
permission revocation → rejection + local undo, conflict propagation, cloud
resolution propagation, epoch-bump lease kill, cursor parity, and zero owed
operations. Run:

```bash
php tests/gateway-bridge.php --base=http://127.0.0.1:8093 --password=<dev admin password>
```

Network-level items (split-horizon DNS, local TLS certificates, resolver
failover) are **deployment design** in §4 and require the school's domain and
network control; they are not simulated by the acceptance suite and must be
verified on the managed school network at installation time.