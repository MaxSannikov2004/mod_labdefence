# Detailed reconstructed patch history — R23.9 series

**Git identity:** `MaxSannikov2004 <san2004@list.ru>`

This is a reconstructed review history built from the available packaged source snapshots. The exact pre-R23.9 source chronology was not available, so `r23.9-preview1` is imported as a single baseline instead of inventing earlier code commits. From that baseline forward, every package-to-package diff is split into thematic commits, and the release tags reproduce the corresponding package file contents exactly (empty directories aside, because Git does not track them).

## Baseline

### `tag r23.9-preview1` — Tagger: MaxSannikov2004 <san2004@list.ru>


R23.9 preview1 reconstruction baseline
55b1fe2
chore(history): import R23.9 preview1 snapshot
Import the complete R23.9 preview1 working tree as the reconstruction baseline.

The source snapshot already contains the earlier R23.8 development line, including
planner, direct-booking, Defences hub, laboratory variants, diagnostics and
production-hardening documentation. Earlier source snapshots were not available,
so their exact file-by-file commit chronology is intentionally not invented.

This commit is therefore the stable starting point for the detailed reconstructed
history that follows from the available R23.9/R23.9.1/R23.9.2 package snapshots.

## R23.9 — standalone cleanup

### `ecb4e4c` — refactor(queue): remove queue events and final queue schema

**Date:** 2026-08-27T12:00:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Remove the waiting-queue surface from the final standalone Lab Defence schema.

- delete queue_added and queue_removed event classes;
- remove fresh-install queue storage and legacy standalone quota/mode columns;
- keep historical upgrade traversal but add the final destructive migration;
- drop the obsolete mode-transition regression fixture tied to removed state.

This is the schema boundary for R23.9: new installations no longer create the
retired queue/mode data model, while upgrades can still cross older savepoints.

### `c0eeb70` — refactor(runtime): remove legacy queue and Organizer mode branches

**Date:** 2026-08-27T12:20:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Collapse the runtime onto the standalone Lab Defence booking model.

- remove queue registration/promotion/cancellation helpers and queue-only actions;
- remove Organizer mode switches and retired active-slot quota branches;
- simplify booking, rescheduling, grading and schedule query code to one policy;
- remove queue state from student/coordinator presentation models;
- delete obsolete UI action paths and helper branches that could no longer occur;
- keep the surviving slot, appointment, group and grading invariants authoritative.

The result is deliberately smaller: legacy compatibility remains only where it is
needed for upgrades/restore, not in normal request execution.

### `94bac20` — refactor(storage): retire queue data from backup restore and privacy

**Date:** 2026-08-27T12:32:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Align persisted/exported data with the final R23.9 model.

- stop writing queue and retired Organizer-only fields to new backups;
- continue parsing historical queue XML as a no-op compatibility path;
- prevent restores from recreating removed queue state;
- remove queue records from Privacy API metadata, export and deletion handling.

Historical backups remain consumable without reintroducing the retired runtime
schema.

### `bad8851` — test(r23.9): align diagnostics and fixtures with the final schema

**Date:** 2026-08-27T12:43:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Update validation tooling and regression fixtures after removing queue/mode state.

- teach preflight, healthcheck, benchmark, manifest and scenario tools the final
  standalone schema;
- remove generator/test assumptions about queue rows and legacy mode fields;
- retain booking, grading, variant and schedule coverage on the surviving model;
- keep source-integrity checks focused on references that are valid after cleanup.

This commit makes the release diagnostics describe the product that is actually
installed by R23.9 rather than a compatibility-era superset.

### `33ab989` — refactor(ui): remove queue controls strings and retired CSS

**Date:** 2026-08-27T12:55:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Remove the last visible queue/legacy-mode surface from the browser layer.

- simplify Grid booking behaviour around direct appointment actions;
- remove queue/mode language strings and the deprecated string ledger;
- trim confirmed-dead guided/queue CSS islands;
- keep the remaining Lab Defence status and booking vocabulary consistent in
  English and Russian.

This is the presentation-layer counterpart of the runtime/schema cleanup.

### `2111dd4` — docs(release): finalize R23.9 standalone cleanup

