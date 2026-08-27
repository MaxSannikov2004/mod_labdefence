# Integrity regression matrix (Moodle 4.4–5.2)

> **R23.9+ standalone note:** numbered cases below that explicitly exercise the old waiting queue,
> `labdefencemode`, `userslotsmin/userslotsmax`, or legacy-to-Lab-Defence mode transitions are retained
> only as historical migration context. They are **not runtime acceptance cases for build 2026082703**,
> because those schema/features are removed. Use the R23.9/R23.9.1 gate at the end of this file for
> final standalone acceptance.

Run this matrix against a copy of production data after upgrading from a version below `2026062704`.

1. Send two concurrent POST registrations for the last free `labdefence_slots` row; exactly one appointment must exist.
2. Register an existing Moodle group, inject a failure during the second participant event creation, and confirm the delegated transaction leaves no group appointment rows.
3. With one group representative already recorded in `applicantid`, verify another active member of the same Moodle group can register, cancel, unqueue, reregister and update comments; a user outside the group is refused.
4. Add a user to two groups in the activity grouping and verify all participant actions are refused.
5. Queue a student, remove the selected mentor’s eligibility, release capacity, and verify the terminal head is removed and the next valid entry is promoted.
6. Set recipient profile timezone, forced timezone and site timezone in turn; verify appointment messages show the recipient-effective timezone.
7. Upgrade from pre-2026062700 data containing duplicate appointment, queue and trainer rows; verify oldest rows remain and new unique indexes exist.

## r6 cross-slot and upgrade regressions

8. Upgrade a copy containing **two different** duplicate `(slotid, userid)` pairs in one slot and two duplicate `(slotid, trainerid)` pairs in the same slot. Verify every pair is consolidated before the unique indexes are created; repeat with a deliberately unresolvable duplicate and confirm the upgrade stops before any index DDL.
9. Configure a slot with two assigned trainers and `maxparticipants = 1`. Register one participant to mentor A and one to mentor B. Both registrations must succeed; a third booking must queue or fail according to slot policy.
10. Submit two concurrent reregister requests for one participant from slot X to target slots A and B. Verify the requests serialize and the participant has exactly one active appointment in the labdefence afterwards.
11. Put one participant in two slot queues with `userslotsmax = 1`, then release capacity in both slots concurrently. Verify one booking succeeds, the other queue row is removed, and the participant has one appointment only.
12. Let two different members of one existing-course Moodle group concurrently make their first booking into different slots. Verify exactly one immutable `applicantid` is used for all resulting group appointment/queue rows, exactly one logical group booking survives the limit policy, and both active group members may manage the surviving group booking afterwards.
13. Post a duplicated trainer ID through both new-slot creation and bulk trainer editing. Verify no unique-index exception occurs, there is one trainer row per slot/trainer, and a forced calendar-event failure rolls back the related slot/trainer changes.

## r7 representative, daily-limit and effective-capacity regressions

14. Queue an existing Moodle group with member A as the initiator and member B present in the same group. Promote the queue from cron and from an unregister path. Verify every resulting `labdefence_slot_appointments.applicantid` remains A for audit/notifications, and both A and B can cancel/comment/reregister while a non-member receives `grouprepresentativeonly`.
15. Set `userslotsdailymax = 1`, submit two concurrent valid registrations for one user into different slots, and verify exactly one appointment is created. Repeat with two queue promotions: the first booking succeeds and the other entry remains FIFO head with state `stillqueued` until the rolling 24-hour limit expires.
16. Verify the write boundary, classic table and Grid agree on the daily policy: direct registration is refused at the cap, a full-slot queue request may remain queued, and reregister replaces existing appointment rows without consuming an additional daily place.
17. Verify effective multi-mentor capacity and mentor distribution for `(maxparticipants, trainers) = (1, 2), (5, 2), (1, 3)`. The total number of appointments must not exceed `max(maxparticipants, trainers)`; each mentor becomes unavailable only after `ceil(effective capacity / trainers)` selected appointments, and Grid/table/free-place summaries match the write boundary.
18. Bulk-add a trainer to a full slot with a queue. Verify the old and new effective capacities are compared after the trainer rows commit and eligible FIFO entries are promoted. Repeat with a raw maxparticipants increase and a trainer addition in the same bulk edit.
19. Upgrade r6 data with mixed historical `applicantid` values for one activity/group. Inject a failure during the normalisation transaction and verify rollback leaves all rows unchanged; rerun successfully and verify the upgrade log reports the number of normalised rows.


