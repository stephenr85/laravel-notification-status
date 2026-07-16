<?php

it('does not mount the replay endpoint by default', function () {
    // Base TestCase leaves http.enabled at its config default (false).
    expect(config('notification-status.http.enabled'))->toBeFalse();

    $this->postJson('/notification-status/replay')->assertNotFound();
});