**Date:** 2026-08-27T13:10:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Publish the R23.9 final release notes and build metadata.

Document the destructive final migration, restore compatibility policy, removed
queue/mode fields, testing scope and standalone Lab Defence product policy.
Replace the preview note with the final release note and bump the plugin build to
2026082702.

## R23.9.1 — schedule clarity and load gate

### `a496161` — feat(schedule): expose privacy-safe trainer busy ranges

**Date:** 2026-08-27T13:25:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Add the server-side data path needed by the visual Builder conflict overlay.

- expose a dedicated external service for trainer busy ranges;
- include existing Lab Defence availability and Moodle-calendar busy windows;
- keep calendar event titles private and return only conflict timing metadata;
- update schedule preview/query helpers and service registration/upgrade metadata.

Server-side Preview remains authoritative; this service provides early visual
feedback while users compose a draft schedule.

### `f1bb477` — feat(builder): merge trainer availability and show draft conflicts

**Date:** 2026-08-27T13:38:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Rework the Builder canvas so dense schedules remain readable.

- merge contiguous existing slots for the same trainer/location into ranges;
- add hover details and accessible click popovers for existing availability;
- mark draft overlaps with existing Lab Defence slots before Preview;
- render privacy-safe Moodle calendar busy overlays;
- preserve exact server Preview validation for duplicates and write conflicts.

The Builder now communicates occupied time as schedule ranges instead of a stack
of individual 15-minute fragments.

### `5480ba5` — feat(schedule): add trainer week navigation and date picker

**Date:** 2026-08-27T13:50:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Turn the old day-by-trainers screen into an operational trainer timetable.

- rename the view to Trainer schedule / Расписание преподавателей;
- add a Monday-Sunday strip with per-day slot counts;
- support previous/next week navigation and direct native date selection;
- retain the detailed single-day trainer lane table for operational work.

This keeps the dense table where it is useful while making date navigation much
faster for coordinators and teachers.

### `f7c37d8` — feat(admin): unify laboratory and meeting-place management UI

**Date:** 2026-08-27T13:58:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Bring laboratory-work and meeting-place administration onto the same Lab Defence
interaction language.

- use compact page headers and consistent cards/actions;
- normalize icons and primary-action styling;
- remove duplicate explanatory headings/help text;
- keep the underlying lab/resource permissions and data model unchanged.

### `daf8121` — test(load): add pre-pilot fixture and authenticated k6 harness

**Date:** 2026-08-27T14:06:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Add repeatable staging load tooling for the R23 release gate.

- extend the R23 scenario CLI with a disposable load profile;
- add an authenticated read-only k6 scenario for students, trainers and a
  coordinator;
- document expected setup and safety constraints for staging-only execution;
- extend the integration matrix and source manifest for the new tooling.

The harness is diagnostic, not a production traffic generator.

### `08258f8` — style(r23.9.1): polish builder schedule and admin surfaces

**Date:** 2026-08-27T14:13:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Add the CSS and localized labels required by the R23.9.1 UI work.

This covers merged Builder ranges, busy/conflict states, the trainer schedule
navigator, compact administration pages and their English/Russian terminology.
The styles intentionally stay scoped under .path-mod-labdefence.

### `fad1670` — docs(release): publish R23.9.1 UI and load gate

**Date:** 2026-08-27T14:22:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Record the schedule-clarity work and pre-pilot load-test gate in release docs.

Bump the build to 2026082703 and release label to R23.9.1 UI/load final. Update
README, CHANGES and the R23.9 final note with Builder ranges, calendar-busy
privacy, trainer navigation, administration polish and k6 staging coverage.

## R23.9.2 preview1 — parallel/compact schedule

### `3f45ac0` — fix(staging): correct booking validation and scenario call signatures

**Date:** 2026-08-27T15:05:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Apply the runtime fixes discovered while seeding the real staging fixture.

- pass target slot and source slot arguments to booking validation in the correct
  order;
- remove the stale extra null argument from scenario booking calls so the
  by-reference rejection reason is bound to the intended parameter;
- keep the scenario and production booking path on the same function contract.

These fixes unblock deterministic staging seeding and real booking validation.

### `f46610a` — perf(student): preload conflicts and build parallel compact availability

