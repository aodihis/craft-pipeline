<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;

it('maps trigger values to cases and labels', function (string $value, TriggerType $case, string $label): void {
    expect(TriggerType::from($value))->toBe($case)->and($case->label())->toBe($label);
})->with([
    ['entryCreated', TriggerType::EntryCreated, 'Entry created'],
    ['entrySaved',   TriggerType::EntrySaved,   'Entry saved'],
    ['entryRemoved', TriggerType::EntryRemoved, 'Entry removed'],
    ['schedule',     TriggerType::Schedule,     'Schedule'],
    ['manual',       TriggerType::Manual,       'Manual'],
]);

it('maps run status values to cases, labels and badge fills', function (
    string $value,
    RunStatus $case,
    string $label,
    string $fill,
): void {
    expect(RunStatus::from($value))
        ->toBe($case)
        ->and($case->label())
        ->toBe($label)
        ->and($case->badgeFill())
        ->toBe($fill);
})->with([
    ['queued',    RunStatus::Queued,    'Queued',    'gray'],
    ['running',   RunStatus::Running,   'Running',   'warning'],
    ['succeeded', RunStatus::Succeeded, 'Succeeded', 'success'],
    ['failed',    RunStatus::Failed,    'Failed',    'danger'],
]);
