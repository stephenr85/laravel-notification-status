<?php

namespace Rushing\NotificationStatus\Console;

use Illuminate\Console\Command;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;

/**
 * Re-evaluate failed rows against the policy and flip the terminal ones to
 * given_up. A time-based policy can give up a row that WAS retryable but has
 * now aged out — the durable record of an owed-but-abandoned send that
 * failed_jobs loses on flush.
 */
class SweepCommand extends Command
{
    protected $signature = 'notification-status:sweep {--dry-run : Report without writing}';

    protected $description = 'Transition failed rows the retry policy has given up on to given_up';

    public function handle(RetryPolicy $policy): int
    {
        $query = NotificationStatus::resolveModel()->newQuery()
            ->where('status', NotificationDeliveryStatus::Failed->value);

        $givenUp = 0;

        foreach ($query->cursor() as $row) {
            if ($policy->shouldRetry($row)) {
                continue;
            }

            $givenUp++;

            if ($this->option('dry-run')) {
                continue;
            }

            // given_up_at is write-once.
            $row->status = NotificationDeliveryStatus::GivenUp;
            $row->given_up_at = now();
            $row->save();
        }

        $verb = $this->option('dry-run') ? 'Would give up' : 'Gave up';
        $this->info(sprintf('%s %d failed row(s).', $verb, $givenUp));

        return Command::SUCCESS;
    }
}
