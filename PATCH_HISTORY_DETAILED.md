# Detailed reconstructed Git history — R23.9 series

**Author / committer:** `MaxSannikov2004 <san2004@list.ru>`

This repository history was reconstructed from the available packaged snapshots:

- R23.9 preview1 (`2026082701`)
- R23.9 final (`2026082702`)
- R23.9.1 UI/load final (`2026082703`)
- R23.9.2 parallel/compact preview (`2026082704`)
- R23.9.2 preview2 (`2026082801`)

The exact pre-R23.9 source chronology is not recoverable from the available files. The preview1 tree is therefore imported as one baseline commit. From that point onward, each available package-to-package diff is split into thematic commits without inventing code that was not present in the snapshots. Release tags point to trees byte-for-byte equivalent to the corresponding package content.

## Commit ledger

- `ecb4e4c` — **refactor(queue): remove queue events and final queue schema** — 2026-08-27T12:00:00+03:00
- `c0eeb70` — **refactor(runtime): remove legacy queue and Organizer mode branches** — 2026-08-27T12:20:00+03:00
- `94bac20` — **refactor(storage): retire queue data from backup restore and privacy** — 2026-08-27T12:32:00+03:00
- `bad8851` — **test(r23.9): align diagnostics and fixtures with the final schema** — 2026-08-27T12:43:00+03:00
- `33ab989` — **refactor(ui): remove queue controls strings and retired CSS** — 2026-08-27T12:55:00+03:00
- `2111dd4` — **docs(release): finalize R23.9 standalone cleanup** — 2026-08-27T13:10:00+03:00
- `a496161` — **feat(schedule): expose privacy-safe trainer busy ranges** — 2026-08-27T13:25:00+03:00
- `f1bb477` — **feat(builder): merge trainer availability and show draft conflicts** — 2026-08-27T13:38:00+03:00
- `5480ba5` — **feat(schedule): add trainer week navigation and date picker** — 2026-08-27T13:50:00+03:00
- `f7c37d8` — **feat(admin): unify laboratory and meeting-place management UI** — 2026-08-27T13:58:00+03:00
- `daf8121` — **test(load): add pre-pilot fixture and authenticated k6 harness** — 2026-08-27T14:06:00+03:00
- `08258f8` — **style(r23.9.1): polish builder schedule and admin surfaces** — 2026-08-27T14:13:00+03:00
- `fad1670` — **docs(release): publish R23.9.1 UI and load gate** — 2026-08-27T14:22:00+03:00
- `3f45ac0` — **fix(staging): correct booking validation and scenario call signatures** — 2026-08-27T15:05:00+03:00
- `f46610a` — **perf(student): preload conflicts and build parallel compact availability** — 2026-08-27T15:18:00+03:00
- `ddb5f45` — **test(benchmark): report presentation-model query counts** — 2026-08-27T15:25:00+03:00
- `b840f28` — **feat(student): add teacher filtering and compact parallel booking views** — 2026-08-27T15:33:00+03:00
- `d3544e4` — **feat(builder): decouple planner density from slot granularity** — 2026-08-27T15:40:00+03:00
- `be792c3` — **style(r23.9.2): add compact availability and bounded planner viewport** — 2026-08-27T15:47:00+03:00
- `a0dfdbe` — **docs(release): publish R23.9.2 parallel compact preview** — 2026-08-27T15:52:00+03:00
- `9ac4ee5` — **fix(ui): keep teacher autocomplete above planner grid** — 2026-08-28T12:20:00+03:00
- `83e66cc` — **chore(release): bump R23.9.2 preview2 build** — 2026-08-28T12:22:00+03:00

## Release tags

- `r23.9-preview1` — reconstruction baseline
- `r23.9` — standalone cleanup final, build 2026082702
- `r23.9.1` — schedule/UI and load-gate final, build 2026082703
- `r23.9.2-preview1` — parallel/compact live-review preview, build 2026082704
- `r23.9.2-preview2` — autocomplete stacking fix, build 2026082801

## Authorship

All reconstructed commits and annotated tags in this repository use the Git identity supplied by the maintainer:

```text
MaxSannikov2004 <san2004@list.ru>
```

No AI/co-author trailer is added.