## r8 calendar privacy and synchronized-group regressions

20. Create an existing-course-group appointment for mentor A in a multi-mentor slot. Add persistent trainer B through bulk edit. Verify B receives an empty slot event and never an appointment event or participant list for the group that selected A.
21. With a group appointment for mentor A, remove or suspend one booked group member without changing Moodle group membership. Refresh the selected-mentor and persistent-trainer events. Verify the removed account is absent from every event participant list; the remaining list exactly matches `labdefence_slot_appointments` filtered by `slotid`, `groupid` and `teacherapplicantid`.
22. Create a group queue with A as representative and B as another group member, then promote and reregister the group. Verify the selected mentor’s event is refreshed after commit and lists all, and only, current appointment rows; `applicantid` remains A.
23. Add a user to a synchronised existing-course Moodle group while the user is suspended, unenrolled, or lacks `mod/labdefence:register`. Verify no appointment and no personal/trainer event is created. Restore active enrolment and capability, repeat, and verify exactly one appointment is created.

Representative-policy note: for historical data and runtime lookup, an existing appointment has precedence over queue rows. When no appointment exists, the smallest queue-row id is used. This is intentionally deterministic and is not claimed to be a cross-table chronological order.

## r9 selected-mentor calendar lifecycle regressions

24. In an existing-course-group slot with persistent trainer A, book group G selecting A, then remove A through bulk trainer edit while keeping the appointment rows. Verify A retains exactly one current appointment event, `teacherapplicanteventid` is anchored on one appointment row, and A is no longer selectable for new bookings.
25. Create a group booking with external selected mentor A, then add A as a persistent trainer. Verify exactly one trainer-owned event remains, every affected `teacherapplicanteventid` is NULL, and subsequent add/remove/suspend refreshes that one event without duplicate or stale attendees.
26. Create a three-member group booking with external selected mentor A. Remove a non-anchor member, then repeat through suspended-user cron cleanup. Verify there is exactly one event for `(slotid, groupid, A)`, only one remaining appointment row stores its event id, and the attendee list equals the remaining appointment rows.
27. Upgrade copied r8 data containing two appointment-owned selected-mentor events for one `(slotid, groupid, teacherapplicantid)` scope plus an external event for a mentor who is now persistent. Verify upgrade `2026062708` leaves one canonical event per external scope, clears all non-anchor `teacherapplicanteventid` values, and removes appointment-owned anchors for the persistent trainer.

## r10 calendar-concurrency and group-participant-event regressions

28. Create an external selected-mentor group scope with no existing anchor. Run two `group_member_added` observers concurrently for that scope, then repeat with two concurrent cancellations. Verify exactly one event exists for `(labdefenceid, slotid, groupid, teacherapplicantid)`, exactly one remaining appointment holds `teacherapplicanteventid`, and the attendee list equals the current appointment rows.
29. While a group synchronization refresh is running, add or remove the same mentor as a persistent slot trainer. Verify mentor lifecycle locking leaves exactly one canonical event owner: persistent `labdefence_slot_trainer.eventid` when the trainer row exists, otherwise one external appointment anchor per group scope.
30. Register and synchronize an existing-course Moodle group. Verify every participant event is created with the persisted `groupid`, displays the correct group name, and its participant list is restricted to current `labdefence_slot_appointments` rows in that group. Remove a participant and verify all remaining participant events are refreshed without the removed account.
31. Upgrade an r9-like fixture containing group appointment events stored with calendar `groupid = 0` and duplicate external mentor anchors. Verify upgrade `2026062709` rewrites each participant event with the persisted group id/name and reconciles every selected-mentor scope without dangling non-anchor `teacherapplicanteventid` values.

