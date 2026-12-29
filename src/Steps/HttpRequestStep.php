<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\AssetLookup;
use aodihis\craftpipeline\Data\HttpClient;
use aodihis\craftpipeline\Data\HttpRequestOptions;
use aodihis\craftpipeline\Data\HttpRequestSpec;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Asset\Elements\Asset;
use RuntimeException;
use Throwable;

/**
 * Sends an HTTP request built from Twig templates and environment-backed headers.
 */
final class HttpRequestStep extends BaseStep
{
    private const int MAX_RESPONSE_BYTES = 2_097_152;

    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'httpRequest';
    }

    public static function label(): string
    {
        return 'HTTP request';
    }

    public function run(RunContext $context, array $settings): array
    {
        $spec = HttpRequestSpec::fromSettings($settings, $context, $this->twig);
        $body = HttpRequestOptions::resolveBody($settings['body'] ?? null, $context, $this->twig);
        $file = AssetLookup::resolveOptional($settings['fileAssetId'] ?? null, $context, $this->twig);
        $fileField = is_string($settings['fileField'] ?? null) ? trim($settings['fileField']) : '';
        $fileField = $fileField !== '' ? $fileField : 'file';

        if ($context->dryRun) {
            return self::dryRunPreview($spec, $body, $file, $fileField);
        }

        $maxRedirects = ($settings['followRedirects'] ?? false) === true ? HttpClient::MAX_REDIRECTS : 0;

        try {
            $response = HttpClient::send($spec, $body, $file, $fileField, $maxRedirects);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                str_replace($spec->url, $spec->safeUrl, $exception->getMessage()),
                previous: $exception,
            );
        }

        if (($settings['failOnError'] ?? true) !== false && $response->status() >= 400) {
            throw new RuntimeException("HTTP request failed with status {$response->status()}.");
        }

        $raw = $response->body();

        if (strlen($raw) > self::MAX_RESPONSE_BYTES) {
            throw new RuntimeException('HTTP response exceeded maximum allowed size.');
        }

        $decoded = json_decode($raw, associative: true);

        return [
            'status' => $response->status(),
            'headers' => HttpClient::flattenHeaders($response),
            'body' => json_last_error() === JSON_ERROR_NONE ? $decoded : $raw,
        ];
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @return array<string, mixed>
     */
    private static function dryRunPreview(
        HttpRequestSpec $spec,
        array|string|null $body,
        ?Asset $file,
        string $fileField,
    ): array {
        $preview = [
            'dryRun' => true,
            'method' => $spec->method,
            'url' => $spec->safeUrl,
            'headers' => array_keys($spec->headers),
            'body' => $body,
            'status' => null,
        ];

        if ($file instanceof Asset) {
            $preview['file'] = [
                'assetId' => $file->id,
                'filename' => $file->filename,
                'field' => $fileField,
            ];
        }

        return $preview;
    }
}
