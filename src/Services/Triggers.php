<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Contracts\Trigger as TriggerContract;
use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Exceptions\PipelineConflict;
use aodihis\craftpipeline\Exceptions\UnknownTrigger;
use aodihis\craftpipeline\Triggers\CustomTrigger;
use Illuminate\Container\Attributes\Singleton;

/**
 * Registry of built-in and developer-registered custom trigger types.
 */
#[Singleton]
final class Triggers
{
    /** @var array<string, class-string<TriggerContract>> */
    private array $types = [];

    /** @param class-string<TriggerContract> ...$classes */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            $type = CustomTrigger::assertRegistrable($class, $this->types);
            $this->types[$type] = $class;
        }
    }

    /** @return list<string> */
    public function types(): array
    {
        $builtIn = array_map(static fn(TriggerType $case): string => $case->value, TriggerType::cases());

        return [...$builtIn, ...array_keys($this->types)];
    }

    public function has(string $type): bool
    {
        return in_array($type, $this->types(), strict: true);
    }

    public function isCustom(string $type): bool
    {
        return array_key_exists($type, $this->types);
    }

    public function make(string $type): TriggerContract
    {
        $class = $this->types[$type] ?? throw UnknownTrigger::forType($type);

        return app($class);
    }

    public function label(TriggerType|string $type): string
    {
        $builtIn = TriggerType::resolve($type);

        if ($builtIn !== null) {
            return $builtIn->label();
        }

        $class = $this->types[$type] ?? null;

        return $class !== null ? $class::label() : $type;
    }

    public function defaultHandle(TriggerType|string $type): string
    {
        $builtIn = TriggerType::resolve($type);

        if ($builtIn !== null) {
            return $builtIn->defaultHandle();
        }

        $custom = $this->customClass($type);

        return $custom !== null ? $custom::defaultHandle() : NodeDefinition::handleFor($type);
    }

    /**
     * Returns editor definitions for registered custom triggers.
     *
     * @return list<array{
     *     type: string,
     *     label: string,
     *     icon: string,
     *     about: string,
     *     defaultHandle: string,
     *     fields: list<array{
     *         key: string,
     *         label: string,
     *         type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *         options?: list<array{value: string, label: string}>,
     *         optional?: bool,
     *         help?: string,
     *     }>,
     *     outputs: list<string>,
     * }>
     */
    public function customDefinitions(): array
    {
        return array_values(array_map(
            function (string $type, string $class): array {
                $source = $this->customClass($type) ?? CustomTrigger::class;

                return [
                    'type' => $type,
                    'label' => $class::label(),
                    'icon' => $source::icon(),
                    'about' => $source::about(),
                    'defaultHandle' => $this->defaultHandle($type),
                    'fields' => array_values($source::fields()),
                    'outputs' => array_values($source::outputs()),
                ];
            },
            array_keys($this->types),
            array_values($this->types),
        ));
    }

    /**
     * Validates custom trigger settings before saving and throws PipelineConflict on the first error.
     *
     * @param list<array{id: int|null, handle: string, type: TriggerType|string, settings: array<string, mixed>}> $triggers
     */
    public function validateAll(array $triggers): void
    {
        foreach ($triggers as $index => $trigger) {
            $custom = $this->customClass($trigger['type']);

            if ($custom === null) {
                continue;
            }

            $error = trim((string) $custom::validateSettings($trigger['settings']));

            if ($error !== '') {
                throw new PipelineConflict('triggers.' . $index, $error);
            }
        }
    }

    /** @return class-string<CustomTrigger>|null */
    private function customClass(TriggerType|string $type): ?string
    {
        $class = is_string($type) ? $this->types[$type] ?? null : null;

        return $class !== null && is_subclass_of($class, CustomTrigger::class) ? $class : null;
    }
}
