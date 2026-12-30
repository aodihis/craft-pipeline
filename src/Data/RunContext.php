<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Data\Concerns\HasSuspension;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Steps\TransformStep;
use CraftCms\Cms\Entry\Elements\Entry;
use DateTimeInterface;

/**
 * What a step can read: the trigger, the entry, and the output of earlier steps.
 */
final class RunContext
{
    use HasSuspension;

    /** @var array<string, array<string, mixed>> */
    private array $outputs = [];

    /** @var array<string, string|null> */
    private array $stepTypes = [];

    private bool $stopped = false;

    private ?int $stepTokens = null;

    /** @var array<string, mixed> */
    public array $overrides = [];

    /** @var array{item: mixed, index: int, count: int, first: bool, last: bool}|null */
    public ?array $loop = null;

    /** @var array{iterations: int, skipped: int}|null */
    public ?array $loopResult = null;

    /** @var array<string, mixed> */
    public array $triggerData = [];

    public bool $skipAi = false;

    private ?string $triggerHandle = null;

    public function __construct(
        public readonly TriggerType|string $trigger,
        public readonly ?int $entryId = null,
        public readonly ?Entry $entry = null,
        public readonly ?DateTimeInterface $triggeredAt = null,
        public readonly bool $dryRun = false,
    ) {}

    public function triggerType(): string
    {
        return $this->trigger instanceof TriggerType ? $this->trigger->value : $this->trigger;
    }

    public function triggerHandle(): string
    {
        if ($this->triggerHandle !== null) {
            return $this->triggerHandle;
        }

        return $this->trigger instanceof TriggerType
            ? $this->trigger->defaultHandle()
            : NodeDefinition::handleFor($this->trigger);
    }

    public function withTriggerHandle(string $handle): self
    {
        if ($handle === '') {
            return $this;
        }

        $clone = clone $this;
        $clone->triggerHandle = $handle;

        return $clone;
    }

    /** @param array<string, mixed> $output */
    public function setOutput(string $handle, array $output, ?string $type = null): void
    {
        $this->outputs[$handle] = $output;
        $this->stepTypes[$handle] = $type;
    }

    /** @return array<string, array<string, mixed>> */
    public function outputs(): array
    {
        return $this->outputs;
    }

    public function withEntry(Entry $entry): self
    {
        $clone = new self($this->trigger, $entry->id, $entry, $this->triggeredAt, $this->dryRun);
        $clone->triggerHandle = $this->triggerHandle;
        $clone->outputs = $this->outputs;
        $clone->stepTypes = $this->stepTypes;
        $clone->overrides = $this->overrides;
        $clone->loop = $this->loop;
        $clone->loopResult = $this->loopResult;
        $clone->stopped = $this->stopped;
        $clone->suspendedSeconds = $this->suspendedSeconds;
        $clone->skipAi = $this->skipAi;
        $clone->triggerData = $this->triggerData;
        $clone->stepTokens = $this->stepTokens;

        return $clone;
    }

    public function stop(bool $stopped = true): void
    {
        $this->stopped = $stopped;
    }

    public function isStopped(): bool
    {
        return $this->stopped;
    }

    public function recordTokens(int $tokens): void
    {
        $this->stepTokens = ($this->stepTokens ?? 0) + max(0, $tokens);
    }

    public function takeTokens(): ?int
    {
        $tokens = $this->stepTokens;
        $this->stepTokens = null;

        return $tokens;
    }

    /** @return array<string, mixed> */
    public function templateVariables(): array
    {
        $variables = [
            $this->triggerHandle() => [
                'type' => $this->triggerType(),
                'time' => $this->triggeredAt,
                'data' => [
                    'entry' => $this->entry,
                    ...$this->triggerData,
                ],
            ],
        ];

        foreach ($this->outputs as $handle => $output) {
            $type = $this->stepTypes[$handle] ?? null;

            $variables[$handle] = [
                'type' => $type,
                'data' => $type === TransformStep::type() && array_key_exists('data', $output)
                    ? $output['data']
                    : $output,
            ];
        }

        if ($this->loop !== null) {
            $variables['loop'] = $this->loop;
        }

        return [...$variables, ...$this->overrides];
    }
}
