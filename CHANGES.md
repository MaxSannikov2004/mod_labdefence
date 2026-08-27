# Lab Defence R23.8.17 No Notifications Cleanup — 2026082604

- Removes all outbound e-mail and Moodle-message delivery from `mod_labdefence`.
- Removes registration confirmations, cancellation/reschedule notices, student reminders, teacher digests and manual reminder actions.
- Removes notification/message-provider admin settings and per-activity teacher e-mail controls.
- Keeps the scheduled task only for housekeeping of deleted/suspended users and stale queue rows.
- Removes reminder-only endpoint/form/event files and the outbound-message documentation.
- Keeps legacy database columns (`emailteachers`, `notificationtime`) for backup/restore compatibility, but normalizes them to zero during upgrade.
- Changes `db/messages.php` to an explicit empty provider set so Moodle removes providers from previous releases during component upgrade.
- Removes reminder lead-time controls from Builder and legacy slot add/edit forms.
- Simplifies registration status UI by removing reminder-selection checkboxes and bulk reminder controls.
- Renames CSS design-token variables from inherited `--org-*` names to `--labdefence-*` and removes legacy my.itmo wording from stylesheet comments.
- Retains in-page Moodle success/error notices; these are UI feedback, not outbound notifications.

## 2026082603 — R23.8.16 schedule cleanup

- Removed duplicate top-level titles from Week, Day, Agenda and Builder schedule views.
- Renamed inherited global constants to `LABDEFENCE_*` so the standalone module can coexist with the original Organizer.
- No database schema changes.

# Lab Defence 1.0-beta2 / R23.8.15 standalone split — 2026082602

- Split the fork into the independent Moodle component `mod_labdefence` with top-level plugin directory `labdefence`.
- Renamed the runtime database family to `labdefence*`, capabilities to `mod/labdefence:*`, callbacks/functions to `labdefence_*`, PHP namespaces to `mod_labdefence`, and AMD/template/config identities accordingly.
- Renamed backup/restore classes, language files, test generator identity and plugin-owned URLs so the package can coexist with the original `mod_organizer`.
- Existing `organizer*` tables are deliberately untouched; this build is a fresh standalone component rather than an in-place migration of the pre-split fork.

## R23.8.14 — Lab Defence modernization.1

- Renamed the public Moodle activity to **Lab Defence / Защиты лабораторных** while intentionally preserving the internal `mod_labdefence` component for safe in-place upgrades.
- Added Moodle 5.2 activity-chooser summary/tip strings and modern activity-purpose metadata; Moodle 5.1+ receives Administration as the primary purpose and Assessment as the secondary purpose.
- Extended declared branch compatibility from Moodle 4.4 through Moodle 5.2; the package remains beta until runtime staging gates are completed on the target site.
- Removed hard-coded ITMO/Alfa sender defaults. Empty sender settings now really fall back to Moodle support/noreply behaviour as documented.
- Replaced remaining runtime `print_error()` calls with `moodle_exception` in appointment/slot entry points.
- Replaced deprecated `core/modal_factory` usage with direct modal classes available across the declared Moodle range.
- Added the matching `2026082601` no-schema upgrade savepoint.

## R23.8.13 — Builder batch lifecycle fix.3

- Removed unconditional QuickForm client validation from legacy `userslotsmin` / `userslotsmax`; these fields are now validated only when classic Lab Defence mode is active.
- Existing Lab Defence activities render those legacy limits as hidden compatibility values, preventing the fields from flashing during page load.
- Lab Defence create/update paths normalise the unused legacy limits to integer zero so stale/raw values cannot block or corrupt persistence.
- Added the matching `2026082405` no-schema upgrade savepoint.

## R23.8.13 — Builder batch lifecycle fix.2

- Fixed Lab Defence activity edits being blocked by legacy `userslotsmin` / `userslotsmax` QuickForm validation.
- Fixed AJAX grading of a logical group defence so attendance, grade and feedback are saved for every physical group appointment and projected to every member's Gradebook row.
- Fixed Due-date default activation and Lab Defence group-mode form JavaScript checks.
- Added a matching `2026082404` upgrade savepoint and regression coverage.

## R23.8.13 — Builder batch lifecycle fix

- Fixed phantom Monday rule and subsequent batch replay.
- Default current eligible trainer selection.
- Added Create schedule shortcut on Defences.

# R23.8.11 Diagnostics / Load Fixture

- Added `cli/r23_healthcheck.php`, a read-only runtime doctor for Lab Defence data integrity, Gradebook mapping, trainer lanes, duplicate active bookings and optional deep overlap/grade projection checks.
- Added `cli/r23_benchmark.php`, a repeatable DB read benchmark for student bookings, student week slots, teacher day defences, coordinator schedule range, teacher digest and lab summaries.
- Extended `cli/r23_scenario.php` with a guarded `load` profile: 10 trainers and 1000 students by default, configurable up to 50 trainers / 5000 students, five weekdays of 15-minute per-teacher lanes and distributed bookings.
- Fixed the scenario verifier to enforce the current rule correctly: one active appointment per subject **per laboratory**, rather than incorrectly rejecting legitimate active bookings for different labs.

# Lab Defence Lab Defence R23.8.10 Planner Canvas — 2026082303

- Removes the enhanced Builder right rail and gives the Planner full width; teacher selection is moved above the grid.
- Keeps drag resize on the grid, makes handles larger, and changes editable draft availability from blue to violet.
- Replaces popover sliders with keyboard-editable start/end time fields and adds duration/gap/capacity inputs plus a derived slot count.
- Prevents 15-minute existing-slot labels from overlapping by rendering short existing availability as compact grey strips; selected teachers filter the overlay.
- Moves meeting/advanced settings and Preview/Create below the Planner and explicitly fixes button styling under Moodle themes.
- Preserves the R23.8.9 notification/reminder/digest layer and all preview/create backend semantics.
- Package remains `MATURITY_BETA` until Moodle 4.4/4.5 runtime, cron/message delivery, PHPUnit/Behat and official AMD build gates are green.

# Lab Defence Lab Defence R23.8.9 Planner + Notifications — 2026082302

- Replaces the centred exact-time Moodle modal with an anchored interval editor next to the selected Planner block; exact start/end use 5-minute range sliders and selected blocks also expose direct top/bottom resize handles.
- Hardens the Builder properties rail against QuickForm/Bootstrap overflow: bounded sticky desktop rail, one-column duration/gap/capacity controls, width containment and mobile fall-through.
- Hides the redundant “Where does the defence take place?” stage when Lab Defence has no real meeting-resource choice; hidden compatibility values preserve the existing preview/create payload.
- Adds Lab Defence student lifecycle notifications for booking, reschedule and cancellation plus the existing per-slot reminder lead time, with laboratory, recipient-local date/time, teacher and meeting/location context.
- Adds one teacher-local daily Lab Defence digest containing only real appointments; per-booking teacher mail is suppressed for Lab Defence to avoid high-volume notification spam.
- Adds admin switches for Lab Defence student reminders, teacher digest and digest hour; Moodle popup/e-mail providers are enabled by default and remain subject to Moodle message-output configuration/preferences.
- Keeps the R23.8.8 grade-item mapping fix and the rest of the Planner/student/teacher refactor unchanged.
- Package remains `MATURITY_BETA` until Moodle 4.4/4.5 runtime, cron/message delivery, PHPUnit/Behat and official AMD build gates are green.

