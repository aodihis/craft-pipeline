<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\PortablePayload;
use aodihis\craftpipeline\Data\PortableRefs;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Container\Attributes\Scoped;
use InvalidArgumentException;
use JsonException;

/**
 * Duplicates pipelines and exports or imports them as portable JSON.
 */
#[Scoped]
final class PipelinePortability
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Steps $steps,
        private readonly Triggers $triggers,
    ) {}

    public function duplicate(Pipeline $pipeline): Pipeline
    {
        $pipeline->loadMissing('triggers');

        $suffix = ' (copy)';
        $name = mb_substr($pipeline->name, start: 0, length: 255 - mb_strlen($suffix)) . $suffix;

        $triggers = $pipeline
            ->triggers
            ->map(static fn(Trigger $trigger): array => [
                'handle' => $trigger->handle,
                'type' => $trigger->typeValue(),
                'settings' => $trigger->settings ?? [],
            ])
            ->values()
            ->all();

        return $this->pipelines->save(null, [
            'name' => $name,
            'enabled' => false,
            'triggers' => $triggers,
            'steps' => $pipeline->steps,
        ]);
    }

    /** @return array<string, mixed> */
    public function export(Pipeline $pipeline): array
    {
        $pipeline->loadMissing('triggers');

        $triggers = $pipeline
            ->triggers
            ->map(static fn(Trigger $trigger): array => [
                'handle' => $trigger->handle,
                'type' => $trigger->typeValue(),
                'settings' => PortableRefs::exportTrigger($trigger->typeValue(), $trigger->settings ?? []),
            ])
            ->values()
            ->all();

        $steps = array_map(static fn(array $step): array => [
            'handle' => $step['handle'],
            'type' => $step['type'],
            'settings' => PortableRefs::exportStep($step['type'], $step['settings'] ?? []),
        ], $pipeline->steps);

        return [
            'format' => PortablePayload::FORMAT,
            'version' => Pipeline::SCHEMA_VERSION,
            'pipeline' => [
                'name' => $pipeline->name,
                'triggers' => $triggers,
                'steps' => $steps,
            ],
        ];
    }

    public function fromJson(string $json): Pipeline
    {
        $parsed = $this->parseJson($json);

        return $this->pipelines->save(null, [
            'name' => $parsed->name,
            'enabled' => false,
            'triggers' => $parsed->triggers,
            'steps' => $parsed->steps,
        ]);
    }

    public function fromJsonEnabled(string $json): Pipeline
    {
        $parsed = $this->parseJson($json);

        return $this->pipelines->save(null, [
            'name' => $parsed->name,
            'enabled' => true,
            'triggers' => $parsed->triggers,
            'steps' => $parsed->steps,
        ]);
    }

    private function parseJson(string $json): PortablePayload
    {
        try {
            $decoded = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'Import file is not valid JSON: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Import JSON must decode to an object.');
        }

        return PortablePayload::fromArray($decoded, $this->steps->types(), $this->triggers->types());
    }
}