## r11 existing-course-group write-boundary and participant-event regressions

32. In `Use existing course groups` mode, book group G1 into a slot with `maxparticipants > 1`. Submit a valid direct register POST and a reregister request for group G2. Verify neither creates an appointment in the occupied slot; when waiting queues are enabled G2 receives exactly one FIFO queue scope and is promoted only after G1 leaves.
33. Register a three-member existing Moodle group, then group-reregister it and add a fourth eligible member through `group_member_added`. After each committed mutation, verify every participant event for `(slotid, groupid)` lists exactly the persisted `labdefence_slot_appointments` users and the same group name. Repeat after a member removal.
34. Upgrade an r10-like copy in which group participant events contain only the insertion-time prefix of participants. Verify upgrade `2026062710` rebuilds every `(labdefenceid, slotid, groupid)` participant-event scope from current appointment rows, without changing appointment, queue or mentor-anchor data.

### r12 regression — existing-course group availability

1. Create a course module in **Separate groups** mode and select a grouping containing exactly one Moodle group for the test student.
2. Set Lab Defence group appointments to **Use existing course groups** and create a future, empty `0/1` slot.
3. Open the Grid as the student. The slot must be offered as **Free** with an enabled **Register** action, not as **Busy**.
4. Repeat with zero matching groups and with two matching groups: registration must be unavailable in both cases.


### r14 regression — existing-course group member resolution

35. In a course where a student can open Lab Defence and passes `mod/labdefence:register` in the module context, place that student and a second active Student in exactly one Moodle group of the activity grouping. Create an empty future `0/1` group slot. Verify direct registration creates appointment rows for both members; repeat for queue and reregister. Confirm suspended, unenrolled, deleted or capability-denied group members remain excluded.
36. On the same fixture, compare the Grid/POST action result with `labdefence_get_active_group_register_members()`: the initiating user who has passed `require_capability('mod/labdefence:register', $context)` must not be excluded solely by the group-member lookup.


### r15 group notification and Grid aggregation regressions

37. Register a three-member existing-course Moodle group with valid e-mail addresses. Verify direct registration confirmation e-mails are delivered to the initiator and to each other persisted appointment participant, without relying on individual Moodle message-output preferences. Verify the selected mentor receives one direct mentor notification.
38. In the same group booking, verify the default student and mentor e-mails show the persisted group name and exactly the current `labdefence_slot_appointments` member list. Cancel or remove one participant, then repeat a notification-triggering action and verify the removed participant is absent from the rendered list.
39. Open student and mentor Grid views for a three-member existing-course group booking. Verify capacity is displayed as `1/1`, not `3/1`, and the mentor modal shows one group entry with the group name, member names and selected mentor rather than repeating the group once per appointment row.

### r17 transfer and curator-default regressions

40. As a teacher with `mod/labdefence:assignslots`, open Registration status for a booked existing-course Moodle group, choose Assign slot, and assign the group to a different free slot. Verify all group appointment rows move atomically, the original `applicantid` is preserved, old slot calendar events are refreshed/removed, new participant and selected-mentor events contain the moved group only, and the old slot queue is promoted if configured.
41. Repeat the staff-side transfer for a single participant with `userslotsmax = 1`. Verify the booking cap does not disable the assignment button for the already-booked participant, the participant ends with exactly one appointment, and queues in the old slot are handled after the move.
42. Give one user Student membership in Moodle group A and make the same user a slot trainer for slots used by group B. Open the appointments Grid as that user. Verify the initial view is filtered to their trainer slots, not all slots, while the user remains a normal appointment participant when group A is booked.

## R23 Lab Defence Mode — mandatory regression matrix

Run the following in addition to the historical integrity matrix. Critical cases must be smoke-tested on every Moodle branch used by the deployment; the current declared plugin range is 4.4 through 5.2.

### A. Database / upgrade

