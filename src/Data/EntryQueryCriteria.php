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
            static fn(mixed $item): int => EntryTargets::sectionId($item, $writer->positiveInt($item)),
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
            static fn(mixed $item): int => EntryTargets::entryTypeId($item, $writer->positiveInt($item)),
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

        $values = match (true) {
            $twigCriteria !== '' => self::decodeTwig($twigCriteria, $twig, $context),
            is_array($settings['criteria'] ?? null) => $twig->renderValues($settings['criteria'], $context),
            default => [],
        };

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
        $list = $settings[$plural] ?? null;

        if (is_array($list) && $list !== []) {
            return array_values($list);
        }

        return in_array($settings[$singular] ?? null, [null, ''], strict: true) ? [] : [$settings[$singular]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeTwig(string $trimmed, Twig $twig, RunContext $context): array
    {
        if (preg_match('/\{[{%]/', $trimmed) === 1) {
            $rendered = html_entity_decode(trim($twig->render($trimmed, $context)), ENT_QUOTES | ENT_HTML5);
            $decoded = json_decode($rendered, associative: true);

            return is_array($decoded)
                ? $decoded
                : throw new InvalidArgumentException('Twig criteria must evaluate to a JSON object.');
        }

        $source = "{% set _c = ({$trimmed}) %}{% for _k, _v in _c %}{{ _k }}\x1F{{ _v }}\x1E{% endfor %}";
        $rendered = html_entity_decode($twig->render($source, $context), ENT_QUOTES | ENT_HTML5);
        $result = [];

        $pairs = array_filter(explode("\x1E", $rendered), static fn(string $pair): bool => str_contains($pair, "\x1F"));

        foreach ($pairs as $pair) {
            [$key, $value] = explode("\x1F", $pair, limit: 2);
            $result[trim($key)] = $value;
        }

        return $result;
    }

    private static function isAllowed(string $key): bool
    {
        $field = Fields::getFieldByHandle($key);

        return in_array($key, self::ALLOWED, strict: true) || $field !== null && !$field instanceof Matrix;
    }
}
