# Lab Defence R23.6 UX1 review1 — staging acceptance plan

## Decision gate

Use this plan on a **test/staging Moodle only**. R23.6 UX1 review1 is suitable to
start staging acceptance, but it is not production-certified until the mandatory
gates below pass on the same Moodle branch, PHP family, database family, theme,
roles/capability overrides, calendar setup, and relevant course configuration as
production.

Recommended minimum matrix:

- Moodle 4.4 latest patch used by the organisation;
- Moodle 4.5 latest patch used by the organisation;
- the production database family (for example MariaDB/MySQL or PostgreSQL);
- the production PHP family supported by that Moodle release;
- the production theme plus Boost as a control;
- individual and existing-Moodle-group Lab Defence modes where both are used.

Do not use real student data for this acceptance pass.

---

## 0. Test data

Create a dedicated course `Lab Defence R23.6 QA` and these accounts:

- `qa_coord` — editing teacher / coordinator;
- `qa_teacher_a` — non-editing teacher;
- `qa_teacher_b` — non-editing teacher;
- `qa_student_01` … `qa_student_05` — students.

Create one Moodle group `QA-G1` containing students 01–05.

For the main fresh Lab Defence activity create six laboratories:

| Short name | Name | Maximum |
|---|---|---:|
| LR1 | Laboratory 1 | 3 |
| LR2 | Laboratory 2 | 4.5 |
| LR3 | Laboratory 3 | 2 |
| LR4 | Laboratory 4 | 5 |
| LR5 | Laboratory 5 | 1.5 |
| LR6 | Laboratory 6 | 4 |

Use harmless QA meeting URLs, for example `https://example.test/teacher-a` and
`https://example.test/teacher-b`. Do not use real private meeting rooms for QA.

For every case record: Moodle branch/build, PHP, DB, theme, role, browser,
expected result, actual result, PASS/FAIL, screenshot/log reference.

---

## 1. Installation and upgrade gates — P0

### QA-001 Clean install

1. Start from a clean Moodle 4.4 test instance with no Lab Defence installed.
2. Install this plugin.
3. Repeat on Moodle 4.5.
4. Visit Notifications / run `php admin/cli/upgrade.php --non-interactive`.

**PASS:** no install/upgrade exception; all Lab Defence tables exist; plugin reports
version `2026081903`; no debugging warnings attributable to Lab Defence.

### QA-002 Real r22 -> R23.6 review1 upgrade

1. Restore/clone an anonymised staging database that contains the actual r22
   Lab Defence schema/data pattern used by production.
2. Snapshot DB + moodledata + code before upgrade.
3. Replace only `mod/labdefence` with R23.6 UX1 review1 and run the Moodle upgrade.
4. Open at least one old individual, group, queue, and selected-mentor Lab Defence.

**PASS:** old activities remain legacy (`labdefencemode=0`); old appointments,
queues, mentors, registration times and booking locks remain coherent; no R23
lab identity is invented for old rows; legacy workflows still operate.

### QA-003 Failed-upgrade rollback drill

On a disposable clone, interrupt/reject an upgrade and restore the snapshot.

**PASS:** the team has a verified rollback procedure. Do not approve production
without a DB rollback path; replacing the ZIP alone is not a schema rollback.

---

## 2. Laboratory definitions and Gradebook — P0

### QA-010 Six independent grade items

Create LR1–LR6 with the maxima above.

**PASS:** Gradebook contains six distinct Lab Defence lab items with the correct
maxima. The legacy aggregate Lab Defence item must not be used for Lab Defence
scores.

### QA-011 Stable identity on rename/reorder

1. Record LR2's item number / Gradebook item identity.
2. Rename LR2 and move it before LR1.

**PASS:** its item number remains unchanged; only display metadata/order changes.

### QA-012 Maximum cannot invalidate existing grade

1. Grade a student LR2 = 4.0 / 4.5.
2. Attempt to lower LR2 maximum to 3.5.

