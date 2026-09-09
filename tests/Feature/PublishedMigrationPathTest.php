<?php

use Rushing\NotificationStatus\NotificationStatusServiceProvider;

/**
 * This package hand-rolls its publish destination instead of going through
 * spatie/laravel-package-tools, so it also has to hand-roll package-tools'
 * same-stem lookup. Without it `publishedMigrationPath()` minted a fresh
 * timestamp on every call, and since `publishes()` runs at boot, a host that
 * already tracked this migration got a SECOND file creating the same table on
 * every `composer setup`.
 */
function resolvePublishPath(): string
{
    $provider = new NotificationStatusServiceProvider(app());
    $method = new ReflectionMethod($provider, 'publishedMigrationPath');
    $method->setAccessible(true);

    return $method->invoke($provider);
}

function sharedMigrationDir(): string
{
    $dir = database_path('migrations/shared');

    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    return $dir;
}

it('resolves onto a migration the host already has, rather than minting a second one', function () {
    $existing = sharedMigrationDir().'/2026_08_30_231631_create_notification_statuses_table.php';
    file_put_contents($existing, '<?php // host copy');

    expect(resolvePublishPath())->toBe($existing);

    unlink($existing);
});

it('is idempotent — resolving twice against the same host tree gives the same path', function () {
    $existing = sharedMigrationDir().'/2026_08_30_231631_create_notification_statuses_table.php';
    file_put_contents($existing, '<?php // host copy');

    expect(resolvePublishPath())->toBe(resolvePublishPath());

    unlink($existing);
});

it('picks the EARLIEST copy when a host has already accumulated duplicates', function () {
    $dir = sharedMigrationDir();
    $first = $dir.'/2026_08_30_231631_create_notification_statuses_table.php';
    $second = $dir.'/2026_09_09_134635_create_notification_statuses_table.php';
    file_put_contents($first, '<?php // host copy');
    file_put_contents($second, '<?php // the duplicate this bug produced');

    expect(resolvePublishPath())->toBe($first);

    unlink($first);
    unlink($second);
});

it('mints a timestamped name when the host has no copy at all', function () {
    $dir = sharedMigrationDir();

    foreach ((array) glob($dir.'/*_create_notification_statuses_table.php') as $stale) {
        unlink($stale);
    }

    expect(resolvePublishPath())
        ->toStartWith($dir.'/')
        ->toEndWith('_create_notification_statuses_table.php')
        // a real timestamp, not a literal — this is the branch that was ALWAYS taken before.
        ->toMatch('#/\d{4}_\d{2}_\d{2}_\d{6}_create_notification_statuses_table\.php$#');
});
