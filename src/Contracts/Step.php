<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Contracts;

use aodihis\craftpipeline\Data\RunContext;

/**
 * A unit of work in a pipeline. Register one with the `Steps` service.
 */
interface Step
{
    public static function type(): string;

    public static function label(): string;

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed> The output later steps can read.
     */
    public function run(RunContext $context, array $settings): array;
}
