<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\HttpRequestSpec;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Twig;
use Illuminate\Support\Facades\Http;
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
        $body = $this->resolveBody($settings['body'] ?? null, $context);

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'method' => $spec->method,
                'url' => $spec->safeUrl,
                'headers' => array_keys($spec->headers),
                'body' => $body,
                'status' => null,
            ];
        }

        $timeout = Settings::current()->httpTimeoutSeconds;

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(10, $timeout))
                ->withoutRedirecting()
                ->withHeaders($spec->headers)
                ->send($spec->method, $spec->url, $this->requestOptions($body));
        } catch (Throwable $exception) {
            $message = $spec->url !== $spec->safeUrl
                ? str_replace($spec->url, $spec->safeUrl, $exception->getMessage())
                : $exception->getMessage();

            throw new RuntimeException($message, previous: $exception);
        }

        if ($response->status() >= 400) {
            throw new RuntimeException("HTTP request failed with status {$response->status()}.");
        }

        $raw = $response->body();

        if (strlen($raw) > self::MAX_RESPONSE_BYTES) {
            throw new RuntimeException('HTTP response exceeded maximum allowed size.');
        }

        $decoded = json_decode($raw, associative: true);

        return [
            'status' => $response->status(),
            'body' => json_last_error() === JSON_ERROR_NONE ? $decoded : $raw,
        ];
    }

    /** @return array<string, mixed>|string|null */
    private function resolveBody(mixed $value, RunContext $context): array|string|null
    {
        if (is_array($value)) {
            return $this->twig->renderValues($value, $context);
        }

        return is_string($value) && $value !== '' ? $this->twig->render($value, $context) : null;
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @return array<string, mixed>
     */
    private function requestOptions(array|string|null $body): array
    {
        return match (true) {
            is_array($body) => ['json' => $body],
            is_string($body) => ['body' => $body],
            default => [],
        };
    }
}
