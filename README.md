# Notification Status

A durable delivery source-of-truth for Laravel notifications. For every
notification your app sends, it answers the one question the framework doesn't:
**"was it delivered, did it fail, is it still owed?"** — with a per-notification
**retry policy** seam and **replay**.

It records over Laravel's native notification events (no decorator, no
per-call opt-in), keeps a `pending` / `sent` / `failed` / `given_up` ledger row
per `(notification, notifiable, channel)`, and can replay a failed send by
reconstructing the notification instance — honestly flagging the ones it can't.

## The gap it fills

| existing tool | what it is | why it's not this |
|---|---|---|
| `database` channel (`notifications` table) | an in-app inbox row written at send-time | written *regardless of external delivery* → "looks sent when it wasn't"; no failure/retry lifecycle |
| `failed_jobs` | exhausted-retry queue rows | **ephemeral** — `queue:flush` = silent loss; job-shaped, not notification-shaped; no policy |
| `spatie/laravel-notification-log` | a sent-log / dedup tool | no status lifecycle, no retry, no replay, no `given_up` |

No durable "was it delivered / is it still owed?" exists. This package is
exactly that, and nothing more.

## Install

```bash
composer require rushing/laravel-notification-status
php artisan vendor:publish --tag=notification-status-config
php artisan vendor:publish --tag=notification-status-migrations
php artisan migrate
```

That's it — the recorder arms globally on boot. Every notification the app sends
now gets a ledger row, on every channel, without touching your notification
classes.

## How it works

A single event subscriber listens to Laravel's three native events:

| event | listener action |
|---|---|
| `NotificationSending` | upsert the row for `(notification_id, channel, notifiable)`; set `pending`, `attempts++`, stamp `queued_at`; serialize the instance for replay |
| `NotificationSent` | flip → `sent`, stamp `sent_at`, clear `last_error` |
| `NotificationFailed` | flip → `failed`, stamp `failed_at`, capture `last_error`; then evaluate the **RetryPolicy** — if it says stop, transition → `given_up` inline |

The correlation key is `$notification->id` — a UUID Laravel's `NotificationSender`
assigns once per send and carries across all three events. Row identity is
`(notification_id, channel, notifiable_type, notifiable_id)`, so a fan-out send
(one notification → many notifiables/channels) gets one row each.

### `given_up` — the state that survives `queue:flush`

`given_up` is the durable record of an owed-but-abandoned send — the thing
`failed_jobs` loses on flush. A row reaches it two ways: **inline** on failure
when the policy says stop, or via the **sweep** command that re-evaluates aged
`failed` rows. `given_up_at` is write-once; a `given_up` row is never
re-dispatched. This is the queryable answer to *"what did we owe and never
deliver?"*

## The RetryPolicy seam

The first-class differentiator. A policy decides, per failed row, whether to
retry or give up — with **age**, **attempts**, **channel**, and **notification
type** all available as pivots.

```php
namespace Rushing\NotificationStatus\Contracts;

interface RetryPolicy
{
    public function shouldRetry(NotificationStatus $status): bool;
}
```

The shipped default (`AttemptCappedRetryPolicy`) is deliberately dumb — retry
while `attempts < max_attempts`. The point is the seam. Swap it in config:

```php
'retry_policy' => App\Notifications\MyRetryPolicy::class,
```

### The thesis: temporal-relevance × durability

See [`examples/TemporalRelevanceRetryPolicy.php`](examples/TemporalRelevanceRetryPolicy.php).
An OTP delivered 20 minutes late is *worse* than not sent — so give it up past a
short TTL. An invoice must eventually land — so retry hard, long horizon. Neither
Laravel's flat `$tries` nor a dumb outbox captures that a *late* send can be
worse than *no* send. A per-notification policy seam does.

## Replay

Replay reconstructs a recorded notification and re-sends it. Because re-sending
re-enters the event pipeline, the replay's own outcome is recorded onto the
**same** ledger row (the correlation id is preserved) — attempts climb, status
advances, no fork.

Replay is **one queued Job** wrapped by both an artisan command and an optional
HTTP endpoint (prod may lack SSH):

```bash
# Dispatch a replay job per policy-eligible failed row (given_up is excluded).
php artisan notification-status:replay --status=failed

# Narrow it, or dry-run to see the tally without dispatching.
php artisan notification-status:replay --type="App\Notifications\InvoiceIssued"
php artisan notification-status:replay --dry-run

# Re-evaluate aged failed rows against the policy and give up the terminal ones.
php artisan notification-status:sweep
```

### Replayable honesty

Replay requires a serializable notification. Most are (`SerializesModels` +
`ShouldQueue` serialize cleanly). Ones that can't be — closures, unresolvable
state — are **still tracked** (status / attempts / `given_up` all work) but
marked `replayable:false` (a null serialized column) and skipped by the replay
sweep with a logged reason. No silent drop.

```php
$status->replayable; // false ⇒ this row can't be re-sent, and we say so
```

### Optional HTTP endpoint

Off by default. Opt in so a headless deploy can trigger replay over HTTP:

```php
// config/notification-status.php
'http' => [
    'enabled' => true,
    'middleware' => ['web', 'auth'],
    'prefix' => 'notification-status',
],
```

```
POST /notification-status/replay   { "status": "failed", "type": "...", "id": "..." }
```

## Config

See [`config/notification-status.php`](config/notification-status.php) — recording
scope (`channels` allowlist, `ignore` list, `serialize_for_replay`), the retry
policy binding + `max_attempts`, replay queue/connection, the HTTP endpoint, and
`prune_after_days` (Laravel `Prunable` retention).

## Swappable model

`config('notification-status.models.notification_status')` resolves the ledger
model at runtime. Subclass the base model, repoint the config key, and add
columns/relations without forking the package.

## License

MIT.
