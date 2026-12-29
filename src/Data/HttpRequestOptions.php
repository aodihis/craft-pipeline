<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Asset\Elements\Asset;
use RuntimeException;

/**
 * Resolves HTTP request bodies and builds JSON, raw or multipart asset upload options.
 */
final class HttpRequestOptions
{
    private const int MAX_UPLOAD_BYTES = 10_485_760;

    /** @return array<string, mixed>|string|null */
    public static function resolveBody(mixed $value, RunContext $context, Twig $twig): array|string|null
    {
        if (is_array($value)) {
            return $twig->renderValues($value, $context);
        }

        return is_string($value) && $value !== '' ? $twig->render($value, $context) : null;
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @return array<string, mixed>
     */
    public static function build(array|string|null $body, ?Asset $file, string $fileField): array
    {
        if ($file instanceof Asset) {
            return ['multipart' => self::multipartParts($body, $file, $fileField)];
        }

        return match (true) {
            is_array($body) => ['json' => $body],
            is_string($body) => ['body' => $body],
            default => [],
        };
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @return list<array<string, mixed>>
     */
    private static function multipartParts(array|string|null $body, Asset $file, string $fileField): array
    {
        $contents = (int) $file->size > self::MAX_UPLOAD_BYTES ? null : $file->getContents();

        if ($contents === null || strlen($contents) > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException("Asset #{$file->id} exceeds the maximum HTTP upload size of 10 MiB.");
        }

        $parts = self::bodyParts($body);

        $parts[] = [
            'name' => $fileField,
            'contents' => $contents,
            'filename' => $file->filename,
        ];

        return $parts;
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @return list<array{name: string, contents: string}>
     */
    private static function bodyParts(array|string|null $body): array
    {
        if (is_string($body) && trim($body) !== '') {
            $decoded = json_decode($body, associative: true);

            if (!is_array($decoded) || array_is_list($decoded)) {
                return [['name' => 'body', 'contents' => $body]];
            }

            $body = $decoded;
        }

        if (!is_array($body)) {
            return [];
        }

        return array_map(
            static fn(string|int $key, mixed $value): array => [
                'name' => (string) $key,
                'contents' => is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value),
            ],
            array_keys($body),
            $body,
        );
    }
}