43. Upgrade an r22 production-like copy. Existing Lab Defence rows remain `labdefencemode = 0`; historical appointment/queue rows remain valid with `labitemid = NULL`.
44. Create a Lab Defence Lab Defence and multiple lab items. Verify unique stable `itemnumber` values start above legacy item 0; rename/reorder/disable never reassign an itemnumber.
45. A used lab item cannot be hard-deleted. Lowering `grademax` below an existing raw grade is rejected.

### B. Gradebook routing

46. Configure LR1 max 3 and LR2 max 5. Grade one student 2/3 and 4/5 and verify two independent gradebook items/values.
47. Change only LR1 and verify LR2 is untouched. Reject a grade above that lab's max and preserve fractional values such as 3.5/4.
48. Lock the LR grade item and save an evaluation. Verify a visible error and no silent local/gradebook divergence.
49. Run full Lab Defence regrade and verify gradebook is cleared/rebuilt from authoritative latest graded appointments.
50. Reset/delete the activity and verify every lab itemnumber is reset/deleted through the Gradebook API rather than only item 0.

### C. Booking / queue / active policy

51. Direct POST register/queue without `labitemid`, with a lab from another Lab Defence, or with a disabled lab is rejected in Lab Defence Mode.
52. Register LR3 and verify `appointment.labitemid`; queue LR4 and verify queue promotion preserves LR4.
53. With max-active 1, two concurrent registrations to different slots/labs serialize to exactly one logical active booking/queue.
54. After LR1 is evaluated/no-show processed, historical appointments do not block booking LR2. Legacy `userslotsmax` does not override the Lab Defence active policy; `userslotsdailymax` still applies when configured.
55. A successfully graded lab is unavailable until an explicit staff reopen. A no-show without grade may be booked again.

### D. Move / group integrity

56. Student reregister and staff transfer preserve the persisted lab identity and ignore an attempted `labitemid` change in the HTTP request.
57. Existing Moodle group booking/queue rows all carry the same labitemid; queue promotion and group-member synchronization preserve it.
58. Inject mixed labitemid values into one logical group booking. Transfer/reregister must fail with an integrity error instead of selecting MIN/MAX/arbitrary lab identity.
59. Individual member grades of one group defence route to the same lab grade item for each participant.

### E. Backup / restore / privacy

60. Backup without userinfo preserves lab definitions; backup with userinfo preserves appointment/queue lab identity through restore mappings.
61. Verify custom r22 fields hardened in R23 (`bookinglock`, mentor/applicant event fields, registration time, teacher applicant queue field, labdefence custom settings) survive backup/restore.
62. Verify group queue restore maps the Moodle `group` mapping correctly and post-restore lab grade item definitions exist with the restored itemnumbers.
63. Privacy export includes lab name/shortname for appointment/queue data; `get_users_in_context()` uses `labdefence_slot_appointments` and completes without SQL error.

## R23 Schedule / Parallel UX suites (K–S)

### K. Schedule Builder generation

64. One weekday rule, then multiple weekday rules, create the expected materialized slots; `duration + gap` advances correctly to the local end time.
65. `pertrainer` with three trainers creates three slot rows per time position; `pooled` creates one slot with three trainer rows.
66. Exact duplicates are skipped, same-trainer overlaps block commit, and different trainers at the same time are allowed.
67. Re-submit the same request token and verify no duplicate slots/batch; enforce the hard candidate limit.

### L. DST / timezone

68. Generate weekly Europe/Amsterdam 16:00 slots across both DST transitions and verify every occurrence remains 16:00 local time.
69. Repeat in a non-DST timezone; verify user display timezone and the batch timezone snapshot.
70. Verify period-end inclusion follows the documented local-date rule without fixed `+86400` recurrence arithmetic.

### M. Meeting resources / URL privacy

71. A teacher can create/edit their own user resource but another ordinary teacher cannot; coordinator visibility/editing of shared course/activity resources follows capabilities.
72. Per-trainer default resources auto-fill generated slots. Editing the reusable resource later does not mutate historical slot `location/locationlink` snapshots.
73. Explicit apply-to-free-future updates only selected safe slots. Student pre-booking Grid/response contains no other slot's private meeting URL; a booked student receives their slot URL through the normal lifecycle.
74. Privacy export includes user-scoped resources from system context. Deleting a personal resource clears only slot provenance and preserves the immutable slot snapshot.

