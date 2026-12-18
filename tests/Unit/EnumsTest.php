<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;

it('maps trigger values to cases', function (string $value, TriggerType $case): void {
    expect(TriggerType::from($value))->toBe($case);
})->with([
    ['entryCreated', TriggerType::EntryCreated],
    ['entrySaved',   TriggerType::EntrySaved],
    ['entryRemoved', TriggerType::EntryRemoved],
    ['schedule',     TriggerType::Schedule],
    ['manual',       TriggerType::Manual],
]);

it('maps run status values to cases', function (string $value, RunStatus $case): void {
    expect(RunStatus::from($value))->toBe($case);
})->with([
    ['queued',    RunStatus::Queued],
    ['running',   RunStatus::Running],
    ['succeeded', RunStatus::Succeeded],
    ['failed',    RunStatus::Failed],
]);