# Lab Defence Lab Defence R23.8.8 Planner Refactor — 2026082301

- Introduces an explicit One day / Repeat weekly scheduling model and a large hourly Planner with exact-time modal selection.
- Shows previously-created teacher slots on the same Planner while preserving the authoritative preview/create backend and concrete teacher lanes.
- Fixes mobile student day navigation across empty dates and week boundaries; keeps reregister targets visible when the selected lab already has a booking.
- Strengthens the canonical Teacher Defences screen with Today / Ungraded / Graded summary metrics.
- Removes the VSh CK ITMO logo from application UI while retaining its assets for future email branding.
- Adds Moodle grade-item mapping support for persisted Lab Defence itemnumbers to prevent standard activity form failures such as `Unknown itemnumber mapping for 1 in mod_labdefence`.
- Keeps Preview/Create outside collapsed advanced settings and improves meeting-resource URL/room input ergonomics.
- Standardizes Lab Defence date/time presentation around `DD.MM.YYYY` and en-dash time intervals.
- Package remains `MATURITY_BETA` until Moodle 4.4/4.5 runtime, PHPUnit/Behat and official AMD build gates are green.

# Lab Defence Lab Defence R23.8.6 guided Builder + branding — 2026082206

- Reworks the Visual Schedule Builder around an explicit guided flow: period → weekly template → teachers/slot → meeting place → preview/create.
- Adds a prominent period stage above the workspace with local `DD.MM.YYYY` dates, embedded calendar buttons, 1/4/8/16-week presets and an explicit inclusive-range explanation.
- Defaults new Builder sessions to the next complete Monday–Sunday week and aligns the initial weekly template to Monday.
- Explains directly above the visual grid that it is a one-week template repeated only inside the selected period; removes the competing classic-fields toggle from the enhanced UI while preserving the complete non-JS fallback.
- Compacts the teacher/slot rail, keeps required sections expanded, groups duration/gap/capacity, hides Moodle required markers that looked like errors before submit, and surfaces the selected teacher count.
- Moves preview/create into a dedicated final step and renders an at-a-glance preview metric card for created slots, duplicates, conflicts and blocked candidates.
- Adds the supplied VSH CK ITMO logo as `pix/vshck_itmo.svg` plus a raster PNG asset for future email compatibility and uses it in the Builder header.
- Keeps the existing authoritative preview proof/hash, locking, concrete-teacher lanes and schedule creation backend unchanged.
- Package remains `MATURITY_BETA` until Moodle 4.4/4.5 runtime and official AMD build gates are green.

# R23.8.4 UX consolidation — 2026082204

- Student active-lab availability now remains visible and routes eligible slots to reregister.
- Color-coded lab states, compact empty week, icon mini-calendar and denser mobile table.
- Defences filters expanded; grading action moved into the Grade column.
- Builder localized period dates and calendar picker enhancement with normalized backend dates.

# Lab Defence Lab Defence R23.8.2 direct booking.1 — 2026082202

- Makes new Lab Defence booking direct-only: students select one concrete visible teacher; the “any free teacher” path is disabled for Lab Defence while the compatibility endpoint remains server-safe.
- Disables creation of new Lab Defence queue intents at UI and server boundaries and normalizes the legacy activity queue switch to off on upgrade; historical queue rows are preserved so old data is not silently deleted.
- Replaces the student red “Conflict” state with an informational booked-time state such as `Вы записаны: ЛР1`, and makes available-place counts use green success treatment.
- Keeps the lab-first eligibility contract but compacts the lab selector and gives the wide availability table its own white surface so Moodle theme decoration does not show through the schedule.
- Completes RU operational table headings (`Время`, `Преподаватель`, `Студент / группа`, `ЛР`, `Оценка`, `Место / встреча`) and adds colour-coded lab/status chips.
- Makes persisted KonturTalk snapshots clickable as `КонтурТолк ↗` in Teacher Console, Day × Teachers and coordinator Defences; pre-booking student availability still does not expose protected meeting URLs.
- Keeps ordinary teachers lane-scoped by default and adds compact `Мои / Все` quick filters only where the user has the capability to view all trainer lanes.
- Updates lifecycle regression coverage to assert that Lab Defence cannot create new queue rows; historical queue-promotion compatibility remains covered.
- Database upgrade savepoint is `2026082202`; no queue/history rows are deleted. Package remains `MATURITY_BETA` until the Moodle 4.4/4.5 runtime gates and official AMD build are green.

# Lab Defence Lab Defence R23.8.1 UI/UX polish.1 — 2026082201

- Makes coordinator Week/Day/Agenda/Builder use the full Moodle content width and keeps the 7-day Week visible at normal desktop widths.
- Removes desktop scrollbar controls from Lab Defence primary/secondary tabs; mobile retains visually hidden horizontal scrolling when required.
- Replaces legacy purple period navigation with scoped my.itmo blue controls and shows Russian schedule dates as `DD.MM.YYYY`.
- Changes Week wording to `Свободных слотов: N` and derives the value from remaining aggregate capacity (`capacity - occupied`).
- Compacts Day × Teachers cells by removing repeated teacher names, shrinking occupied/free cards and preserving sticky time/trainer headers.
- Introduces a shared Moodle Core grading modal used by Teacher Console and Day × Teachers; grading remains on the existing `mod_labdefence_grade_appointment` AJAX/Gradebook pipeline.
- Compacts Teacher Console cards and keeps report status/grade read-only when Assignment linkage is enabled.
- Fixes the lifecycle PHPUnit fixtures so queue/reregister tests do not accidentally fail on the unrelated global `forcedeadline` setting; lane-specific queue fixtures now include the concrete teacher.
- No database schema changes in this revision. The package remains `MATURITY_BETA` until the external Moodle 4.4/4.5 runtime gates are green.

# Lab Defence Lab Defence R23.8 production hardening.1 — 2026082101

- Replaces the temporary Lab Defence-wide single-active-intent rule with the product policy: one active appointment/queue intent per laboratory plus cross-lab time-overlap protection.
- Makes student reregister explicit-source (`sourceappointmentid`) so moving one laboratory cannot mutate another active defence.
- Keeps queue V1 lane-specific: new Lab Defence queue entries require a concrete teacher and a genuinely full selected lane; successful booking clears only the queue for the same laboratory.
- Adds authoritative student eligibility/read models, multiple current-defence cards, a 42-day bounded browser, desktop week slot-table and mobile/list representation.
- Replaces the primary coordinator legacy Defences body with a paginated operational defence/queue/grade list and gives Week/Day/Builder wide workspaces.
- Enforces Visual Schedule Builder preview-before-create with a short-lived server-side preview proof/hash and authoritative re-preview under the schedule lock.
- Adds optional Assignment linkage/readiness (`submitted`/`graded`) without duplicating Assignment report grades into Lab Defence, including upgrade and backup/restore CM remapping.
- Improves Teacher Defence Console date navigation, group logical-card presentation, ambiguous pooled-trainer handling and read-only Assignment status/grade.
- Expands RU/EN Lab Defence terminology/status strings and keeps all new visual styling isolated under the Lab Defence namespace.
- Package remains `MATURITY_BETA` until the mandatory Moodle 4.4/4.5 runtime, PHPUnit/Behat, backup/restore and official `grunt amd` release gates are executed on staging.

