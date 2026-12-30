<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Pipeline;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Tracks a pipeline trigger chain across queued jobs via Laravel Context.
 */
final readonly class Chain
{
    public const string CONTEXT_KEY = 'pipe.chain';

    public const int MAX_DEPTH = 5;

    public const int HARD_MAX_DEPTH = 255;

    /** @param list<int> $visited */
    public function __construct(
        public string $id,
        public int $depth,
        public array $visited = [],
    ) {}

    public static function fromContext(): ?self
    {
        $data = Context::get(self::CONTEXT_KEY);

        if (!is_array($data) || ($data['id'] ?? null) === null || ($data['depth'] ?? null) === null) {
            return null;
        }

        $rawVisited = is_array($data['visited'] ?? null) ? $data['visited'] : [];

        return new self(
            id: (string) $data['id'],
            depth: max(1, (int) $data['depth']),
            visited: array_values(array_unique(FieldValueCast::toIds($rawVisited))),
        );
    }

    /** @param list<int> $visited */
    public static function start(?string $id = null, int $depth = 1, array $visited = []): self
    {
        return new self(
            id: $id ?? (string) Str::uuid(),
            depth: max(1, $depth),
            visited: array_values(array_unique($visited)),
        );
    }

    public function next(): self
    {
        return new self(id: $this->id, depth: $this->depth + 1, visited: $this->visited);
    }

    public function withPipeline(int $pipelineId): self
    {
        return $this->hasVisited($pipelineId) ? $this : new self(id: $this->id, depth: $this->depth, visited: [
                ...$this->visited,
                $pipelineId,
            ]);
    }

    public function hasVisited(int $pipelineId): bool
    {
        return in_array($pipelineId, $this->visited, strict: true);
    }

    public function exceedsMaxDepth(int $maxDepth = self::MAX_DEPTH): bool
    {
        return $this->depth > max(1, min($maxDepth, self::HARD_MAX_DEPTH));
    }

    public function blockReason(Pipeline $target): ?string
    {
        return match (true) {
            !$target->enabled => "Target pipeline \"{$target->name}\" is disabled.",
            $target->pausedAt !== null => $target->pausedReason ?? "Target pipeline \"{$target->name}\" is paused.",
            $this->hasVisited((int) $target->id)
                => "Infinite loop detected: pipeline \"{$target->name}\" is already in the current execution chain.",
            $this->exceedsMaxDepth() => 'Maximum pipeline call depth (' . self::MAX_DEPTH . ') exceeded.',
            default => null,
        };
    }

    public function writeToContext(): void
    {
        Context::add(self::CONTEXT_KEY, [
            'id' => $this->id,
            'depth' => $this->depth,
            'visited' => $this->visited,
        ]);
    }

    public static function restoreContext(?self $previous): void
    {
        if ($previous === null) {
            Context::forget(self::CONTEXT_KEY);

            return;
        }

        $previous->writeToContext();
    }
}
