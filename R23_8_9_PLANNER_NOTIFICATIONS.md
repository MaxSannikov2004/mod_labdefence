# Lab Defence Lab Defence R23.8.9 — Planner + Notifications

Build: `2026082302`

## Planner
- The time-range editor is now an anchored popover next to the clicked hour/range instead of a centered Moodle modal.
- Start/end are controlled by two keyboard-accessible 5-minute range sliders with a live `HH:MM–HH:MM` summary.
- The right properties panel is sticky on desktop, bounded to a sane width, scrolls internally, and forces all Moodle form controls to remain inside the panel.
- Duration, gap, and capacity are stacked instead of being squeezed into three overflowing columns.
- The global "collapse all" control is hidden inside the embedded Builder form.
- In Lab Defence, the entire "Where is the defence held?" step is omitted when the only available resource choice is the automatic/default option. Hidden compatibility fields keep the preview/create payload stable.
- If the location step is omitted, the final review step is renumbered to 4.

## Notifications
- Students receive Lab Defence-specific booking, reschedule, cancellation, and reminder notifications.
- The per-slot reminder lead time remains Builder-controlled (default 24 hours).
- Failed student reminder sends remain retryable instead of being marked notified immediately.
- Teachers do not receive one immediate Lab Defence e-mail per booking/reschedule/cancellation.
- A teacher-local daily digest (default 07:00, configurable) lists only real appointments for that day and de-duplicates group bookings.
- The legacy Lab Defence teacher digest excludes Lab Defence to avoid duplicate teacher mail.
- Moodle message providers default both popup and e-mail delivery on for the new Lab Defence notification types.

No database schema was added in this pass; one-per-day teacher digest state is stored as a per-user preference keyed by Lab Defence instance.
