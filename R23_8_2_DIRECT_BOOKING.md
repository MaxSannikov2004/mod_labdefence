# Lab Defence Lab Defence R23.8.2 — direct booking / operational polish

**Build:** `2026082202`  
**Release:** `r23.8.2-direct-booking.1`  
**Scope:** Lab Defence only; legacy Lab Defence booking/queue behavior outside Lab Defence is retained.

## Product decisions implemented

1. New Lab Defence queue intents are disabled. Existing queue rows are preserved for compatibility and can still be promoted by the historical lifecycle path.
2. Student direct booking always names a concrete visible teacher. The former Lab Defence “any free teacher” action is disabled.
3. Lab selection remains before time selection because eligibility/readiness is lab-dependent, but the selector is intentionally compact.
4. Student availability uses a white wide surface; available counts are success-styled, while booked-time overlap is informational rather than an error.
5. Staff operational views use localized Russian column labels, colour-coded lab/status chips, and clickable persisted KonturTalk meeting snapshots.
6. Teacher Console remains scoped to the current teacher lane. Users with `mod/labdefence:viewalltrainerlanes` additionally get `Мои / Все` quick filters in staff schedule/list surfaces.

## Server boundaries

- `labdefence_add_to_queue()` rejects new Lab Defence queue intents regardless of crafted POST data.
- Lab Defence queue actions in `view_action.php` and `labbook.php` fail closed with a localized message.
- `labdefence_register_appointment()` disables direct queue fallback for Lab Defence; `fromqueue=true` remains supported for historical promotion.
- `labdefence_labdefence_register_any_trainer()` returns the stable `labconcreteteacherrequired` reason in Lab Defence.
- Add/update instance normalizes `queue=0` for Lab Defence, and upgrade `2026082202` does the same for existing activities without deleting queue records.

## Release gates in this package

Static package gates can be executed without a Moodle runtime: PHP syntax, AMD JavaScript syntax, XML parse, exact source manifest and ZIP integrity. The packaged PHPUnit suite must be re-run in a real Moodle test environment; this source tree keeps the earlier `forcedeadline=0` fixture isolation and updates the queue-policy regression for direct booking.

The AMD `build` file for `studentbooking` is source-synchronized in this environment. Run Moodle's official `grunt amd` before a formal production tag.
