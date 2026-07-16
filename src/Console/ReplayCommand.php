<?php

namespace Rushing\NotificationStatus\Console;

use Illuminate\Console\Command;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Jobs\ReplayNotificationStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;

class ReplayCommand extends Command
{
    protected $signature = 'notification-status:replay
        {--id= : Replay a single ledger row by its id}
        {--type= : Limit to a notification FQCN}
        {--status=failed : Ledger status to select (default: failed)}
        {--dry-run : Report the tally without dispatching}';

    protected $description = 'Dispatch replay jobs for policy-eligible recorded notifications';

    public function handle(RetryPolicy $policy): int
    {
        $query = NotificationStatus::resolveModel()->newQuery();

        if ($id = $this->option('id')) {
            $query->whereKey($id);
        } else {
            $query->where('status', $this->option('status'));
        }

        if ($type = $this->option('type')) {
            $query->where('notification_type', $type);
        }

        $dispatched = 0;
        $skippedPolicy = 0;
        $skippedUnreplayable = 0;

        foreach ($query->cursor() as $row) {
            // given_up is excluded by construction (shouldRetry:false ⇒ not selected).
            if ($row->status === NotificationDeliveryStatus::Failed && ! $policy->shouldRetry($row)) {
                $skippedPolicy++;

                continue;
            }

            if (! $row->replayable) {
                $skippedUnreplayable++;
                $this->warn(sprintf(
                    'Skipping %s [%s]: replayable:false (no serialized instance).',
                    $row->getKey(),
                    $row->notification_type,
                ));

                continue;
            }

            if ($this->option('dry-run')) {
                $dispatched++;

                continue;
            }

            ReplayNotificationStatus::dispatch((string) $row->getKey());
            $dispatched++;
        }

        $verb = $this->option('dry-run') ? 'Would dispatch' : 'Dispatched';
        $this->info(sprintf(
            '%s %d replay job(s). Skipped %d (policy) + %d (unreplayable).',
            $verb,
            $dispatched,
            $skippedPolicy,
            $skippedUnreplayable,
        ));

        return Command::SUCCESS;
    }
}
