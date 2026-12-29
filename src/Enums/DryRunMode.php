<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

/**
 * Controls whether dry-run AI text steps invoke the live model or return rendered prompt previews.
 */
enum DryRunMode: string
{
    case Live = 'live';
    case SkipAi = 'skip';

    /** @param array<string, mixed> $input */
    public static function fromInput(array $input): self
    {
        if ((bool) ($input['skipAi'] ?? false)) {
            return self::SkipAi;
        }

        return self::tryFrom((string) ($input['aiMode'] ?? '')) ?? self::Live;
    }
}
