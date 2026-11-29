# Implementation status

**Source of truth:** `docs/requirements-register.md`. This file is generated from
that register by `tests/implementation-status.php`; it never introduces a status
the register does not carry. Refresh with
`php tests/implementation-status.php --write`.

## Totals

| Status | Rows | Share |
|---|---|---|
| **VC** — verified complete | **251** | 95.8 % |
| **IU** — implemented, unverified | **0** | 0.0 % |
| **NS** — not started | **0** | 0.0 % |
| **BL** — blocked | **11** | 4.2 % |
| **NA** — not applicable | **0** | 0.0 % |
| **Total requirement rows** | **262** | 100 % |

A `VC` row names the command or screen that proved it. An `IU` row is not a soft
"done": the code exists but the acceptance criterion has no proof yet. A `BL` row
names the external dependency in the register and in
`docs/decisions-and-blockers.md`.

## Status by specification area

| Area | Rows | VC | IU | NS | BL |
|---|---|---|---|---|---|
| S0 execution contract | 5 | 5 | 0 | 0 | 0 |
| S1 reconciliation | 4 | 4 | 0 | 0 | 0 |
| S2 architecture | 4 | 4 | 0 | 0 | 0 |
| S3 domain/data architecture | 5 | 5 | 0 | 0 | 0 |
| S4 Japanese-inspired education | 9 | 9 | 0 | 0 | 0 |
| S5 frameworks & policy | 11 | 11 | 0 | 0 | 0 |
| S6 students & lifecycle | 5 | 4 | 0 | 0 | 1 |
| S7 academic operations | 7 | 7 | 0 | 0 | 0 |
| S8 attendance & wellbeing | 5 | 5 | 0 | 0 | 0 |
| S9 teachers & staff | 5 | 5 | 0 | 0 | 0 |
| S10 governance | 4 | 4 | 0 | 0 | 0 |
| S11 timetable & calendar | 5 | 5 | 0 | 0 | 0 |
| S12 school operations | 6 | 6 | 0 | 0 | 0 |
| S13 finance | 5 | 5 | 0 | 0 | 0 |
| S14 portals | 7 | 6 | 0 | 0 | 1 |
| S15 notifications & workflow | 5 | 5 | 0 | 0 | 0 |
| S16 documents & files | 5 | 5 | 0 | 0 | 0 |
| S17 database parity | 5 | 5 | 0 | 0 | 0 |
| S18 security & privacy | 6 | 5 | 0 | 0 | 1 |
| S19 audit & history | 4 | 4 | 0 | 0 | 0 |
| S20 design & visual | 6 | 6 | 0 | 0 | 0 |
| S21 reporting & analytics | 3 | 3 | 0 | 0 | 0 |
| S22 smart detection | 3 | 3 | 0 | 0 | 0 |
| S23 performance | 2 | 2 | 0 | 0 | 0 |
| S24 offline & online | 3 | 3 | 0 | 0 | 0 |
| S25 backup & restore | 4 | 4 | 0 | 0 | 0 |
| S26 real-data reconciliation | 3 | 2 | 0 | 0 | 1 |
| S27 testing strategy | 6 | 6 | 0 | 0 | 0 |
| S28 end-to-end scenarios | 8 | 8 | 0 | 0 | 0 |
| S29 visual acceptance | 3 | 3 | 0 | 0 | 0 |
| S30 documentation | 2 | 2 | 0 | 0 | 0 |
| S31 governance | 2 | 2 | 0 | 0 | 0 |
| S32 final acceptance (45 conditions) | 28 | 26 | 0 | 0 | 2 |
| Addendum A | 3 | 3 | 0 | 0 | 0 |
| Addendum B | 3 | 3 | 0 | 0 | 0 |
| Addendum C | 3 | 3 | 0 | 0 | 0 |
| Addendum D | 2 | 2 | 0 | 0 | 0 |
| Addendum E | 3 | 3 | 0 | 0 | 0 |
| Addendum F | 2 | 1 | 0 | 0 | 1 |
| Addendum G | 3 | 3 | 0 | 0 | 0 |
| Addendum H | 1 | 1 | 0 | 0 | 0 |
| Addendum I | 2 | 1 | 0 | 0 | 1 |
| Addendum J | 3 | 3 | 0 | 0 | 0 |
| Addendum K | 3 | 3 | 0 | 0 | 0 |
| Addendum L | 3 | 2 | 0 | 0 | 1 |
| Addendum M | 3 | 3 | 0 | 0 | 0 |
| Addendum N | 1 | 1 | 0 | 0 | 0 |
| Addendum O | 2 | 2 | 0 | 0 | 0 |
| Addendum Q | 2 | 2 | 0 | 0 | 0 |
| Addendum R | 5 | 5 | 0 | 0 | 0 |
| Addendum S | 2 | 2 | 0 | 0 | 0 |
| Addendum T | 4 | 3 | 0 | 0 | 1 |
| Addendum U | 1 | 1 | 0 | 0 | 0 |
| Addendum V | 1 | 1 | 0 | 0 | 0 |
| Addendum W | 1 | 0 | 0 | 0 | 1 |
| Addendum X | 1 | 1 | 0 | 0 | 0 |
| Addendum PD (data governance) | 4 | 4 | 0 | 0 | 0 |
| Portal addition | 19 | 19 | 0 | 0 | 0 |

## What remains

Every remaining row is listed here by id, so a claim of completeness can be checked
against the register rather than against prose.

### Unresolved required rows (8)

| Id | Requirement | Status |
|---|---|---|
| `REQ-6.5` | Real records reconciliation | BL |
| `REQ-14.7` | No cross-record access | BL |
| `REQ-18.6` | Egyptian PDP Law 151/2020 and Decree 816/2025 | BL |
| `REQ-26.1` | Inventory every accessible source | BL |
| `REQ-32.18` | Online install works | BL |
| `REQ-32.27` | No unauthorized record access | BL |
| `REQ-T.3` | Documented RPO/RTO with the school | BL |
| `REQ-W.1` | Final institutional completeness audit | BL |

### Unresolved applicable rows (0)

None.

### Optional capabilities awaiting scope confirmation (3)

| Id | Requirement | Status |
|---|---|---|
| `REQ-F.2` | Medication/first-aid events where lawful | BL |
| `REQ-I.2` | Curriculum resource collections | BL |
| `REQ-L.3` | Budgets/procurement/petty cash | BL |

## How to recompute

Parse rows matching `^\| (REQ-[A-Za-z0-9.]+) \|`, read the applicability and status
cells, and group by the id prefix. The totals above are the direct output of that
parse over 262 rows: 251 VC, 0 IU, 0 NS, 11 BL, 0 NA.

