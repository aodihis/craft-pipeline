<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Exceptions\UnknownStep;
use Illuminate\Container\Attributes\Singleton;

/**
 * The step types a pipeline can use. Plugins and sites add their own.
 */
#[Singleton]
final class Steps
{
    /** @var array<string, class-string<Step>> */
    private array $types = [];

    /** @param class-string<Step> $class */
    public function register(string $class): void
    {
        $this->types[$class::type()] = $class;
    }

    public function make(string $type): Step
    {
        $class = $this->types[$type] ?? throw UnknownStep::forType($type);

        return app($class);
    }

    /** @return array<string, string> Labels keyed by type. */
    public function labels(): array
    {
        return array_map(static fn(string $class): string => $class::label(), $this->types);
    }
}