**Date:** 2026-08-27T15:18:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Rework the student availability read model for dense schedules.

Performance:
- preload the subject's active appointments once for the visible week;
- replace per-slot time-conflict lookups with in-memory interval checks;
- remove the dense-schedule N+1 path seen with thousands of 5/10/15-minute slots.

Presentation data:
- retain every concrete parallel teacher/time/location option;
- aggregate desktop cells without hiding intervals that share a start time;
- prepare both exact rows and 30-minute compact buckets;
- expose the teacher list required by the availability filter.

The booking write path remains authoritative; this commit optimizes and enriches
the read model only.

### `ddb5f45` — test(benchmark): report presentation-model query counts

**Date:** 2026-08-27T15:25:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Improve the CLI benchmark used during the staging performance investigation.

- load plugin constants before presentation models;
- measure Moodle DB query deltas for each model iteration;
- print query counts alongside min/p50/p95/max/average timings.

This makes N+1 regressions visible without requiring an external profiler.

### `b840f28` — feat(student): add teacher filtering and compact parallel booking views

**Date:** 2026-08-27T15:33:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Expose the new parallel availability model in the student interface.

- add All/selected teacher filtering with a multi-select list;
- add Compact and Detailed density modes;
- keep exact booking options available when a compact cell aggregates several
  trainers or intervals;
- show option counts and concrete teacher/time/location choices on interaction;
- keep list/table switching and booking actions compatible with existing flows.

A five-minute booking step no longer forces a five-minute visual row height.

### `d3544e4` — feat(builder): decouple planner density from slot granularity

**Date:** 2026-08-27T15:40:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Make Builder display density independent from the actual generated slot step.

- add All trainers / Selected only display scope for existing availability;
- add Compact / Detailed planner density controls;
- resize the time canvas without changing precise slot start/duration values;
- preserve exact positioning and conflict overlays while reducing vertical bulk.

This specifically targets schedules with 5-minute slot granularity and many
receiving teachers.

### `be792c3` — style(r23.9.2): add compact availability and bounded planner viewport

**Date:** 2026-08-27T15:47:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Add the localized labels and scoped styles for the parallel/compact preview.

- style teacher filters, density switches and aggregated slot cells;
- bound detailed availability and Builder canvases with internal scrolling;
- keep headers/time context visible while scrolling dense schedules;
- add responsive behaviour for compact controls on narrow screens;
- define English/Russian labels for teacher scope, option counts and density.

### `a0dfdbe` — docs(release): publish R23.9.2 parallel compact preview

**Date:** 2026-08-27T15:52:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Document the live-review preview and bump the plugin build to 2026082704.

The note records parallel option aggregation, teacher filtering, compact/detailed
student views, bounded Builder density and the staging fixes included in this
preview.

## R23.9.2 preview2 — live UI correction

### `9ac4ee5` — fix(ui): keep teacher autocomplete above planner grid

**Date:** 2026-08-28T12:20:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Fix the Builder teacher selector stacking context observed during live UI review.

Raise the teacher bar/form autocomplete above the timetable canvas and keep the
relevant containers overflow-visible so the Moodle suggestion menu is not clipped
or painted underneath schedule cells.

### `83e66cc` — chore(release): bump R23.9.2 preview2 build

**Date:** 2026-08-28T12:22:00+03:00  
**Author/committer:** `MaxSannikov2004 <san2004@list.ru>`

Bump the preview build to 2026082801 and label it R23.9.2 parallel/compact
preview2 after the teacher-selector stacking fix.

## Release tags

| Tag | Build | Meaning |
|---|---:|---|
| `r23.9-preview1` | 2026082701 | reconstruction baseline |
| `r23.9` | 2026082702 | standalone cleanup final |
| `r23.9.1` | 2026082703 | UI/load final |
| `r23.9.2-preview1` | 2026082704 | parallel/compact live-review preview |
| `r23.9.2-preview2` | 2026082801 | teacher autocomplete stacking fix |

## Integrity note

The trees at all five release tags were verified against the available ZIP snapshots by comparing the SHA-256 of every file. The only snapshot differences not represented by Git are empty directories, which Git cannot store.

