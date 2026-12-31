<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;

/**
 * Parses and Twig-renders RunPipelineStep input maps and JSON strings.
 */
final class RunPipelineInput
{
    /** @return array<string, mixed> */
    public static function resolve(mixed $raw, RunContext $context, Twig $twig): array
    {
        if (in_array($raw, [null, '', []], strict: true)) {
            return [];
        }

        if (is_array($raw)) {
            return self::fromArray($raw, $context, $twig);
        }

        if (!is_string($raw)) {
            throw new InvalidArgumentException('Pipeline input must be an object or JSON string.');
        }

        return self::fromJsonString($raw, $context, $twig);
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array<string, mixed>
     */
    private static function fromArray(array $raw, RunContext $context, Twig $twig): array
    {
        if (!array_is_list($raw)) {
            return $twig->renderValues($raw, $context);
        }

        $mapped = [];

        foreach ($raw as $entry) {
            if (!is_array($entry) || !is_string($entry['key'] ?? null)) {
                throw new InvalidArgumentException('Pipeline input must be a key-value map.');
            }

            $key = trim($entry['key']);

            if ($key === '') {
                continue;
            }

            $mapped[$key] = $entry['value'] ?? null;
        }

        return $twig->renderValues($mapped, $context);
    }

    /** @return array<string, mixed> */
    private static function fromJsonString(string $raw, RunContext $context, Twig $twig): array
    {
        $rendered = trim($twig->render($raw, $context));

        if ($rendered === '') {
            return [];
        }

        $decoded = json_decode($rendered, associative: true);

        if (!is_array($decoded) || $decoded !== [] && array_is_list($decoded)) {
            throw new InvalidArgumentException('Pipeline input must be a JSON object.');
        }

        return $decoded;
    }
}