# Lab Defence Lab Defence R23.7 my.itmo reviewmerge.1 — 2026082003

- Reconstructed the release as an additive merge over the reviewed R23.6 invariants instead of deploying the regressed review2 tree unchanged.
- Restored shared `constants.php`, the unified Lab Defence booking-policy path, and trainer selection for queued intents.
- Added role-specific Lab Defence presentation: student lab-first Agenda, teacher defence console, coordinator utilization Week/Day/Agenda navigation.
- Added authoritative server-side “any free teacher” booking for a selected time interval with fallback to another still-free materialized lane.
- Applied the supplied my.itmo content visual language and component references under the isolated `.labdefence-labdefence` namespace; Moodle remains the application shell.
- Added supplied ITMO-style icon assets under `pix/itmo/` for Lab Defence presentation.
- Meeting resources are restricted to Classroom (`physical/room`) and KonturTalk (`online/konturtalk`); KonturTalk URLs must match the configurable approved host list.
- Direct manual online URLs are rejected in Lab Defence schedule generation; online defences use a KonturTalk resource, while rooms remain supported.
- Unsupported legacy meeting-resource rows are preserved/disabled and surfaced diagnostically; existing slot snapshots are not rewritten.
- Added/retained the combined regression contracts for shared tab constants and Lab Defence active-intent booking policy.
- Final QA moved the appointment-comment helper into `locallib.php`, so the new server-side any-trainer AJAX path does not depend on loading `view_action.php`.
- Disabled supported Classroom/KonturTalk resources can be reopened in the management UI and re-enabled; scheduling still rejects disabled resources.
- AMD build files for new/changed modules are source-synchronized in this environment; run the official Moodle `grunt amd` pipeline before a formal production release.

# 2026-08-20 — v4.4.2+grid-mentoring.29-group-owned-booking.22+labdefence-r23.6-ux1-review2-konturtalk

- Narrows reusable Lab Defence meeting places to exactly two product kinds: **Classroom** (`physical/room`) and **KonturTalk** (`online/konturtalk`).
- Replaces the previous Type + Provider matrix with one two-option selector; classroom requires a room label, KonturTalk requires an HTTPS meeting URL.
- Server-side service rejects crafted Teams/Zoom/Google Meet/custom/hybrid resources; current API/selectors return only the two supported canonical kinds.
- Upgrade `2026082002` disables unsupported legacy reusable resources and clears their default flag without deleting provenance rows or changing immutable snapshots already copied into slots.
- Restore of older backups preserves unsupported resource rows as disabled provenance only.
- Adds regression coverage for unsupported provider rejection, classroom stale-URL clearing, upgrade/restore policy, and the two-option UI contract.

# 2026-08-19 — v4.4.2+grid-mentoring.29-group-owned-booking.22+labdefence-r23.6-ux1-review1

- Review hardening for the R23.6 UX/QA build. Initializes student parallel-summary counters and keeps the aggregated Grid deterministic under developer debugging.
- Makes the R23 2026081801/2026081802 foreign-key upgrade paths recovery-safe by preflighting the matching XMLDB index before `add_key()`.
- Makes Agenda bulk preview/commit POST-only in addition to sesskey protection and aligns schedule navigation links with the exact target capabilities.
- Fixes the Visual Schedule Builder legacy-control toggle so wall-clock ranges outside the visual grid are submitted through the complete server-side fallback instead of being truncated by the fixed grid.
- Fixes the exposed `labdefencemaxactive > 1` ambiguity: R23 v1 now enforces the specification-safe single active defence intent until a UI exists to choose which active booking is being rescheduled. Upgrade 2026081909 normalizes temporary higher values to 1.
- Strengthens the source-integrity QA manifest to cover the complete packaged plugin tree rather than a selected subset.
- Keeps `MATURITY_BETA`: Moodle 4.4/4.5 runtime acceptance is still required for Gradebook locking, concurrency, backup/restore, AJAX and Privacy API behavior.

# 2026-08-19 — v4.4.2+grid-mentoring.29-group-owned-booking.22+labdefence-r23.3-review2

- Fixes all P0/P1 findings from Lab Defence R23 review1: AJAX grading resolves the Lab Defence explicitly, evaluation is trainer-lane scoped, group grading is one atomic submit, unsafe Lab Defence mode transitions are blocked, lab-definition management is coordinator-only by default, Gradebook update failures abort activity edits, restore applies the course date offset to slot start times, schedule preview includes other-Lab Defence calendar collisions, recurrence span is capped at 730 days, and unbooked students do not receive meeting URLs.
- Declares explicit Moodle 4.4–4.5 support and keeps `MATURITY_BETA` until real runtime acceptance is complete.
- Resolves the review's open Privacy API `applicantid` policy: when a group initiator is erased, only the affected logical booking rows (same slot + group) are recanonicalized to one surviving participant; unrelated historical bookings are not rewritten. After erasure `applicantid` is a functional representative, not the historical initiator.
- Adds R23.3 acceptance cases to `tests/INTEGRATION_TEST_MATRIX.md`.
- No new table/field schema in this review hardening revision; upgrade savepoint is `2026081901`.

## v4.4.2+grid-mentoring.28-current-week-default.21-staging

- Grid views now open the user's current week by default when `weekstart` is not present in the URL.
- Explicit `weekstart` values from week navigation, redirects and shared links are still respected and normalized to the user timezone.
- Empty current weeks are kept as navigable weeks instead of silently jumping to the first historical week with slots.
- No database schema changes. Existing slots, appointments, queues and calendar events are not modified by this update.


## v4.4.2+grid-mentoring.27-slot-import-entrypoint.20-staging

- Fixed direct CSV import entry point by defining Lab Defence tab constants locally when not loaded through view.php.
- No database schema changes. Existing slots, appointments, queues and calendar events are not modified by this update.

# v4.4.2+grid-mentoring.25-reschedule-transfer-ui.18-staging

- Added native slot time shift flow (`slot_reschedule.php`) so an occupied consultation can be moved slightly without deleting and recreating appointments. Existing appointments, groups, selected mentors, comments and calendar events are preserved/rebuilt.
- Added a clock action next to slot edit/delete/print for staff with `mod/labdefence:editslots`.
- Exposed transfer UI from occupied grid modal: staff can open the native assignment view directly from an occupied group/participant slot.
- In registration status actions, booked rows now show “Transfer” and are not disabled merely because the user/group already reached the booking cap; selecting another slot moves the existing booking.
- No database schema changes. Existing slots and appointments are not migrated or recreated.

