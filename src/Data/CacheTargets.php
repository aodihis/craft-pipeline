<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;

/**
 * Validates allowlisted Craft 6 cache targets and custom cache tags.
 */
final class CacheTargets
{
    public const array ALLOWED = [
        'template',
        'graphql',
        'elements',
        'transformIndexes',
        'compiledTemplates',
        'compiledViews',
    ];

    public const int MAX_TAGS = 50;

    public const int MAX_TAG_LENGTH = 255;

    /** @return list<string> */
    public static function parseTargets(mixed $raw): array
    {
        $items = match (true) {
            in_array($raw, [null, '', []], strict: true) => [],
            is_string($raw), is_array($raw) => FieldValueCast::unpackList($raw),
            default => throw new InvalidArgumentException('Cache targets must be a list of target names.'),
        };

        $targets = [];

        foreach ($items as $item) {
            $target = self::validateTarget($item);

            if ($target !== null) {
                $targets[$target] = $target;
            }
        }

        return array_values($targets);
    }

    /** @return list<string> */
    public static function parseTags(mixed $raw, RunContext $context, Twig $twig): array
    {
        $items = match (true) {
            in_array($raw, [null, '', []], strict: true) => [],
            is_string($raw) => [$raw],
            is_array($raw) => $raw,
            default => throw new InvalidArgumentException('Cache tags must be a string or list of strings.'),
        };

        $rendered = array_map(static fn(mixed $item): string => is_string($item)
            ? $twig->render($item, $context)
            : throw new InvalidArgumentException('Cache tags must be strings.'), $items);

        $combined = str_replace(search: ["\r\n", "\r", "\n"], replace: ',', subject: implode(',', $rendered));
        $tags = [];

        foreach (explode(',', $combined) as $part) {
            $tag = self::validateTag($part);

            if ($tag !== null) {
                $tags[$tag] = $tag;
            }
        }

        if (count($tags) > self::MAX_TAGS) {
            throw new InvalidArgumentException('Cache tags cannot exceed ' . self::MAX_TAGS . ' items.');
        }

        return array_values($tags);
    }

    private static function validateTarget(mixed $item): ?string
    {
        $target = is_string($item)
            ? trim($item)
            : throw new InvalidArgumentException('Cache target names must be strings.');

        if ($target === '') {
            return null;
        }

        return in_array($target, self::ALLOWED, strict: true)
            ? $target
            : throw new InvalidArgumentException("Unsupported cache target: \"{$target}\".");
    }

    private static function validateTag(string $part): ?string
    {
        $tag = trim($part);

        if ($tag === '') {
            return null;
        }

        if (strlen($tag) > self::MAX_TAG_LENGTH) {
            throw new InvalidArgumentException(
                'Cache tag exceeds maximum length of ' . self::MAX_TAG_LENGTH . ' characters.',
            );
        }

        return $tag;
    }
}
