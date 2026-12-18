<?php

declare(strict_types=1);

use aodihis\craftpipeline\Exceptions\UnknownStep;

it('names the missing step type', function (): void {
    $exception = UnknownStep::forType('nope');

    expect($exception->getMessage())->toBe('No step is registered for type "nope".');
});
