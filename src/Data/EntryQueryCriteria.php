<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Support\Facades\Fields;
use InvalidArgumentException;

/**
 * Resolves Find entries scope IDs and allowlisted query criteria from step settings.
 */
final class EntryQueryCriteria
{
    private const array ALLOWED = [
        'id',
        'search',
        'slug',
        'title',
        'authorId',
        'relatedTo',
        'postDate',
        'expiryDate',
        'dateCreated',
        'dateUpdated',
        'orderBy',
        'offset',
    ];

    /**
     * @param array<string, mixed> $settings
     * @return list<int>
     */
    public static function sectionIds(array $settings, EntryWriter $writer): array
    {
        return array_map(
            static fn(mixed $item): int => CraftLookup::sectionId($item, $writer->positiveInt($item)),
            self::items($settings, 'sections', 'section'),
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<int>
     */
    public static function entryTypeIds(array $settings, EntryWriter $writer): array
    {
        return array_map(
            static fn(mixed $item): int => CraftLookup::entryTypeId($item, $writer->positiveInt($item)),
            self::items($settings, 'entryTypes', 'entryType'),
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function resolve(array $settings, Twig $twig, RunContext $context): array
    {
        $twigCriteria = is_string($settings['criteriaTwig'] ?? null) ? trim($settings['criteriaTwig']) : '';

        $values = $twigCriteria !== ''
            ? self::decodeTwig($twigCriteria, $twig, $context)
            : $twig->renderValues(is_array($settings['criteria'] ?? null) ? $settings['criteria'] : [], $context);

        foreach (array_keys($values) as $key) {
            if (!self::isAllowed((string) $key)) {
                throw new InvalidArgumentException("Unsupported entry query criterion: {$key}.");
            }
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<mixed>
     */
    private static function items(array $settings, string $plural, string $singular): array
    {
        $list = (array) ($settings[$plural] ?? []);

        if ($list !== []) {
            return array_values($list);
        }

        return in_array($settings[$singular] ?? null, [null, ''], strict: true) ? [] : [$settings[$singular]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeTwig(string $trimmed, Twig $twig, RunContext $context): array
    {
        $decoded = preg_match('/\{[{%]/', $trimmed) === 1
            ? json_decode(trim($twig->render($trimmed, $context)), associative: true)
            : $twig->evaluateValue($trimmed, $context);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Twig criteria must evaluate to a JSON object.');
        }

        return array_combine(array_map(static fn(int|string $key): string => trim(
            (string) $key,
        ), array_keys($decoded)), array_values($decoded));
    }

    private static function isAllowed(string $key): bool
    {
        return (
            in_array($key, self::ALLOWED, strict: true)
            || ($field = Fields::getFieldByHandle($key)) !== null
            && !$field instanceof Matrix
        );
    }
}
