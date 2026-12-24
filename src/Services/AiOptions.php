<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use CraftCms\Cms\Ai\Ai;
use CraftCms\Cms\Ai\Enums\Modality;
use CraftCms\Cms\Ai\Settings as AiSettings;
use CraftCms\Cms\Support\Env;
use Illuminate\Container\Attributes\Scoped;
use Laravel\Ai\AiManager;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Throwable;

use function CraftCms\Cms\enum_value;

/**
 * Loads Craft's configured AI providers, models and defaults.
 */
#[Scoped]
final class AiOptions
{
    public function __construct(
        private readonly Ai $ai,
        private readonly AiSettings $settings,
        private readonly AiManager $aiManager,
    ) {}

    /**
     * Returns providers, known models and Craft's defaults for a modality.
     *
     * @return array{
     *     defaultProvider: string|null,
     *     defaultModel: string|null,
     *     providers: list<array{
     *         handle: string,
     *         driver: string|null,
     *         missingKey: bool,
     *         models: list<array{value: string, hint: string}>,
     *     }>,
     * }
     */
    public function forEditor(Modality $modality = Modality::Text): array
    {
        [$defaultProvider, $defaultModel] = $this->defaults($modality);

        $providers = array_map(function (string $handle) use ($modality): array {
            $driver = enum_value(config("ai.providers.{$handle}.driver"));

            return [
                'handle' => $handle,
                'driver' => is_string($driver) ? $driver : null,
                'missingKey' => $this->ai->missingKey($handle),
                'models' => $this->models($handle, $modality),
            ];
        }, $this->ai->providers($modality));

        return [
            'defaultProvider' => $defaultProvider,
            'defaultModel' => $defaultModel,
            'providers' => $providers,
        ];
    }

    /**
     * Resolves a step's provider and model, falling back to Craft's defaults.
     *
     * @return array{string|null, string|null}
     */
    public function resolve(mixed $provider, mixed $model, Modality $modality = Modality::Text): array
    {
        $resolvedProvider = $this->trimmed($provider);
        $resolvedModel = $this->trimmed($model);

        if ($resolvedProvider !== null) {
            return [$resolvedProvider, $resolvedModel];
        }

        [$defaultProvider, $defaultModel] = $this->defaults($modality);

        return [$defaultProvider, $defaultProvider !== null ? $resolvedModel ?? $defaultModel : $resolvedModel];
    }

    private function trimmed(mixed $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return array{string|null, string|null}
     */
    private function defaults(Modality $modality): array
    {
        $default = $this->settings->defaults[$modality->value] ?? [];

        return [
            $this->parsed($default['provider'] ?? null),
            $this->parsed($default['model'] ?? null),
        ];
    }

    /**
     * @return list<array{value: string, hint: string}>
     */
    private function models(string $provider, Modality $modality): array
    {
        try {
            $instance = $this->aiManager->instance($provider);

            $models = match (true) {
                $modality === Modality::Image && $instance instanceof ImageProvider => [
                    'Default' => $instance->defaultImageModel(),
                ],
                $modality === Modality::Text && $instance instanceof TextProvider => [
                    'Default' => $instance->defaultTextModel(),
                    'Cheapest' => $instance->cheapestTextModel(),
                    'Smartest' => $instance->smartestTextModel(),
                ],
                default => [],
            };
        } catch (Throwable) {
            return [];
        }

        $roles = [];

        foreach ($models as $role => $model) {
            $roles[$model][] = $role;
        }

        return array_map(
            static fn(int|string $model, array $modelRoles): array => [
                'value' => (string) $model,
                'hint' => implode(', ', $modelRoles),
            ],
            array_keys($roles),
            array_values($roles),
        );
    }

    private function parsed(mixed $value): ?string
    {
        return $this->trimmed(Env::parse(is_string($value) ? $value : null));
    }
}