## v4.4.2+grid-mentoring.24-transfer-curator-default.17-staging - 2026-07-02

- Staff Assignment flow now moves an already booked participant or existing-course Moodle group to the selected target slot instead of failing on the activity booking cap. The move uses the same logical user/group booking lock and deterministic slot locks as registration/reregistration, preserves the group representative (`applicantid`) and refreshes participant, mentor and old-slot calendar events.
- Fixed group assignment member resolution to use `labdefence_get_active_group_register_members()`, matching the registration path.
- Assignment buttons stay available for already booked users/groups when a free target slot exists, so teachers can natively transfer a booking from one slot to another.
- Curators who are explicitly assigned as slot trainers open the appointments Grid filtered to their own slots by default. Privileged users can still choose “All mentors” from the mentor filter. Curator identity is derived from `labdefence_slot_trainer` / legacy `teacherid`, not Moodle group membership, so a person can be a listener in one Moodle group and a curator in another context.
- No database schema changes.

## v4.4.2+grid-mentoring.23-group-mail-registeronly.16-staging - 2026-07-02

- Fix group registration confirmations when Lab Defence notification mode is set to "register-only": additional booked group participants now pass the register-only filter and receive the same direct student e-mail template as the initiating participant.
- No database schema changes.

# 2026-07-02 — v4.4.2+grid-mentoring.22-group-notifications.15-staging

- Sent direct registration-confirmation e-mails to every persisted participant of an existing-course group, not only to the initiating student. The group notification no longer depends on the recipient enabling a Moodle message e-mail processor.
- Built team name and member lists from `labdefence_slot_appointments` and added them to student and mentor group-registration messages. Custom registration templates can use `{{group_name}}` and `{{group_members}}`.
- Changed Grid capacity and participant summaries for existing-course groups to use one logical booking scope per Moodle group. A three-member booking now displays `1/1` and `МЕГЭ1107 (…members…) → mentor`, rather than `3/1` and repeated group labels.

## 2026-07-02 — v4.4.2+grid-mentoring.21-group-member-resolution.14-staging

- Resolves existing-course-group members through the same per-user Moodle `is_enrolled()` and `has_capability()` checks used by the request action.
- Prevents a free group slot from being rejected when the compound `get_enrolled_users(... capability, groupid ...)` query disagrees with a successful `require_capability()` check for the initiator.
- Uses the same resolver for group register, queue, reregister and reminder-recipient paths; inactive, deleted or genuinely unauthorized users remain excluded.

## 2026-07-02 — v4.4.2+grid-mentoring.20-write-diagnostics.13-staging

- Replaced the misleading generic "This timeslot is already taken" fallback for failed Grid/table registration with write-boundary reason codes.
- Distinguishes a genuinely full slot from an empty eligible group, another group occupying the slot, activity booking cap, daily cap, a full selected mentor and mentor-validation failures.
- Preserves established booking/queue return semantics; no existing queue or promotion API caller is changed.




## 2026-07-02 — v4.4.2+grid-mentoring.19-group-access.12-staging

- Unified Grid/table availability checks for existing-course-group Lab Defence activities with the authoritative `labdefence_get_unique_activity_group()` resolver used by register, queue and reregister. A user who is in exactly one group of the activity grouping is no longer rendered as unavailable merely because of the legacy `groups_get_user_groups()` map shape.
- This prevents a free group slot (`0/1`) from being presented as busy solely because of the stale read-side grouping check.

# 2026-06-27 — v4.4.2+grid-mentoring.18-group-slot-integrity.11-staging

- Enforces the existing-course-group rule at the register and reregister write boundaries: one Moodle group owns one slot regardless of participant capacity. A competing group follows the configured queue policy instead of bypassing the full slot through direct POST.
- Rebuilds every participant calendar event for a group after committed group registration, group re-registration and synchronized membership addition, so all participants see the same persisted appointment roster.
- Adds upgrade `2026062710` to repair r10-era group participant events that may have retained an insertion-time attendee list.
- Adds release documentation for outbound Lab Defence message types, recipients, dispatch channels and template families.

# 2026-06-27 — v4.4.2+grid-mentoring.13-integrity.6-staging

- Repairs upgrade deduplication so every duplicate pair in a slot is inspected before unique indexes are added, with a post-cleanup preflight guard.
- Uses Moodle Lock API locks for the logical activity/user or activity/group subject in addition to deterministic slot-row locks, closing inter-slot booking, reregister, queue-promotion and representative races.
- Shares one effective multi-mentor capacity rule between the Grid and server-side booking/reregister checks.
- Normalizes repeated trainer IDs before slot inserts and creates the slot, trainer rows and related events atomically.

# 2026-06-27 — v4.4.2+grid-mentoring.12-integrity.5-staging

- Serializes bookings at the authoritative `labdefence_slots` row and adds unique participant/trainer constraints.
- Makes existing-course-group booking and reregister operations transactional.
- Restricts group changes to the recorded applicant/representative and rejects ambiguous grouping membership.
- Formats outbound appointment messages in the recipient’s Moodle timezone with forced/site fallback.
- Adds upgrade-time duplicate consolidation before unique indexes are created.

## 2026-06-27 — v4.4.2+grid-mentoring.11-security.4-staging

- Preserved and revalidated `teacherapplicantid` for reregistration, including participant and selected-mentor calendar events and reregister notifications.
- Added terminal handling for rejected queue entries: remove the logical queue entry, notify the initiator, and advance through rejected FIFO heads within a bounded promotion loop.
- Restricted manual reminder recipient selections to the server-calculated set of active participants who have not reached the required number of bookings.

4.4.2+grid-mentoring.10-security.3-staging (2026-06-27)
---------------------------------------------------------

* Keep a waiting-list row until a promotion creates an appointment; selected-mentor conflicts now remain queued without a duplicate queue row or a lost FIFO position.
* Refresh external selected-mentor calendar events when synchronized group membership changes, and remove the event only after its last group appointment is gone.
* Restrict queue and unqueue notifications to the selected mentor; old shared/legacy queue records keep the historical slot-trainer notification behavior.
* Treat an empty reminder recipient list as the server-computed reminder target set rather than all enrolled participants.
* Mark this build as `MATURITY_BETA` pending Moodle integration, cron, calendar and browser-test validation.

4.4.2+grid-mentoring.9-security.2 (2026-06-27)
------------------------------------------------

* Require `mod/labdefence:sendreminders` on the reminder endpoint and revalidate reminder targets against current enrollment, course and module grouping.
* Preserve the selected mentor through every waiting-list promotion path.
* Scope mentor calendar participant lists to the selected mentor; participant events display the selected mentor instead of all slot trainers.
* Bind participant comment edits to the owning `labdefence_slots.labdefenceid` row and current appointment holder.
* Set `registrationtime` for bookings with selected mentors so daily booking limits include them.

