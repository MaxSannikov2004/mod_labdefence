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