**PASS:** change is rejected; existing local and Gradebook values stay unchanged.

### QA-013 Case-insensitive shortname uniqueness

Create `LR1`, then try `lr1`.

**PASS:** duplicate is rejected.

### QA-014 Mode transition guards

A. Legacy Lab Defence with any appointment/queue -> try enabling Lab Defence.

B. Lab Defence Lab Defence with at least one laboratory -> try disabling Lab Defence.

**PASS:** both transitions are rejected with a clear message.

---

## 3. Parallel schedule / visual management — P0

### QA-020 Two simultaneous trainer rows

Use Visual Schedule Builder:

- one future day;
- 14:00–15:00;
- 15-minute duration;
- trainers A and B;
- `per trainer` parallel mode.

**PASS:** eight materialized rows total (4 per trainer); at each time there are
independent A and B rows; no false collision between different trainers.

### QA-021 Week mixed/parallel rendering

Book one of two simultaneous rows and leave the other free.

**PASS:** Week view represents mixed state without pretending the whole time cell
is entirely free or occupied; details identify the two lanes correctly.

### QA-022 Day × trainers privacy

Login as teacher A, then teacher B.

**PASS:** ordinary teachers see participant details only for appointments in their
own operational lane. Coordinator can see all lanes.

### QA-023 Agenda pagination/filter sanity

Create enough slots to span several pages/ranges.

**PASS:** Agenda returns bounded data, filters do not silently expose another
trainer's participant rows, and navigation does not load the whole semester into
one response.

### QA-024 Internal overlap rejection

In one builder request add overlapping rules for the same trainer.

**PASS:** preview flags conflict and commit refuses it.

### QA-025 Existing selected mentor appointment collision

Create a slot whose persistent trainer is A but whose booked appointment has
selected mentor B. Try to generate another overlapping B slot.

**PASS:** B is treated as busy and new materialization is rejected.

### QA-026 Existing selected mentor queue collision

Repeat QA-025 with B present only in a queue row.

**PASS:** conflict is still detected, preventing a future promotion into a double
mentor assignment.

### QA-027 Idempotent double submit

Send the same builder request twice with the same request token (double-click or
repeat the AJAX call).

**PASS:** one batch/one set of slots only; second response is a replay, not a
second materialization.

### QA-028 Large but valid batch

Generate 500–1500 materialized slots across multiple trainers.

**PASS:** completes without duplicate rows, PHP timeout, runaway memory, or a
whole-semester unbounded page query. Record response times and DB slow-query log.

### QA-029 Hard limits

Try >730-day recurrence and >2000 materialized candidates.

**PASS:** server rejects before expensive/unbounded materialization.

---

## 4. DST/timezone — P0

Use a course/user timezone of `Europe/Amsterdam`.

### QA-030 Autumn transition

Generate weekly Monday 16:00 slots spanning 19 and 26 October 2026.

**PASS:** both display at local 16:00 despite UTC offset change.

### QA-031 Spring-forward nonexistent time

Attempt Sunday 02:30 on 28 March 2027.

**PASS:** builder rejects the nonexistent local wall-clock time rather than
silently normalising it to another time.

---

## 5. Meeting resource library — P0

### QA-040 Personal defaults

Teacher A creates a personal online resource and marks it default.

**PASS:** it is available to A in scheduling and is not editable as A's personal
resource by unrelated teacher B.

### QA-041 Immutable slot snapshot

1. Create slots using A's resource URL `.../v1`.
2. Change the resource to `.../v2`.

**PASS:** existing slots keep `v1`; newly created slots use `v2`.

### QA-042 HTTPS validation

Try a new direct URL beginning with `http://`.

**PASS:** rejected server-side.

### QA-043 Student URL privacy

As an unbooked student inspect Week/list UI and browser developer tools/network
responses. Then book the slot.

**PASS:** real meeting URL is absent before entitlement; after booking the
student can access the intended snapshot URL. Other students cannot obtain it
from hidden HTML/JSON for that slot.