### N. Parallel Week view

75. Render one slot, three mixed free/busy parallel slots independently, and more than four parallel slots as a neutral free/busy summary instead of one whole-cell status color.
76. Student Grid aggregates parallel availability, distinguishes the student's own booking, and does not expose other students' names.

### O. Day × trainers

77. Parallel slots render in the correct trainer lanes; trainer defaults to their own lane while a coordinator can view all lanes.
78. Unassigned slots render in a common lane. Existing overlapping same-trainer slots remain visible together with an explicit warning.
79. Exercise a day with more than ten trainer lanes and verify horizontal navigation/scroll does not omit data.

### P. Safe bulk actions

80. Bulk-delete a mixed selection of free/occupied slots: only future free slots are removed; occupied/past slots are returned as skipped.
81. Bulk location/resource/visibility update mutates only selected future free slots and refreshes their empty-slot calendar snapshot.
82. Race a booking against bulk update/delete and verify the live recheck prevents destructive mutation of a newly occupied slot.

### Q. Performance / bounded data access

83. Verify Week loads only its requested range, Agenda is paginated, and a 10,000-slot semester does not produce a semester-sized Week response.
84. Profile trainer/appointment aggregation for the range and confirm no per-slot N+1 query pattern. Verify `(labdefenceid,starttime)` and trainer reverse indexes after upgrade.

### R. Evaluation stream

85. Save updates the local appointment and exactly the selected lab grade item; Gradebook error prevents false success and fractional grades round-trip.
86. `Save & next` selects the next unprocessed appointment in the same trainer lane and same local day, never jumping into a parallel trainer lane.
87. Exercise keyboard/double-submit paths for both page form and `mod_labdefence_grade_appointment`; exactly one evaluation result is persisted.

### S. R23 backup/privacy/audit

88. Lab Defence-scoped meeting resources, batches, slot resource/batch provenance and snapshots restore with valid mappings; snapshots remain usable if provenance mapping is absent.
89. Verify Privacy API discovery/export/deletion for user resources, batch creator references and lab reopens without orphaning slot rendering.
90. Verify one `slot_batch_created` event per committed batch, one `slots_bulk_updated` event per bulk action, and meeting-resource create/update/disable events with the expected module context/object id.

## R23 end-to-end Definition of Done scenarios

91. Semester generation: Tue/Thu 16:00–19:00, 15-minute slots, three trainers, 12 weeks, `pertrainer`, trainer defaults; preview count is correct, commit creates one batch, replay token creates nothing new.
92. Parallel display: six same-time slots (two booked/four free) show a neutral `6 parallel / 4 free / 2 busy` Week summary; Day view shows six correct lanes/cards; student sees aggregate availability without other-student names.
93. Stream grading: trainer evaluates LR2 at 16:00, `Save & next` updates LR2 gradebook item and opens 16:15 in the same lane only.
94. Safe bulk delete: from 50 selected slots (45 free/5 booked), exactly 45 are deleted and five booked slots remain unchanged.
95. Meeting resource snapshot: old slots keep URL A after reusable resource changes to B; explicit apply changes only the selected free-future subset to B.
96. DST: a weekly 16:00 schedule spanning a DST boundary remains 16:00 local before and after the transition.

## R23.3 review hardening acceptance

