# Lab Defence Lab Defence R23.8 — production-hardening review

**Build:** `2026082101`  
**Base:** `2026082003` / R23.7 my.itmo reviewmerge.1  
**Declared Moodle support:** 4.4–4.5  
**Package maturity:** `MATURITY_BETA`

## Scope

This pass treats the supplied refined TZ and reference index as the implementation contract. It preserves the existing Lab Defence/Lab Defence booking architecture and hardens it rather than adding a parallel booking model.

## Implemented domain corrections

- Lab Defence active-intent policy is now **one active appointment or queue per laboratory**, not one per Lab Defence.
- A logical student/group subject may hold active intents for different labs only when their intervals do not overlap.
- Same-lab duplicate intent is rejected server-side.
- Reregister requires authoritative `sourceappointmentid`; it moves exactly that appointment/lab and preserves other active labs.
- Queue V1 is lane-specific. New queue entries require a concrete teacher and a full selected lane; no `teacherid = 0` any-teacher queue is created.
- Queue promotion preserves lab and trainer identity.
- A successful booking removes only stale queue rows for the **same lab**, not queues for other laboratories.
- Existing Lab Defence locks/transactions/slot-row serialization remain the write-boundary foundation.

## Student flow

- Multiple current appointment/queue cards are returned and rendered.
- Lab selector state is per lab (`available`, active appointment, queue, completed/reopened, report readiness blockers).
- Availability is bounded to 42 days using six week slices rather than an unbounded semester load.
- Desktop availability supports a date-column × time-row slot table; list mode remains available and is the mobile-friendly representation.
- Availability DTOs apply the server hard-rule gate and capacity checks before presentation.
- Total and trainer-specific capacity are kept distinct for pooled/multi-trainer slots.
- Reregister UI carries the selected source appointment id.
- Meeting links remain owned-booking data, not pre-booking availability data.

## Assignment integration

- Added nullable `labdefence_labitems.assignmentcmid` and `reportreadiness` (`none`, `submitted`, `graded`).
- Linked CM validation requires a real Assignment in the same course.
- Readiness and report grade/status are read from Assignment/Gradebook APIs; Lab Defence does not store the Assignment report grade as a second authoritative value.
- Upgrade is recovery-safe/idempotent and adds the relevant index.
- Backup annotates the cross-CM reference; restore remaps it and clears readiness when the linked Assignment is not restored.
- Missing/stale Assignment references fail closed with a normal Lab Defence reason instead of causing a fatal student-page error.

## Teacher console

- Added previous/today/next-day navigation.
- Group appointments are presented as one logical card rather than duplicated physical-member cards.
- Ambiguous legacy multi-trainer appointments with no authoritative selected teacher are not duplicated into every ordinary teacher lane.
- Assignment report status/grade is displayed read-only when configured.

## Coordinator consolidation

- Primary Lab Defence `Защиты` no longer delegates to the legacy appointments Grid.
- Added a dedicated operational read model/template with server-side pagination and filters for date, teacher, lab, status and student/group search.
- Columns cover time, teacher, student/group, lab, status, defence grade and place.
- Schedule Week/Day/Builder workspaces use a wide layout inside the Moodle content shell.

## Visual Schedule Builder

- Create now requires a short-lived server-side preview proof/hash tied to user + Lab Defence + normalized payload.
- Any meaningful payload change invalidates the browser proof.
- The commit path re-runs the authoritative preview while holding the Lab Defence schedule mutation lock and verifies the hash before materialization.
- Conflict count blocks Create; exact duplicates remain skippable.
- Request-token idempotency is preserved for already-committed retries.
- Non-JS form flow also carries Preview → Create proof fields.

## UI / accessibility / language hardening

- New CSS remains scoped to Lab Defence and does not globally redefine Moodle core controls.
- Added wide-workspace, slot-table, coordinator-list and report-status styles.
- RU/EN strings were added for new Lab Defence states, Assignment blockers, preview-gate errors and multi-lab actions.
- New flows use native links/buttons/form controls and existing Core modal/AMD conventions rather than introducing a custom application shell.

## Automated/static review completed in this package

- Full PHP syntax lint: **132 PHP files — PASS**.
- Changed AMD JavaScript syntax (`node --check`) — **PASS**.
- XML parse for `db/install.xml` — **PASS**.
- `git diff --check` — **PASS**.
- Literal `get_string(..., 'labdefence')` keys used by PHP are present in English language pack — **PASS**.
- Packaged PHPUnit-style test methods after this pass: **39** (runtime execution still requires Moodle test environment).
- Added/updated regression tests for per-lab intent, cross-lab overlap, explicit-source reregister, lane-specific queue behavior, preview proof and payload invalidation.
- `amd/build/studentbooking.min.js` and `amd/build/schedulebuilder.min.js` are source-synchronized with changed `amd/src` modules for this artifact.

## Runtime gates not executable in this isolated source environment

The following must still be executed on real Moodle staging before changing maturity/tagging as production:

1. Moodle 4.4.x install/upgrade and relevant PHPUnit suite.
2. Moodle 4.5.x install/upgrade and relevant PHPUnit suite.
3. Backup/restore including linked Assignment present and absent cases.
4. Browser/Behat critical path: student booking → teacher grading → Gradebook update.
5. Race scenarios with real Moodle lock backends and concurrent requests.
6. 20-trainer coordinator acceptance/load check.
7. Official Moodle `grunt amd` build. The supplied artifact follows the base package's source-synchronized AMD staging convention because the Moodle Grunt toolchain is not present in this environment.

`MATURITY_BETA` is deliberately retained until those runtime gates are green.
