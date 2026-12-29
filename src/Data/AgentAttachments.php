<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Asset\Elements\Asset;
use InvalidArgumentException;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\File;
use Laravel\Ai\Files\Image;

/**
 * Resolves Craft asset IDs into Laravel AI image and document attachments.
 */
final class AgentAttachments
{
    private const int MAX_FILES = 5;

    private const int MAX_BYTES = 10_485_760;

    /**
     * @param list<File> $attachments
     * @return array<string, mixed>
     */
    public static function skipAiOutput(string $prompt, string $instructions, array $attachments): array
    {
        $output = [
            'dryRun' => true,
            'skippedAi' => true,
            'prompt' => $prompt,
            'instructions' => $instructions,
            'text' => '',
        ];

        if ($attachments !== []) {
            $output['attachments'] = count($attachments);
        }

        return $output;
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<File>
     */
    public static function resolve(array $settings, RunContext $context, Twig $twig): array
    {
        $ids = self::assetIds($settings['attachments'] ?? null, $context, $twig);

        if ($ids === []) {
            return [];
        }

        if (count($ids) > self::MAX_FILES) {
            throw new InvalidArgumentException('Agent supports at most ' . self::MAX_FILES . ' attachments.');
        }

        /** @var list<Asset> $assets */
        $assets = Asset::find()->id($ids)->status(null)->all();
        $byId = [];

        foreach ($assets as $asset) {
            $byId[(int) $asset->id] = $asset;
        }

        return array_map(static fn(int $id): File => self::toFile(
            $byId[$id] ?? throw new InvalidArgumentException("Attachment asset #{$id} was not found."),
        ), $ids);
    }

    /** @return list<int> */
    private static function assetIds(mixed $setting, RunContext $context, Twig $twig): array
    {
        if (is_string($setting)) {
            $trimmed = trim($setting);

            if ($trimmed === '') {
                return [];
            }

            $setting = $twig->render($trimmed, $context);
        }

        return array_values(array_unique(FieldValueCast::toIds($setting)));
    }

    private static function toFile(Asset $asset): File
    {
        $contents = (int) $asset->size > self::MAX_BYTES ? null : $asset->getContents();

        if ($contents === null || strlen($contents) > self::MAX_BYTES) {
            throw new InvalidArgumentException("Attachment \"{$asset->filename}\" exceeds the 10 MiB limit.");
        }

        $mime = $asset->getMimeType() ?? 'application/octet-stream';
        $encoded = base64_encode($contents);

        return str_starts_with(strtolower($mime), 'image/')
            ? Image::fromBase64($encoded, $mime)
            : Document::fromBase64($encoded, $mime)->as($asset->filename);
    }
}
