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
    public const string CONTEXT_KEY = 'pipe.chain';

    public function __construct(
        public string $id,
        public int $depth,
    ) {}

    public static function fromContext(): ?self
    {
        $data = Context::get(self::CONTEXT_KEY);

        if (!is_array($data) || ($data['id'] ?? null) === null || ($data['depth'] ?? null) === null) {
            return null;
        }

        return new self(id: (string) $data['id'], depth: (int) $data['depth']);
    }

    public static function start(?string $id = null): self
    {
        return new self(id: $id ?? (string) Str::uuid(), depth: 1);
    }

    public function next(): self
    {
        return new self(id: $this->id, depth: $this->depth + 1);
    }

    public function writeToContext(): void
    {
        Context::add(self::CONTEXT_KEY, [
            'id' => $this->id,
            'depth' => $this->depth,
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
