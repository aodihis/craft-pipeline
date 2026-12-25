<?php

declare(strict_types=1);

use aodihis\craftpipeline\Services\Steps;

it('registers all 11 built-in steps on plugin boot', function (): void {
    $labels = app(Steps::class)->labels();

    expect($labels)
        ->toHaveKey('continueIf', 'Continue if')
        ->toHaveKey('loopStart', 'Loop start')
        ->toHaveKey('loopEnd', 'Loop end')
        ->toHaveKey('transform', 'Transform')
        ->toHaveKey('findEntries', 'Find entries')
        ->toHaveKey('createEntry', 'Create entry')
        ->toHaveKey('updateEntry', 'Update entry')
        ->toHaveKey('agent', 'AI text')
        ->toHaveKey('aiImage', 'AI image')
        ->toHaveKey('httpRequest', 'HTTP request')
        ->toHaveKey('sendEmail', 'Send email');
});