4.4.2+grid-mentoring.8-hotfix (2026-03-16)
-----------------------------------------

* Registration confirmations for students and mentors are now sent as direct e-mails without Moodle's default footer.
* Added configurable sender name and sender e-mail for registration confirmations.
* Normalised meeting URLs in e-mails and slot links to avoid broken double-protocol links.

## v4.4.2+grid-mentoring.6-hotfix (2026031207)
- In student grid, automatically preselect the participant's mentor when it can be determined unambiguously.
- Apply the same mentor preselection to the top mentor filter and to booking modal options for matching slots.


## v4.4.2+grid-mentoring.5-hotfix (2026031206)
- Keep explicitly assigned mentor slots visible in student grid even when group-based mentor restriction is enabled.
- Apply group-based mentor restriction only to generic slots without assigned trainers during register/queue actions.
- Merge allowed mentors with scheduled slot trainers in the student mentor list so future weeks do not disappear for real students.
CHANGELOG
=========

4.4.2 (2024-07-11)
------------------
* [FEATURE] New setting: Limit the daily possible bookings for participants
* [UPDATE]  New labdefence icon for Moodle 4.4 (once again)
* [FIXED]   Enable assignment of expired slots
* [FIXED]   Synchonize moodle group member changes in labdefence slots

4.4.1 (2024-05-23)
------------------
* [FIXED]   Fix labdefence cron job (digest, teacherid)
* [FIXED]   Fix registration view bug when no students in course or groups in groupings

4.4.0 (2024-04-15)
------------------
* [UPDATE]  New moodle 4.4 plugin icon
* [FIXED]   Remove console debug messages
* [FIXED]   Fix calendar block (three month view deprecated)
* Moodle 4.4 compatible version

4.3.1 (2024-02-23)
------------------
* [FEATURE] Allow deleting of appointments in registration view for holders of the new right deleteappointments
* [FIXED]   Fixed deleting of appointments error
* [FIXED]   Email message: fix typo with empty comments
* [FIXED]   Appointments view: No action button for grading if grading is not active
* [FIXED]   Show participants with bookings in reg view regardless of access restrictions
* [FIXED]   Moodle 4 third navigation select field instead of tab row
* [FIXED]   Take restricted access into account also on appointmentstatus bar in reg view and dont count empty groups

4.3.0 (2024-02-08)
------------------
* [FIXED]   Student view: Fix "Show all participants" option, remove the broken "Show only my slots"-filter option
* [FIXED]   Registration view: Do not list groups which have no members
* [FIXED]   Do not send group messages to group trainers
* [FIXED]   Fix dynamic property warnings in php 8.2
* [FIXED]   Admin setting "hide identity" fixed
* [FIXED]   Registration view: Do not check disabled checkboxes when "Checking all"
* [FIXED]   After grading: return to calling page
* [FEATURE] Make all icons font-awesome 4.7
* [FEATURE] New Admin setting: Content width optionally in Moodle 4.x style (=smaller)
* [FEATURE] Bulk-actions: Start-buttons not enabled unless there is at least one checked checkbox
* [FEATURE] Improve design of Grading slots-panel
* [FEATURE] Registration view: Add the possibility to send reminders to a manually selected list of users
* [FEATURE] Registration view: Disable send reminders- and assign-buttons if there is no free place or the booking's maximum is reached
* [FEATURE] Registration view: If labdefence instance is in moodle group-mode a group selector can be used to filter the participants list
* [FEATURE] Registration view: Only participants who's access is not restricted by trainer defined instance restrictions are listed.
* Moodle 4.3 compatible version

4.2.3 (2023-11-17)
------------------
* [FIXED] #7721: error message when deleting enrollments
* [FIXED] #7746: don't allow not-students to be graded (in group mode)
* [FIXED] #7745: don't show suspended users in registration view
* [FIXED] #7778: include statement does not work using Bulk user actions - delete
* [FEATURE] #7744: new admin setting: don't show participant's ID in slot list

4.2.2 (2023-09-22)
------------------
* [FIXED] #7670: course fullname instead of the shortname in PAGE heading
* [FIXED] #7697: print single slot: error message when special userprofile fields are filled
* [FIXED] #7705: incorrect success message when creating just one slot
* [FEATURE] #7701: No calendar events for empty slots-option only editable when creating an labdefence instance
* [FEATURE] #7706: managers should not have leadslots permission by default

4.2.1 (2023-08-10)
------------------
* [FIXED] #7660: fix typo in observer.php

4.2.0 (2023-05-31)
------------------
* [FIXED] #7444: remove double module description
* [FIXED] #7518: fix grading error with postgres
* [FIXED] #7519: fix mktime php 8.1 error
* [FIXED] #7520: introduce new moodle 4.x compatible icons
* [FIXED] #7522: fix evaluation form group mode error message
* [FIXED] #7637: fix calendar bug
* Moodle 4.2 compatible version

3.11.7 (2023-03-16)
------------------
* [FEATURE] #7506: Make minimum and maximum of bookable slots per instance always changeable

3.11.6 (2023-03-10)
------------------
* [FIXED] #7485: Github #112 - registration view does not work when there are no participants

3.11.5 (2023-02-10)
------------------
* [FIXED] #7431: sort participants by lastname, firstname in grading form
* [FIXED] #7449: wrong forecast if dateto time is less than datefrom time in adding slots form
* [FIXED] #7462: no loading add slots page anymore after pressing enter in search field of slot overview
* [FIXED] #7464: dont loose slot options user preferences when changing to registration overview page
* [FEATURE] #7446: multiple slots registrations per user/group in one single labdefence instance
* [FEATURE] #7458: better grouping of slot overview options
* [FEATURE] #7459: deleting an appointment
* [FEATURE] #7460: in-app notifications in Moodle style

3.11.4 (2022-10-31)
------------------
* [FIXED] #6383: slot edit leads to shortened location string
* [FIXED] #6954: cancelled slot grading not removable
* [FIXED] #7181: calendar export shows no labdefence entries
* [FIXED] #7215: debug messages when clicking the gear icon of a slot
* [FIXED] #7219: slot creation: make the time input field a select field
* [FIXED] #7232: slot creation: warning message when using a gap
* [FEATURE] #7233: backup/copy: copy slots as well
* [FIXED] #7248: slot edit form: label "Relative appointment reminder" is shown two times
* [FIXED] #7249: slot view: Display/hide slot options settings are not saved
* [FIXED] #7278: show completion status in view.php
* [FIXED] #7380: slot edit form: cancel button does not work if there is a location entry

3.11.3 (2022-04-25)
------------------
* [FEATURE]  Provide activity dates for display in course overview

3.11.2 (2022-01-04)
------------------
* [BUG]  #6506 - fix participation when unenrolled from course - github issue #59

3.11.1 (2022-01-03)
-------------------
* [FIXED] #6968 - fix db discrepancies caused by wrong upgrade.php - github issue #98

3.11.0 (2021-06-23)
-------------------
* Moodle 3.11 compatible version