---

## 6. Booking lifecycle / laboratory identity — P0

### QA-050 One active intent

Student 01 books LR1, then from a second browser/session tries another slot for
LR2 before LR1 is resolved.

**PASS:** only the configured maximum number of active booking/queue intents
survives; no race produces two active rows.

### QA-051 Queue preserves lab identity

Queue Student 02 for LR3, then free capacity and promote.

**PASS:** resulting appointment still points to LR3.

### QA-052 Reregister/transfer preserves lab identity

Exercise reschedule/reregister and staff transfer.

**PASS:** selected lab stays unchanged unless there is an explicit supported
workflow to change it; no NULL or different lab is created accidentally.

### QA-053 Completed lab cannot be silently repeated

Grade LR1 successfully, then attempt another LR1 booking.

**PASS:** blocked until staff explicitly reopen that subject/lab.

### QA-054 Reopen is lane-authorised

Teacher A attempts a crafted reopen for an appointment/lab belonging to B.

**PASS:** rejected. Coordinator/all-lanes role can perform authorised reopen.

---

## 7. Evaluation and Gradebook — P0

### QA-060 Decimal grade routing

Grade LR2 = 3.75 / 4.5.

**PASS:** appointment shows 3.75 and only LR2's Gradebook item receives 3.75.

### QA-061 Save & next lane/day

Prepare A and B with interleaved parallel appointments. Grade an A appointment
using Save & next.

**PASS:** next appointment is the next A appointment in the same local day; it
does not jump into B's lane.

### QA-062 Crafted foreign-lane AJAX/classic grade

As teacher A submit B's appointment id through both AJAX and classic evaluation
paths.

**PASS:** both are rejected server-side; B's appointment and Gradebook remain
unchanged.

### QA-063 Locked Gradebook item rollback

1. Give Student 01 an LR2 grade.
2. Lock LR2's grade item in Gradebook.
3. Try changing the defence grade.

**PASS:** operation reports rejection; local appointment grade/feedback also
remain at their previous values. No split-brain local/Gradebook state.

### QA-064 No-show

Grade a fresh lab, then mark the same current attempt no-show according to the
supported evaluation workflow.

**PASS:** no negative sentinel is sent to Gradebook; projection is cleared or
falls back to the prior valid attempt according to the defined re-defence rule.

### QA-065 Group grading atomic rollback

Use an existing-group Lab Defence and a 5-member logical group, all with the same
lab identity. Submit valid grades for members 1–4 and deliberately make member 5
invalid (for example over the lab maximum) in one grading submit.

**PASS:** the whole operation fails and **none** of members 1–4 retain new local
or Gradebook values.

### QA-066 Group integrity corruption fails closed

On a disposable DB clone only, deliberately corrupt one logical group's rows to
contain a mixed lab id or mentor scope.

**PASS:** grading/reopen reports an integrity error; it does not guess which lab
or mentor should win.

---

## 8. Bulk mutation / booking race — P0

### QA-070 45 free + 5 occupied

Select 50 future slots where 45 are free and 5 have appointments, then bulk
update/delete with the normal workflow.

**PASS:** only the 45 free future rows are changed/deleted; occupied rows are
partitioned and preserved.

### QA-071 Race bulk delete vs booking

Use two sessions/processes: pause as close as practical to a bulk delete while a
student books the same free slot.

**PASS:** booking and destructive mutation cannot both successfully pass an
unlocked occupancy check. Final state is coherent: either booking wins and slot
survives, or deletion wins before booking and booking receives a clean failure.

### QA-072 Race classic add/edit vs Builder

Run legacy add/edit/reschedule/CSV import overlapping the same trainer/time while
Builder commits.

**PASS:** Lab Defence-wide schedule mutation locking prevents conflicting final
schedule rows.

---

## 9. Backup / restore — P0

### QA-080 Backup with userinfo

Back up the QA course including users and restore into a new course.

