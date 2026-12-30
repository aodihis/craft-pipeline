<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;

/**
 * Resolves and validates RunPipelineStep target pipeline, trigger, entry, site and input.
 */
final readonly class RunPipelineSpec
{
    /** @param array<string, mixed> $input */
    public function __construct(
        public Pipeline $target,
        public Trigger $trigger,
        public ?int $entryId,
        public ?int $siteId,
        public array $input,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function fromSettings(array $settings, RunContext $context, Twig $twig, Pipelines $pipelines): self
    {
        $target = self::resolvePipeline($settings['pipeline'] ?? null, $context, $twig, $pipelines);
        $trigger = self::resolveTrigger($target, $settings['triggerHandle'] ?? null, $context, $twig);
        $entryId = self::resolveOptionalId($settings['entryId'] ?? null, 'Entry ID', $context, $twig);
        $siteId = self::resolveOptionalId($settings['siteId'] ?? null, 'Site ID', $context, $twig);
        $input = RunPipelineInput::resolve($settings['input'] ?? null, $context, $twig);

        return new self($target, $trigger, $entryId, $siteId, $input);
    }

    private static function resolvePipeline(mixed $raw, RunContext $context, Twig $twig, Pipelines $pipelines): Pipeline
    {
        $rendered = match (true) {
            is_int($raw) => (string) $raw,
            is_string($raw) => trim($twig->render($raw, $context)),
            default => '',
        };

        if ($rendered === '') {
            throw new InvalidArgumentException('Target pipeline is required.');
        }

        $id = FieldValueCast::positiveInt($rendered);
        $pipeline = $id !== null ? $pipelines->find($id) : $pipelines->findByUid($rendered);

        return $pipeline ?? throw new InvalidArgumentException("Target pipeline not found: {$rendered}.");
    }

    private static function resolveTrigger(Pipeline $target, mixed $rawHandle, RunContext $context, Twig $twig): Trigger
    {
        $handle = is_string($rawHandle) ? trim($twig->render($rawHandle, $context)) : '';
        $trigger = TriggerSelector::forManualRun($target, $handle !== '' ? ['triggerHandle' => $handle] : []);

        if ($trigger instanceof Trigger) {
            return $trigger;
        }

        throw new InvalidArgumentException(
            $handle !== ''
                ? "Manual trigger \"{$handle}\" was not found on pipeline \"{$target->name}\"."
                : "Target pipeline \"{$target->name}\" has no manual trigger.",
        );
    }

    private static function resolveOptionalId(mixed $raw, string $label, RunContext $context, Twig $twig): ?int
    {
        $rendered = is_string($raw) ? trim($twig->render($raw, $context)) : $raw;

        if (in_array($rendered, [null, ''], strict: true)) {
            return null;
        }

        return (
            FieldValueCast::positiveInt($rendered) ?? throw new InvalidArgumentException(
                "{$label} must be a positive integer.",
            )
        );
    }
}
