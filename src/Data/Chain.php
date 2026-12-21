<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Tracks a pipeline trigger chain across queued jobs via Laravel Context.
 */
final readonly class Chain
{
    public const string CONTEXT_KEY = 'pline.chain';

    /**
     * @param list<string> $visited
     */
    public function __construct(
        public string $id,
        public int $depth,
        public array $visited,
    ) {}

    public static function fromContext(): ?self
    {
        $data = Context::get(self::CONTEXT_KEY);

        if (
            !is_array($data)
            || ($data['id'] ?? null) === null
            || ($data['depth'] ?? null) === null
            || !is_array($data['visited'] ?? null)
        ) {
            return null;
        }

        return new self(
            id: (string) $data['id'],
            depth: (int) $data['depth'],
            visited: array_values(array_map(strval(...), $data['visited'])),
        );
    }

    public static function start(int $pipelineId, ?int $entryId = null, ?string $id = null): self
    {
        return new self(id: $id ?? (string) Str::uuid(), depth: 1, visited: [self::pairKey($pipelineId, $entryId)]);
    }

    public function next(int $pipelineId, ?int $entryId = null): self
    {
        return new self(id: $this->id, depth: $this->depth + 1, visited: [
            ...$this->visited,
            self::pairKey($pipelineId, $entryId),
        ]);
    }

    public function hasVisited(int $pipelineId, ?int $entryId = null): bool
    {
        return in_array(self::pairKey($pipelineId, $entryId), $this->visited, strict: true);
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

    private static function pairKey(int $pipelineId, ?int $entryId): string
    {
        return $pipelineId . ':' . ($entryId ?? 'none');
    }
}