97. AJAX `mod_labdefence_grade_appointment` grades an appointment using only its supplied `cmid`; omit ordinary request-global `id/o` parameters and verify grading still resolves the correct Lab Defence.
98. Edit an individual (`groupmode=0`) Lab Defence Lab Defence and submit the form; validation must not fail because `$DB` was conditionally scoped.
99. With parallel trainers A/B, teacher A crafts AJAX and classic-form submissions for teacher B's explicit `teacherapplicantid` appointment; both are rejected. An editing teacher with `viewalltrainerlanes` may grade either lane.
100. In one slot containing persistent trainer rows plus appointment-level selected mentors, ordinary teachers see/mutate only their own eligible appointment rows; no slot-level permission leaks another mentor's row.
101. Grade five rows of one group in a single submit, force the fifth Gradebook update to fail/lock, and verify all five local appointment changes and Gradebook changes roll back together.
102. Ordinary teacher A cannot use `labreopen.php` for teacher B's defence by crafting subject/lab/slot parameters; coordinator access remains allowed.
103. Attempt to enable Lab Defence on a legacy Lab Defence that has any appointment or queue row, graded or not; form validation and direct `labdefence_update_instance()` both reject the transition.
104. After at least one lab definition exists, attempt to disable Lab Defence through the form and direct `labdefence_update_instance()`; both reject the mixed/zombie grading transition.
105. Ordinary non-editing teacher cannot manage lab definitions by default; editingteacher/manager with both `managelabitems` and `viewalltrainerlanes` can. Verify existing site role overrides separately after upgrade.
106. Lock/reject the Gradebook item while editing Lab Defence activity settings; the activity update aborts and does not report success.
107. Backup/restore a course with a changed course start date and verify every restored slot `starttime` follows the restore date offset while relative `availablefrom`/notification offsets remain unchanged.
108. Schedule preview ignores calendar events from the same Lab Defence but warns on overlapping events from another Lab Defence for the same trainer; requests spanning more than 730 days are rejected before materialization.
109. As an unbooked student, inspect classic HTML and Grid data attributes for a slot with a real meeting URL. The URL must be absent; after booking, the owning student may receive it. Authorized staff remain able to see it.
110. Privacy erasure of a group initiator while other group rows survive removes the erased user from `applicantid`, deterministically recanonicalizes the affected logical booking (same slot + group) to one surviving participant, and leaves register/cancel/reregister/promotion/notifications functional. Repeat with multi-user erasure, multiple historical bookings of the same group in one Lab Defence, and the same Moodle group used in two Lab Defence activities; unrelated bookings must keep their original applicantid.

## R23.5 additional hardening acceptance

