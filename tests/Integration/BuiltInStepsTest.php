<?php

declare(strict_types=1);

use aodihis\craftpipeline\Services\Steps;

it('registers all 11 built-in steps on plugin boot', function (): void {
    expect(app(Steps::class)->types())
        ->toContain(
            'continueIf',
            'loopStart',
            'loopEnd',
            'transform',
            'findEntries',
            'createEntry',
            'updateEntry',
            'agent',
            'aiImage',
            'httpRequest',
            'sendEmail',
        );
});
