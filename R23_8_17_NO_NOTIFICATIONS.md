# R23.8.17 — No outbound notifications

Build: `2026082604`

Lab Defence no longer sends any outbound e-mail or Moodle message notifications.

Removed runtime flows:
- booking / registration confirmations;
- cancellation and reschedule notices;
- queue notifications;
- evaluation notices;
- student reminders;
- teacher reminders and daily digests;
- manual “send reminder” actions.

Still present:
- Moodle in-page success/error notices after user actions;
- Moodle calendar events;
- the scheduled task, limited to housekeeping for deleted/suspended users and stale queue entries;
- legacy database fields used by old backups, normalized to neutral values.

Upgrade behavior:
- obsolete notification configuration is removed;
- all Lab Defence message providers are removed by Moodle because `db/messages.php` defines an empty provider set;
- historical `emailteachers` / `notificationtime` values are set to `0`.