3.10.1 (2021-04-14)
------------------
* [FIXED] #6848: github #90 - fix request uri too long when creating/editing many slots
* [FIXED] #6849: github #84 - fix usage of undefined function fullusername
* [FEATURE] #6882: github #96 - use message API to send messages (Philipp Hager)

3.10.0 (2020-12-01)
------------------
* Moodle 3.10 compatible version

3.9.1 (2020-10-02)
------------------
* [FIXED] #6760: fix confusing slots filtering options
* [FIXED] #6762: Temporary hotfix for slow calendar events fetching

3.9.0 (2020-08-25)
------------------
* Moodle 3.9 compatible version


3.8.3 (2020-07-22)
------------------
* [FEATURE] #6067: github #43 Data leak with feature "Print slot user fields" part two

3.8.2 (2020-05-12)
------------------

* [FIXED] #6627 - show only relevant calendar entries for slots and appointments

3.8.1 (2020-02-17)
------------------

* [FEATURE] #6109: github #44 Multi language processing of custom user profile fields is missing
* [FEATURE] #6067: github #43 Data leak with feature "Print slot user fields"

3.8.0 (2020-02-05)
------------------

* Moodle 3.8.0 compatible version
* [FIXED] #6382: Undefined variable: regslotx in view_lib.php on line 2459
* [FIXED] #6423: Remove header in csv export file
* [FIXED] #6489: Student can see identity field
* [FIXED] #6499: Fix slot ID error when fetching trainers
* [FIXED] #6502: Readme.md wrong_URL
* [FIXED] #6373: Make all events labdefence events

3.7.2 (2020-01-28)
------------------

* [FIXED] #6490: Warning when student registers for slot
* [FIXED] #6488: Notice: Undefined variable: regslotx in view_lib.php on line 2459
* [FIXED] #6486: Fatal regression: Impossible to ungregister from slot with version v3.7.1

3.7.1 (2019-10-30)
------------------

* [FIXED] #6366: Fatal error when creating an labdefence instance with groups and a student in multiple groups
* [FEATURE] #6083: Print slots infos: Print participants slot comments as well

3.7.0 (2019-08-05)
------------------

* [FIXED] #6232: Debug message when booking slot that has no trainer
* [FIXED] #6216: Calendar view: when labdefence instance option "No calendar events for empty slots" is deactivated
and a student books a slot, the calendar message changes the language
* [FIXED] #6186: Debug message registration view when first column not unique id
* [FIXED] #6211: SLOTS PRINT Print Preview: Cell-lines not visible anymore, table does not scroll to the right i
content is overflowing, table does not use the full width that is usable
* [FIXED] #6210: Add slots: The "Required" icon at the trainer option should be removed
* [FIXED] #6191: Adding/Editing a new labdefence instance: new groupmodes are not selectable
* [FIXED] #6190: Disarranged appointment view
* [FIXED] #6189: "Add new slot" button does not work anymore
* [FEATURE] #6112: Registration view: Changes to the infobox
* [FEATURE] #6111: Student view: Changes to the infobox
* [FEATURE] #6110: Appointments view: Changes to the infobox
* [FIXED] #6174: [github #55/pull request #56] PHP warning when running cronjob
* [FIXED] #6157: Creation of past time slots not possible because of newly programmed consideration of the
booking deadline
* [FIXED] #6172: Reregister is not possible anymore
* [FIXED] #6156: Debug message undefined mail variable
* [FIXED] #6158: Edit a single slot: changes are not saved
* [FEATURE] #6152: Instance settings: Selectfield "grouping" does not appear when choosing labdefence groupmode
"use existing groups"
* [FEATURE] #5937: Privacy API - implement deletion
* [FEATURE] #6137: Change settings: "Hide calendar" default, move grade section over the Print slot user fields section
* [FEATURE] #3779: Move student view to the third place in the tab row
* [FIXED] #6127: a teacher's  userpreference "show my slots only" hides all slots in a different labdefence instance
where the same user is student.
* [FEATURE] #5784: Make registration view sortable by time/date
* [FEATURE] #6107: LOCATION: Edit a slot - location field not mandatory any more and an input field if suggestion list
is empty


3.6.2 (2019-05-14)
------------------

* [HOTFIX] #6114: After reregistration the trainers of the newly booked slot are wrongly added to the slot booked before
* [HOTFIX] #6106: Re-assign student to other slot not possible

3.6.2 (2019-05-14)
------------------

* [HOTFIX] #6114: After reregistration the trainers of the newly booked slot are wrongly added to the slot booked before
* [HOTFIX] #6106: Re-assign student to other slot not possible

3.6.1 (2019-03-29)
------------------

* [FIXED] #6064: Error when choosing groupmode "use existing course groups" for an labdefence instance
* [FIXED] #6063: Function "labdefence_fetch_user_group" not found
* [FIXED] #6066: Trainer is able to assign more than one slot to specific student
* [PULL REQUEST] github #49: fix tablename in labdefence_send_message_from_trainer()

3.6.0 (2019-02-08)
------------------

* [FIXED] #5899: Lab Defence debug message if group is missing
* [FIXED] #5749: Waiting list entries does not move up when the slot's participants maximum is increased
* [FIXED] #5886: slots_print.php: Columns Email and Participants not sortable for the moment
* [FIXED] #5878: Double scrollbar in print preview table
* [FIXED] #5869: Too many calendar events for bookings when moodle group is involved
* [FIXED] #5830: cronjob throws error when global search is activated
* [FIXED] #5727: Only instance calendar events as course level events, deploy filters on event name
* [FEATURE] #5756: Privacy API: Implement new provider (mandatory)
* Moodle 3.6.1 compatible version

3.5.6 (2019-05-14)
------------------

* [HOTFIX] #6114: After reregistration the trainers of the newly booked slot are wrongly added to the slot booked before
* [HOTFIX] #6106: Re-assign student to other slot not possible

3.5.5 (2019-03-27)
------------------

* [FIXED] #6066: Trainer is able to assign more than one slot to specific student
* [PULL REQUEST] github #49: fix tablename in labdefence_send_message_from_trainer()
* [FIXED] #6064: Error when choosing groupmode "use existing course groups" for an labdefence instance
* [FIXED] #6063: Function "labdefence_fetch_user_group" not found
* [FIXED] #5869: Too many calendar events for bookings when moodle group is involved
* [FIXED] #5878: Double scrollbar in print preview table
* [FIXED] #5886: slots_print.php: Columns Email and Participants not sortable for the moment.
* [FIXED] #5749: Waiting list entries does not move up when the slot's participants maximum is increased
* [FIXED] #5899: Lab Defence debug message if group is missing

3.5.2 (2018-09-26)
------------------

* [FIXED] #5732: Creating a new slot or register for a new slot with new groupmode ends up with an error

3.5.1 (2018-09-05)
------------------

* [FIXED] #5721: Slot-creation: Error with daylight saving time

3.5.0 (2018-08-10)
------------------