111. Selected-mentor collision: trainer A has no persistent trainer row on an existing slot but owns an appointment via `teacherapplicantid`. Schedule Builder preview/commit for trainer A at an overlapping time must report/block the collision.
112. Internal batch collision: two rules in one request generate overlapping occurrences for the same trainer. Preview must classify the overlap before commit and commit must not materialize both rows.
113. Ordinary Lab Defence teacher opens Week, Day, Agenda and legacy Grid paths with pooled/persistent/selected-mentor data. Participant/queue rows from other mentor lanes must not be present in the server-rendered DTO/HTML.
114. Corrupt one logical group defence so physical rows have mixed `labitemid` or mentor scope. Grading and `labreopen.php` must fail with an integrity error before any row mutates.
115. Backup without userinfo must not serialize batch creator identity or privacy-sensitive generation JSON. Restore with userinfo must restore `labreopen` functional state even when the original `allowedby` user is not mapped, using `allowedby = NULL`.
116. Restore slot provenance where a slot references a creation batch restored later in the stream. Post-restore resolution must map `sourcebatchid` to the restored batch or clear only provenance without damaging the slot snapshot.
117. Privacy erasure of a staff member who only appears in `lab_reopens.allowedby` must clear the audit identity but preserve the student's/group's reopen permission. Erasing the reopen subject must remove that subject's reopen record.
118. Schedule Builder rejects nonexistent local wall-clock times at spring-forward DST and keeps valid recurring wall-clock times stable across both DST transitions.
119. Builder defaults participant visibility from the Lab Defence activity. Preview/commit preserve `Visible`, `Anonymous`, and `Only visible to slot members`; invalid crafted visibility is rejected server-side.
120. Agenda bulk `Visibility` action partitions the selection, changes only future free slots, rechecks occupancy under lock, and preserves occupied/past slot visibility.
121. Creation request with a `sourcebatchid` belonging to another Lab Defence is rejected. Replayed idempotency tokens remain scoped to the current Lab Defence.
122. Inspect new Grid modal HTML paths with trainer names, comments, participant text and transfer URLs containing markup-like characters. Rendering must be escaped through DOM text/attribute APIs and all new labels must come from Moodle language strings rather than hard-coded Russian text.
123. Race two meeting-resource mutations for the same resource (including a scope change and default toggle). Per-resource and scope locks must serialize the updates; at most one user-scope default remains for the owner/provider/type and no stale-scope authorization decision may win.
124. Legacy Gradebook guard: remove all legacy appointments/queues but retain a real itemnumber-0 grade/feedback, then attempt legacy -> Lab Defence. Both form validation and `labdefence_update_instance()` must reject the transition. Also force Gradebook definition update failure during an activity edit and verify the Lab Defence DB row rolls back with it.
125. R23 structural mutations are POST-only: direct GET requests to lab enable/disable/delete, meeting-resource disable, and lab reopen must not mutate state. Valid POST + sesskey succeeds; reopen requires the explicit confirmation submit.
126. Selected-mentor queue collision: trainer A appears only as `teacherapplicantid` in a queue row. Schedule Builder must treat the queued lane as busy for overlap prevention so later queue promotion cannot create a double assignment.
127. Fractional grading preserves supported precision: grade values such as `2.125` against `3.33333` validate and project to the intended lab item; values above the exact lab `grademax`, NaN/INF-style crafted input, or missing grade when attended are rejected server-side.
128. Activity deletion with creation batches containing `sourcebatchid` self-references succeeds on supported DB families: slot dependants are removed first, batch self-references are cleared, then batches/resources/labs/activity are removed without FK errors.
129. Legacy print/export sorting accepts only the established whitelisted columns and ASC/DESC. Injected/custom `orderby` fragments fall back to the default deterministic sort and never reach SQL concatenation verbatim.
130. Course reset with only `delete Lab Defence grades` selected clears Lab Defence appointment grade/feedback source data and reopen state as well as every lab Gradebook item, while preserving appointment/attendance history and leaving legacy Lab Defence local grading behaviour unchanged. A later full regrade must not resurrect the cleared lab grades.
131. Full Lab Defence reset removes materialized slots and their creation batches/request tokens (after clearing batch self-references), plus user reopen state and grades, while retaining laboratory definitions and reusable meeting-resource configuration for the activity.
132. Cross-workflow schedule serialization: while Visual Schedule Builder holds the Lab Defence schedule lock between authoritative preview and commit, concurrently submit legacy Add slots, Edit trainers/time, Reschedule, and CSV import for the same Lab Defence Lab Defence. Each classic mutation must wait/fail cleanly rather than interleave and create a same-trainer overlap.
133. Bulk booking race uses the booking engine row lock: pause a bulk free-slot update/delete after selection, concurrently register/queue a student into that exact slot, and verify whichever request obtains the slot-row lock first wins; the losing bulk operation must recheck occupancy and leave the newly occupied slot unchanged.

## R23.6 UX1 review1 acceptance

