<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;

/**
 * What a step can read: the trigger, the entry, and the output of earlier steps.
 */
final class RunContext
{
    /** @var array<string, array<string, mixed>> */
    private array $outputs = [];

    public function __construct(
        public readonly TriggerType $trigger,
        public readonly ?int $entryId = null,
    ) {}

    /** @param array<string, mixed> $output */
    public function setOutput(string $handle, array $output): void
    {
        $this->outputs[$handle] = $output;
    }

    /** @return array<string, array<string, mixed>> */
    public function outputs(): array
    {
        return $this->outputs;
    }
}
