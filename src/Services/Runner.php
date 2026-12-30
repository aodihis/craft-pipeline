<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\CraftLookup;
use aodihis\craftpipeline\Data\HttpSettingsRedactor;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Data\RunTriggerPayload;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Enums\DryRunMode;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Events\RunFailed;
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Container\Attributes\Scoped;
use RuntimeException;
use Throwable;

/**
 * Runs a pipeline's steps in order and records each one.
 */
#[Scoped]
final class Runner
{
    public function __construct(
        private readonly Steps $steps,
        private readonly CircuitBreaker $breaker,
        private readonly LoopRunner $loops,
        private readonly RunResumer $resumer,
        private readonly Twig $twig,
    ) {}

    public function run(
        Trigger $trigger,
        ?int $entryId = null,
        ?Run $run = null,
        ?Run $resumeFrom = null,
        ?int $siteId = null,
    ): Run {
        $chain = Chain::fromContext()?->next() ?? Chain::start($run?->chainId);
        $started = $this->startRun($trigger, $chain, $entryId, $run, $siteId);

        return $this->execute($trigger, $started, $chain, $resumeFrom);
    }

    /** @param array<string, mixed> $triggerPayload */
    public function dryRun(
        Trigger $trigger,
        ?int $entryId = null,
        ?int $siteId = null,
        DryRunMode $mode = DryRunMode::Live,
        array $triggerPayload = [],
    ): Run {
        $chain = Chain::fromContext()?->next() ?? Chain::start(null);

        $started = $trigger
            ->pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'dryRun' => true,
                'status' => RunStatus::Running,
                'entryId' => $entryId,
                'siteId' => $siteId,
                'chainId' => $chain->id,
                'depth' => $chain->depth,
                'startedAt' => now(),
            ]);

        $started->withTriggerPayload($triggerPayload);

        return $this->execute($trigger, $started, $chain, mode: $mode);
    }

    private function execute(
        Trigger $trigger,
        Run $run,
        Chain $chain,
        ?Run $resumeFrom = null,
        DryRunMode $mode = DryRunMode::Live,
    ): Run {
        $pipeline = $trigger->pipeline;
        $previous = Chain::fromContext();
        $entry = $run->entryId !== null ? CraftLookup::runEntry($run->entryId, $run->siteId) : null;

        $context = new RunContext(
            $trigger->type,
            $run->entryId,
            $entry,
            $run->startedAt,
            $run->dryRun,
        )->withTriggerHandle($trigger->handle);

        $context->skipAi = $mode === DryRunMode::SkipAi;

        $chain->writeToContext();

        try {
            $context->triggerData = RunTriggerPayload::hydrate($run, $trigger);

            $sequence = $resumeFrom !== null
                ? $this->resumer->seed($run, $context, $pipeline->steps, $resumeFrom) ?? throw new RuntimeException(
                    'Failed step no longer exists in the pipeline.',
                )
                : 0;

            $stepsToRun = array_slice($pipeline->steps, $sequence);

            $this->loops->runSteps($context, $stepsToRun, function (array $definition) use (
                $run,
                $context,
                &$sequence,
            ): array {
                $output = $this->runStep($run, $context, $definition, $sequence);
                $sequence++;

                return $output;
            });

            $run->update(['status' => RunStatus::Succeeded, 'finishedAt' => now()]);
        } catch (Throwable $exception) {
            $run->update(['status' => RunStatus::Failed, 'error' => $exception->getMessage(), 'finishedAt' => now()]);

            if (!$run->dryRun) {
                event(new RunFailed($pipeline, $run, $exception->getMessage()));
                $this->breaker->recordFailure($pipeline);
            }
        } finally {
            Chain::restoreContext($previous);
            TargetLock::releaseForRun($run);
        }

        return $run;
    }

    private function startRun(Trigger $trigger, Chain $chain, ?int $entryId, ?Run $run, ?int $siteId): Run
    {
        if ($run === null) {
            return $trigger
                ->pipeline
                ->runs()
                ->create([
                    'triggerId' => $trigger->id,
                    'dryRun' => false,
                    'status' => RunStatus::Running,
                    'entryId' => $entryId,
                    'siteId' => $siteId,
                    'chainId' => $chain->id,
                    'depth' => $chain->depth,
                    'startedAt' => now(),
                ]);
        }

        $run->update([
            'status' => RunStatus::Running,
            'siteId' => $run->siteId ?? $siteId,
            'chainId' => $run->chainId ?? $chain->id,
            'depth' => max($run->depth, $chain->depth),
            'startedAt' => $run->startedAt ?? now(),
        ]);

        return $run;
    }

    /**
     * @param array{handle: string, type: string, settings: array<string, mixed>} $definition
     * @return array<string, mixed>
     */
    private function runStep(Run $run, RunContext $context, array $definition, int $position): array
    {
        $type = $definition['type'];
        $input = $definition['settings'];

        $record = $run->steps()->create([
            'handle' => $definition['handle'],
            'position' => $position,
            'status' => RunStatus::Running->value,
            'input' => HttpSettingsRedactor::forStep($type, $input),
        ]);

        $record->setRelation('run', $run);
        $started = hrtime(true);

        try {
            [$shouldRun, $input, $output] = $this->invokeStep($record, $context, $type, $input);
        } catch (Throwable $exception) {
            $this->finishStep($record, $context, $started, [
                'status' => RunStatus::Failed->value,
                'input' => HttpSettingsRedactor::forStep($type, $input),
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $context->setOutput($definition['handle'], $output, $type);
        $this->finishStep($record, $context, $started, [
            'status' => $shouldRun ? RunStatus::Succeeded->value : 'skipped',
            'input' => HttpSettingsRedactor::forStep($type, $input),
            'output' => $output,
        ]);

        return $output;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: bool, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    private function invokeStep(RunStep $record, RunContext $context, string $type, array $input): array
    {
        $step = $this->steps->make($type);
        $executing = new StepExecuting($record, $step, $context, $input);
        $shouldRun = $executing->dispatch($this->twig);
        $settings = $executing->settings;

        if (!$shouldRun) {
            return [false, $settings, ['skipped' => true]];
        }

        $executed = new StepExecuted($record, $step, $context, $settings, $step->run($context, $settings));
        $executed->dispatch();

        return [true, $settings, $executed->output];
    }

    /** @param array<string, mixed> $attributes */
    private function finishStep(RunStep $record, RunContext $context, int $startedNs, array $attributes): void
    {
        $tokens = $context->takeTokens();

        $payload = [
            ...$attributes,
            'durationMs' => (int) max(0, round((hrtime(true) - $startedNs) / 1_000_000)),
        ];

        if ($tokens !== null) {
            $payload['tokens'] = $tokens;
        }

        $record->update($payload);
    }
}
