<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\ImageAssetSpec;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Data\VolumeFolder;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Asset\Folders;
use CraftCms\Cms\Asset\Validation\AssetRules;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Image\Images;
use CraftCms\Cms\Support\Facades\Path;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Laravel\Ai\Responses\Data\GeneratedImage;
use RuntimeException;
use Throwable;

/**
 * Resolves asset locations and saves generated images as Craft assets.
 */
#[Scoped]
final class AssetWriter
{
    public function __construct(
        private readonly Volumes $volumes,
        private readonly Folders $folders,
        private readonly Elements $elements,
        private readonly Container $container,
    ) {}

    public function resolveVolume(mixed $value): Volume
    {
        $id = FieldValueCast::positiveInt($value);

        $volume = match (true) {
            $id !== null => $this->volumes->getVolumeById($id),
            is_string($value) && trim($value) !== '' => $this->volumes->getVolumeByHandle(trim($value)),
            default => null,
        };

        if ($volume === null) {
            throw new InvalidArgumentException('Asset volume is required and must exist.');
        }

        return $volume;
    }

    public function save(Volume $volume, ImageAssetSpec $spec, GeneratedImage $image): Asset
    {
        $sourceFormat = ImageAssetSpec::formatFromMime($image->mime());
        $targetFormat = $spec->format ?? $sourceFormat;
        $folder = $this->resolveFolder($volume, $spec->folder);
        [$uploadPath, $tempFiles] = $this->stageImage($image->content(), $sourceFormat, $targetFormat);

        try {
            $asset = new Asset();
            $asset->tempFilePath = $uploadPath;
            $asset->setFilename($spec->filenameFor($targetFormat));
            $asset->setMimeType(ImageAssetSpec::FORMAT_MIME[$targetFormat]);
            $asset->newFolderId = $folder->id;
            $asset->setVolumeId($volume->id);
            $asset->avoidFilenameConflicts = true;
            $asset->ruleset->useScenario(AssetRules::SCENARIO_CREATE);

            if (!$this->elements->saveElement($asset)) {
                $errors = implode(separator: ' ', array: $asset->errors()->all());

                throw new RuntimeException(
                    $errors !== '' ? "Failed to save asset: {$errors}" : 'Failed to save asset.',
                );
            }

            return $asset;
        } finally {
            $this->cleanupFiles($tempFiles);
        }
    }

    private function resolveFolder(Volume $volume, string $folderPath): VolumeFolder
    {
        $folder = $folderPath !== ''
            ? $this->folders->ensureFolderByFullPathAndVolume($folderPath, $volume, justRecord: false)
            : $this->folders->getRootFolderByVolumeId($volume->id);

        if ($folder === null) {
            throw new RuntimeException("Root folder not found for volume {$volume->handle}.");
        }

        return $folder;
    }

    /**
     * @return array{string, list<string>}
     */
    private function stageImage(string $content, string $sourceFormat, string $targetFormat): array
    {
        $sourcePath = $this->tempFilePath($sourceFormat);

        if (file_put_contents($sourcePath, $content) === false) {
            throw new RuntimeException('Failed to write generated image to temporary file.');
        }

        if ($targetFormat === $sourceFormat) {
            return [$sourcePath, [$sourcePath]];
        }

        $convertedPath = $this->tempFilePath($targetFormat);

        try {
            $this->container->make(Images::class)->loadImage($sourcePath)->saveAs($convertedPath);
        } catch (Throwable $exception) {
            $this->cleanupFiles([$sourcePath, $convertedPath]);

            throw $exception;
        }

        return [$convertedPath, [$sourcePath, $convertedPath]];
    }

    private function tempFilePath(string $extension): string
    {
        $dir = Path::temp();

        if (!is_dir($dir)) {
            mkdir($dir, permissions: 0o775, recursive: true);
        }

        return $dir . DIRECTORY_SEPARATOR . 'pipe-img-' . bin2hex(random_bytes(length: 8)) . '.' . $extension;
    }

    /**
     * @param list<string> $paths
     */
    private function cleanupFiles(array $paths): void
    {
        foreach (array_filter($paths, is_file(...)) as $path) {
            unlink($path);
        }
    }
}
