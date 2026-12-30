<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Exceptions\PipelineConflict;
use aodihis\craftpipeline\Exceptions\UnknownStep;
use aodihis\craftpipeline\Steps\CustomStep;
use Illuminate\Container\Attributes\Singleton;
use InvalidArgumentException;
use ReflectionClass;

/**
 * The step types a pipeline can use. Plugins and sites add their own.
 */
#[Singleton]
final class Steps
{
    /** @var array<string, class-string<Step>> */
    private array $types = [];

    /** @var array<string, true> */
    private array $builtIn = [];

    /** @param class-string<Step> ...$classes */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            if (!is_subclass_of($class, Step::class) || !new ReflectionClass($class)->isInstantiable()) {
                throw new InvalidArgumentException(
                    "Step class {$class} must be a concrete class implementing " . Step::class . '.',
                );
            }

            $type = $class::type();

            if (trim($type) === '') {
                throw new InvalidArgumentException("Step class {$class} must declare a non-empty type.");
            }

            $this->types[$type] = $class;
        }
    }

    /**
     * Registers built-in steps whose editor UI is bundled with the plugin.
     *
     * @param class-string<Step> ...$classes
     */
    public function registerBuiltIn(string ...$classes): void
    {
        $this->register(...$classes);

        foreach ($classes as $class) {
            $this->builtIn[$class::type()] = true;
        }
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->types);
    }

    public function make(string $type): Step
    {
        $class = $this->types[$type] ?? throw UnknownStep::forType($type);

        return app($class);
    }

    /**
     * Returns editor definitions for custom (non-built-in) registered steps.
     *
     * @return list<array{
     *     type: string,
     *     label: string,
     *     icon: string,
     *     group: string,
     *     about: string,
     *     fields: list<array{
     *         key: string,
     *         label: string,
     *         type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *         options?: list<array{value: string, label: string}>,
     *         optional?: bool,
     *         plain?: bool,
     *         editor?: 'expression'|'template',
     *         help?: string,
     *     }>,
     *     outputs: list<string>,
     * }>
     */
    public function customDefinitions(): array
    {
        $definitions = [];

        foreach ($this->types as $type => $class) {
            if (array_key_exists($type, $this->builtIn)) {
                continue;
            }

            $source = is_subclass_of($class, CustomStep::class) ? $class : CustomStep::class;

            $definitions[] = [
                'type' => $type,
                'label' => $class::label(),
                'icon' => $source::icon(),
                'group' => $source::group(),
                'about' => $source::about(),
                'fields' => array_values($source::fields()),
                'outputs' => array_values($source::outputs()),
            ];
        }

        return $definitions;
    }

    /**
     * Runs save-time custom step validation and throws PipelineConflict on the first invalid step.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    public function validateAll(array $steps): void
    {
        foreach ($steps as $index => $step) {
            $class = $this->types[$step['type']] ?? null;

            if ($class === null || !is_subclass_of($class, CustomStep::class)) {
                continue;
            }

            $error = $class::validateSettings($step['settings']);

            if ($error !== null && trim($error) !== '') {
                throw new PipelineConflict('steps.' . $index, trim($error));
            }
        }
    }
}