134. Student parallel Grid summary starts all `mine/free/busy` counters at zero. Render cells containing only free, only busy, only mine, and mixed parallel rows under developer debugging; no undefined-variable warning is emitted and every summary count is exact.
135. Upgrade recovery: simulate failure after each R23 foreign-key/index creation in upgrade 2026081801/2026081802 but before its savepoint, rerun the upgrade, and verify it does not attempt to recreate an already materialized matching key/index.
136. Agenda bulk mutations are POST-only: a GET carrying `sesskey`, `bulkstage=confirm`, selected slot ids and a valid action must not mutate anything; the equivalent POST still performs the normal preview/live-rechecked commit flow.
137. Visual Builder legacy fallback: enable JavaScript, switch to legacy controls, choose a wall-clock range outside the visual grid (for example 06:00–07:00 or 23:00–23:45), preview and commit, and verify those exact fallback times are materialized rather than truncated/emptied by visual-grid rules.
138. Capability-accurate navigation: a custom role with `manageschedule` but without `managemeetingresources` or `addslots` must not receive dead Meeting Resources/Advanced CSV links. Grant each target capability independently and verify the corresponding link appears.
139. R23.8 per-lab active-intent invariant: the compatibility field `labdefencemaxactive` is normalized to 1 but is no longer a product limit. A student/group may hold active intents for different laboratories when their intervals do not overlap; a second intent for the same laboratory and any overlapping cross-lab intent are rejected. Reregister supplies `sourceappointmentid` and moves only that laboratory, preserving every other active intent.
140. Run `php mod/labdefence/cli/r23_source_verify.php` on the untouched package, then remove/change/add one runtime file at a time. The verifier must pass only the exact packaged tree (excluding its self-referential manifest file) and fail every partial/mixed/unmanifested deployment.
141. Lab Defence queue V1 is lane-specific: a new queue request without a concrete teacher is rejected; a concrete-teacher queue is accepted only when that selected lane is full. Promotion preserves `labitemid` and `teacherapplicantid`, and booking another laboratory never deletes this queue.


## R23.6 review2 — meeting-place policy

139. Meeting resource form offers only `Аудитория` and `КонтурТолк`; Teams/Zoom/Google Meet/custom/hybrid are absent.
140. Crafted save with an unsupported provider/type is rejected server-side.
141. Classroom requires `locationtext` and stores no conference URL; converting a legacy row clears a stale URL.
142. KonturTalk requires an HTTPS URL and snapshots the visible location label as `КонтурТолк`.
143. Upgrade disables unsupported legacy reusable resources and clears their default flag without deleting rows or changing existing slot snapshots.
144. Restore of an older backup preserves unsupported meeting-resource provenance as disabled rows while current resource selectors expose only Classroom/KonturTalk.


## R23.9 / R23.9.1 standalone final acceptance (2026082703)

145. Fresh-install build `2026082703`; verify `labdefence_slot_queues` and the fields `queue`, `userslotsmin`, `userslotsmax`, `gradeaggregationmethod`, `labdefencemode`, `labdefencemaxactive` do not exist and ordinary booking/schedule pages complete without SQL errors.
146. Upgrade a copy that has R23.9 preview build `2026082701`; verify savepoints `2026082702` and `2026082703` execute, the compatibility queue table/fields are removed, and no historical queue calendar events remain.
147. Restore an old backup containing `<queue>` and Organizer compatibility fields into build `2026082703`; restore must complete without recreating queue state/table and the restored activity must open, back up again and pass Privacy API operations.
148. In Visual Schedule Builder with no trainer selected, pre-existing slots show trainer identity in hover/click details. A contiguous same-trainer/same-place 15-minute series is rendered as one time range with the underlying slot count; different trainers or different places are not merged into one misleading range.
149. Select a trainer who has an overlapping Lab Defence slot and verify the draft range gets an overlap warning before Preview. Then create an overlapping personal Moodle calendar event for that trainer and verify Builder shows only a privacy-safe “busy” overlay/warning (no event title/details); authoritative Preview still reports the conflict/warning consistently.
150. Open **Trainer schedule / Расписание преподавателей** on an empty day. Verify the Monday–Sunday strip, per-day counts, previous/next week, Today and native date picker work; selecting another day keeps trainer columns stable from the week context and the dense day table renders that day only.
151. Open **Laboratory works** and **Meeting places** as a coordinator. Verify each page has one compact page title, common card/action/button styling, Moodle icons, no duplicate explanatory heading, and keyboard-visible focus on interactive actions.
152. On an isolated staging site, seed `cli/r23_scenario.php --profile=load`, run `cli/r23_benchmark.php`, then run `tests/load/k6_labdefence.js` from a separate load-generator host. Start at 10/3/1 VUs, then step toward the expected pilot peak while monitoring PHP/web workers, DB/slow queries, MUC/Redis and HTTP 5xx. The harness must remain read-only and generated QA data must be cleaned up afterwards.