* [FIXED] #5569: Wrong deadline and missing singleslotprintfields when importing labdefence instance backup
* [FIXED] #5561: Restore and update collision checking
* [FIXED] #5567: Groupmember enrollment message for teacher does not contain the correct groupname
* [FIXED] #5562: Clicking link of labdefence system message leads to an error & Rewrite function
labdefence_get_eventaction_student
* [FIXED] #5565: lang strings teacherid and teacherid_help missing in en
* [FIXED] #5564: Event of deleted slot remains in student calendar AND event name improvements for students
appointment events
* [FIXED] #5558: slot evaluation - form elements in disorder
* [FIXED] #5554: Debug Messages because of missing lang-strings
* [FIXED] #5506: Add new slots: Change to-date time from 00:00:00 to 23:59:59
* [FIXED] #5496: Counting the slots to be created does not work after adding additional empty slots
* [FEATURE] #3260: Rebuild slot overview - helpicons in column headers
* [FEATURE] #5383: Implement Privacy API (without deletion of data)
* [FEATURE] #5118: Remove german langstring-File from master
* [PULL REQUEST] Merge pull request #40 from edaktik
* [FEATURE] #3777: Redesign table - tooltipps replace legend, filter slots, sort only sortable fields
* [FEATURE] edaktik#3269 Adding past slots now possible

3.4.24 (2018-04-26)
------------------

* [FIXED] #5418: Error when writing groupmode in course_modules after an labdefence instance was restored

3.4.2 (2018-02-12)
------------------

* [FIXED] #5173: Decription text not processed by filters

3.4.1 (2018-01-29)
------------------

* Moodle 3.4.1 compatible version
* [FIXED] #4518: Values overwritten in gradebook of type scala are not shown in labdefence
* [FIXED] #4919: Overwritten grading value of 0 points is not shown in labdefence
* [FIXED] #5177: Error message in grouptool when importing new participant manually
* [FIXED] #5231: Getting wrong user group when messaging in group mode
* [FEATURE] #4899: Display forecast of the number of slots to be created in slots add page
* [FEATURE] #3811: Rewrite YUI to JQuery/Javascript
* [FEATURE] #3778: Students identity information (ID-number or email) not visible for other students
* [FEATURE] #3883 Hide slots from students

3.4.0 (2017-11-29)
------------------

* Moodle 3.4 compatible version
* [FIXED] #4971: When sending notification mails triggered by slot assignment placeholders are not replaced by value
* [FIXED] #4967: When sending notification emails triggered by changed slot data not all placeholders are replaced
* [FIXED] #4923: Adding a slot - weekday names only in english
* [FIXED] #4928: Warning when loading slot overview page with calendar
* [FIXED] #4922: Lab Defence: lang strings are rendered twice in pages slots_add and slots_edit
* [FIXED] #4674: Dashboard error in group mode
* [FEATURE] #3883 Hide slots from students

3.3.1 (2017-08-09)
------------------

* [FIXED] #4649: DB-Error after group applies for a slot

3.3.0 (2017-07-19)
------------------

* Moodle 3.3 compatible version
* [FEATURE] #4500 Replace modulename_print_overview()-notifications by calendar entries with action events
* [FEATURE] #3112 Better recognizable icons (svg)
* [FIXED] #4481 Error message when selecting no action option on slot overview page
* [FEATURE] #3780 Participantslist in slot overview table newly formatted
* [FIXED] #3318 Message provider names now according to the moodle standards
* [FEATURE] #3259 Module description in moodle layout
* [FEATURE] #3257 Add a slot: only one page
* [FIXED] #4405 Location gets lost when creating a slot


3.2.1 (2017-03-28)
------------------

* [FIXED] #4350 Messages sent to group members although group mode is not activated
* [FIXED] #4367 Page "Registration status" in goupmode lacks groups without registration


3.2.0 (2017-01-31)
------------------

* Moodle 3.2 compatible version
* [FEATURE] #3595 Enable Global Search for labdefence
* [CHANGE] #3675 Replace cron job with Task API
* [CHANGE] #3889 Use message class for message object instead of stdClass
* [CHANGE] #3890 Add course-ID to message objects


3.1.5 (2016-11-15)
------------------

* [FIXED] #3826 Slots without registration can not be printed


3.1.4 (2016-10-21)
------------------

* [FIXED] #3771 Expired labdefence can not be graded and slots can not be printed


3.1.3 (2016-09-09)
------------------

* [FIXED] #3754 PostgreSQL database error on tab registration status


3.1.2 (2016-08-30)
------------------

* [FIXED] #3691 Fails on new installation


3.1.0 (2016-07-21)
------------------

* Moodle 3.1 compatible version
* [FEATURE] #3556 Enhanced legend
* [FEATURE] #3254 After creating a new labdefence the user will be sent to the "Add a new
  slot" page immediately
* [FEATURE] #3114 Action-buttons in up-to-date moodle style
* [FEATURE] #3118 Improve wording of email messages (location)
* [FEATURE] #3132 Show participants in the waiting list of a slot to teachers
* [FEATURE] #2788 Capability for the responsibility for time slots
* [FEATURE] #3128 Add student to slot manually
* [FIXED] #3602 CSS
* [FIXED] #3349 Reminder e-mail not sent to group
* [FIXED] #3333 Wrong person cited in email on assignment of a slot
* [FIXED] #3286 Import of gradings
* [FIXED] #3325 Assignment of group slot by teacher
* [FIXED] #3311 Teachers can not be set to unvisible after application time expired
* [FIXED] #3313 Slots with duration > 36000 seconds (9h10m) are not possible
* [FIXED] #3322 Time specification in PDF


3.0.0 (2016-04-18)
------------------

* Moodle 3.0 compatible version
* [FEATURE] #3135 Make grading suppressible
* [FEATURE] #2778 New visibility statuses of slots for students
* [FEATURE] #2678 Create a waiting list for time slots that are fully booked
* [FIXED] #3116 Group appointments mode without grouping possible
* [FIXED] #3234 Students get notified constantly after the slot appointment is over, delete waiting
  queue entries when instance not queueable anymore


2.9 (2016-01-28)
----------------

* Moodle 2.9 compatible version


2.8 (2015-07-17)
----------------

* Moodle 2.8 compatible version


2.7 (2015-01-21)
----------------

* Moodle 2.7 compatible version


2.6 (2014-03-31)
----------------

* First release for Moodle 2.6


## 2026-06-27 — v4.4.2+grid-mentoring.9-security.1

- Bound all mutable slot and appointment actions to `labdefence_slots.labdefenceid`.
- Converted slot assignment to POST + `require_sesskey()` and scoped assignment targets to the current course/grouping.
- Centralized server-side mentor validation, made group restriction fail closed, and delivered calendar events only to the selected mentor.
- Preserved a selected mentor when an appointment enters the queue.


## 2026-06-27 — v4.4.2+grid-mentoring.14-integrity.7-staging

