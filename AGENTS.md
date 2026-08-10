> You are in **rushing/laravel-notification-status** — a durable delivery source-of-truth for Laravel notifications.

This package records over Laravel's native notification events to keep a per-notification
`pending` / `sent` / `failed` / `given_up` ledger, with a retry-policy seam and serialize-based
replay for failed sends.
