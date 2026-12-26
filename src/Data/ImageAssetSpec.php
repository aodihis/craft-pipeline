<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Asset\AssetsHelper;
use InvalidArgumentException;

/**
 * Validated asset destination and filename settings for an AI image step.
 */
final readonly class ImageAssetSpec
{
    private const array FORMAT_ALIASES = [
        'png' => 'png',
        'jpg' => 'jpg',
        'jpeg' => 'jpg',
        'webp' => 'webp',
    ];

    public const array FORMAT_MIME = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    private const array MIME_FORMAT = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function __construct(
        public string $folder,
        public string $rawFilename,
        public ?string $format,
    ) {}

    /**
     * @param array<string, mixed> $settings
     */
    public static function fromSettings(array $settings, Twig $twig, RunContext $context): self
    {
        $folder = is_string($settings['folder'] ?? null) ? $twig->render($settings['folder'], $context) : '';
        $filename = is_string($settings['filename'] ?? null) ? $twig->render($settings['filename'], $context) : '';

        return new self(
            folder: self::normalizeFolder($folder),
            rawFilename: $filename,
            format: self::parseFormat($settings['filenameFormat'] ?? null),
        );
    }

    public static function formatFromMime(string $mime): string
    {
        $base = trim(explode(separator: ';', string: strtolower($mime))[0]);

        return self::MIME_FORMAT[$base] ?? 'png';
    }

    public function filenameFor(string $format): string
    {
        $name = str_replace(search: ['/', '\\'], replace: '-', subject: trim($this->rawFilename));
        $stripped = preg_replace('/\.(?:png|jpe?g|webp)$/i', replacement: '', subject: $name) ?? $name;
        $base = trim($stripped, characters: " .\t\n\r\0\x0B");
        $prepared = AssetsHelper::prepareAssetName(($base !== '' ? $base : 'ai-image') . ".{$format}");
        $stem = pathinfo($prepared, flags: PATHINFO_FILENAME);

        return ($stem !== '' ? $stem : 'ai-image') . ".{$format}";
    }

    private static function normalizeFolder(string $raw): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            throw new InvalidArgumentException('Folder path contains invalid characters.');
        }

        $normalized = trim(str_replace(search: '\\', replace: '/', subject: trim($raw)), characters: '/');

        $segments = array_values(array_filter(
            explode(separator: '/', string: $normalized),
            static fn(string $part): bool => $part !== '',
        ));

        if (array_intersect(['.', '..'], $segments) !== []) {
            throw new InvalidArgumentException('Folder path cannot contain relative segments.');
        }

        return implode(separator: '/', array: $segments);
    }

    private static function parseFormat(mixed $value): ?string
    {
        $raw = is_string($value) ? trim($value) : '';
        $normalized = strtolower($raw);

        if ($normalized === '' || $normalized === 'auto') {
            return null;
        }

        return self::FORMAT_ALIASES[$normalized] ?? throw new InvalidArgumentException(
            "Unsupported image format: {$raw}.",
        );
    }
}