- Preserved the original `applicantid` when an existing Moodle group is promoted from `labdefence_slot_queues` into `labdefence_slot_appointments`.
- Enforced `userslotsdailymax` at the write boundary under the activity user/group lock; queue promotion now remains queued until the daily window permits a booking.
- Unified multi-mentor capacity as `max(maxparticipants, assigned trainers)` across booking, Grid, classic summaries and free-place calculations; mentor availability is distributed without lowering configured capacity.
- Promoted FIFO entries after trainer additions increase effective capacity.
- Made historical group-representative normalisation transactional, logged its row count, and reran it safely in upgrade `2026062706` for sites already on r6.


## 2026-06-27 — v4.4.2+grid-mentoring.16-calendar-lifecycle.9-staging

- Canonicalized selected-mentor calendar ownership to one event per `(slotid, groupid, teacherapplicantid)` scope; duplicate appointment-owned events are removed and non-anchor rows are cleared.
- Added explicit calendar lifecycle transitions when a selected mentor changes between external and persistent `labdefence_slot_trainer` status. Existing bookings retain one live event and stale duplicate anchors are removed.
- Changed trainer removal to rehome its current slot event to a retained selected-mentor appointment when bookings still select that trainer. Existing bookings remain visible; future eligibility follows the current persistent-trainer and group-restriction resolver policy.
- Rebuilt generic post-unregistration refresh by persistent trainer plus external selected-mentor scope, rather than by appointment row, preventing duplicate events after group member removal.
- Added upgrade `2026062708` to reconcile existing selected-mentor calendar scopes created by r8.


## 2026-06-27 — v4.4.2+grid-mentoring.15-calendar-privacy.8-staging

- Rebuilt selected-mentor and persistent-trainer calendar participant lists exclusively from `labdefence_slot_appointments`; Moodle group membership now supplies only the group name, never the attendee list.
- Prevented trainer mass-edit from turning another mentor’s booked group into the new trainer’s appointment event. New persistent trainers receive an empty slot event until appointment rows explicitly select them.
- Refreshed selected-mentor group events after the complete group register/reregister transaction commits, so the event reflects all booked appointment rows.
- Group-member synchronization now verifies active enrolment and `mod/labdefence:register` in the module context before inserting an appointment.
- Documented representative policy precisely: existing appointment rows have precedence; if none exist, the earliest queue row supplies the immutable representative.


## 2026-06-29 — v4.4.2+grid-mentoring.17-calendar-concurrency.10-staging

- Serialized mentor-calendar lifecycle operations with Moodle Lock API resources for the mentor and for every selected-mentor `(labdefenceid, slotid, groupid, trainerid)` scope. The locks are acquired before appointment/anchor reads and held through calendar DML and anchor updates, preventing concurrent refreshes from creating duplicate events.
- Routed persistent trainer refreshes through the same mentor lifecycle lock and made external-to-persistent transitions avoid non-reentrant nested locks.
- Persisted `groupid` before creating a participant calendar event, so new existing-course-group events carry the correct Moodle group id, group name and appointment-row participant scope from their first render.
- Added upgrade `2026062709` to reconcile selected-mentor anchors under the new locks and repair existing group participant events created with the r9 temporary `groupid = 0` path.
- Refreshed remaining participant events after an unregistration so their attendee list and group metadata remain aligned with `labdefence_slot_appointments`.

## v4.4.2+grid-mentoring.26-slot-csv-import.19-staging (2026062718)

- Added teacher/admin CSV slot import from the Lab Defence appointments view.
- Import accepts one row per slot with `mentor_email,date,start,end` and optional `meeting_url`, `title`, `maxparticipants`, `visible`, `comments`.
- Russian headers such as `почта мудл`, `дата`, `начало`, `конец`, `линк` are accepted.
- Import validates mentor existence and `mod/labdefence:leadslots`, previews rows by default, skips duplicate slots for the same mentor/time, and creates trainer calendar events through the normal Lab Defence slot model.
- No database schema migration.

## v4.4.2+grid-mentoring.29-group-owned-booking.22-staging (2026062721)

- Changed existing-course-group booking ownership from immutable creator-only to Moodle-group ownership.
- Any active enrolled member of the same Moodle group with registration rights may now register, re-register, unqueue, unregister, and edit comments for the group booking/queue.
- Existing `applicantid` rows are preserved as audit/notification representatives, so no database migration is required.


### 2026082203 — R23.8.3 Defences hub
- Made Defences the operational teacher/coordinator hub with inline grading modal.
- Scoped ordinary teachers to their own lane and today's defences by default.
- Normalized student availability weeks to Monday–Sunday and added a marker mini-calendar.
- Simplified Lab Defence navigation and removed grading actions from schedule planning views.
- Standardized date/time ranges on the en dash.

### 2026082205 — R23.8.5 teacher policy / mobile day / Builder consolidation

- Added an activity-level Lab Defence teacher policy: any available teacher or strict Moodle-group teachers only.
- Enforced the group teacher policy in both availability read models and booking/reregister write paths.
- Added explicit mobile previous/next-day navigation and normalized student list-row sizing/typography.
- Removed the legacy pooled-teacher mode from the normal Lab Defence Builder and reject crafted pooled payloads server-side.
- Reworked the Builder properties rail toward a vertical inspector and grouped meeting settings more clearly.
- Renamed the Lab Defence resource area to “Места проведения” and clarified classroom/KonturTalk resource semantics.
- Added three regression tests; packaged PHPUnit method count is now 42.
- Added a documented plan for a future co-installable `mod_labdefence` component split while preserving the current `mod_labdefence` upgrade path.

### 2026082402 — R23.8.12 logical laboratory report levels

- Added multiple linked Assignment reports/levels behind one logical Lab Defence laboratory and one Gradebook item.
- Student booking remains lab-only: the highest eligible report level is detected automatically from submitted/graded Assignment state.
- Captured the detected report level on appointments/queues and preserved it across re-registration and group membership synchronization.
- Added the captured level, report status/grade and a direct Moodle Assignment grader hyperlink to teacher/coordinator grading modals.
- Kept booking history stable when a higher report becomes eligible later; the modal shows the newer available level separately.
- Extended backup/restore, privacy export, CLI preflight/health checks and regression tests for report variants.
- Preserved legacy zero/single-Assignment laboratory behaviour without forcing existing courses into variant mode.


### 2026082703 — R23.9.1 schedule clarity and pre-pilot load gate

- Merged contiguous existing trainer slots in the visual Builder into one readable range with trainer/date/count/location details.
- Added early visual overlap warnings when a selected trainer already has Lab Defence slots in the draft interval; server Preview remains authoritative.
- Added privacy-safe trainer calendar-busy overlays in Builder without exposing Moodle calendar event titles.
- Reworked the trainer schedule view around a full Monday–Sunday navigator with per-day counts and a native date picker while keeping the operational day-by-trainer table.
- Unified laboratory-work and meeting-place administration styling, actions, icons and button colours and removed duplicate explanatory headings.
- Added a read-only authenticated k6 harness for staging HTTP concurrency on top of the existing load fixture and DB benchmark.