**PASS:** lab definitions/item numbers, appointment/queue `labitemid`, groups,
selected mentors, batch provenance, meeting-resource provenance/snapshots and
Gradebook lab items restore coherently.

### QA-081 Backup without userinfo

Back up/restore without user data.

**PASS:** no userid=0 appointment/queue placeholders are created; materialized
schedule remains functional; privacy-sensitive batch creator/free-text/generation
payload does not reappear as hidden personal data.

### QA-082 Course date shift

Restore while shifting course dates.

**PASS:** slot `starttime` follows the Moodle course-date offset and lab/batch
mappings remain valid.

---

## 10. Privacy API — P0

Exercise export and deletion for each role below on disposable QA data:

- participant with appointment;
- queue-only participant;
- selected mentor;
- original group applicant/representative;
- personal meeting-resource owner;
- batch creator;
- teacher recorded as `lab_reopens.allowedby`.

**PASS:** exported data contains the expected Lab Defence records; deletion removes
or recanonicalises only what policy specifies; group representative
recanonicalisation stays within the same logical `slot + group`; deleting a
personal resource owner removes provenance but does not silently rewrite an
already materialized slot URL snapshot; deleting `allowedby` identity does not
accidentally revoke the student's functional reopen.

---

## 11. Calendar, messages, cron/tasks — P0

### QA-100 Calendar lifecycle

Book, reschedule, transfer mentor, cancel/promote queue, and grade/no-show while
calendar integration is enabled.

**PASS:** participant/trainer events correspond to the final authoritative
booking and no stale duplicate event remains.

### QA-101 Reminder/cron

Set a short QA reminder offset and run scheduled tasks/cron on the test site.

**PASS:** reminder goes to the intended participant/mentor once; link/location
matches the materialized slot snapshot; unrelated users do not receive it.

---

## 12. UX/load pass for the intended scale — P1 before rollout

Prepare approximately 300–500 QA students, 10–20 trainers, and 3000–10000
materialized slots if the test infrastructure can support it.

Check:

- Week view with 5+ parallel lanes at the same time;
- Day × trainers with 10+ trainers;
- Agenda pagination and trainer filtering;
- student booking on desktop and a narrow/mobile viewport;
- coordinator evaluation stream;
- mass schedule creation and bulk actions;
- DB slow-query log and PHP memory/response time.

**PASS target:** no unbounded semester query, no participant/privacy leak, no UI
that becomes operationally unusable under parallel load. Record actual timings;
do not invent a performance SLA after the run.

---

## 13. Release gate

Production rollout is allowed only when all P0 cases above pass on the target
production branch/environment and there are no unresolved data-integrity,
authorisation, privacy, Gradebook, backup/restore, or concurrency defects.

Before production also run the official Moodle AMD/Grunt build and the project's
Moodle Plugin CI/coding-standard pipeline on the exact deployment tree.

A failed P0 case means **NO-GO** until fixed and re-tested. A P1 UX issue may be
accepted only with an explicit owner/workaround and no integrity/privacy impact.


### QA-071 Meeting-place policy: Classroom / KonturTalk only

1. Open **Meeting places and links** in a fresh Lab Defence activity.
2. Confirm the type selector contains only **Аудитория** and **КонтурТолк**.
3. Create an auditorium resource; verify a room label is required and no URL is stored.
4. Create a KonturTalk resource; verify an HTTPS URL is required and the slot snapshot label is `КонтурТолк`.
5. Submit a crafted AJAX resource payload with `provider=zoom` or `provider=custom`; it must be rejected.
6. Upgrade a database containing a legacy enabled Teams/Zoom resource; verify the row is preserved but becomes disabled/non-default and existing slot snapshots are unchanged.
7. Restore an older activity backup containing an unsupported Lab Defence-scoped resource; verify its provenance row restores disabled and cannot be selected for new slots.

**PASS:** only Classroom/KonturTalk can be used for new reusable meeting resources; legacy history is retained without becoming selectable.
