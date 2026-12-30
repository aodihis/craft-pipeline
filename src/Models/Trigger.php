<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One way a pipeline starts.
 *
 * @property string $handle
 * @property TriggerType|string $type
 * @property array<string, mixed>|null $settings
 */
class Trigger extends BaseModel
{
    use HasUid;

    #[Override]
    protected $table = Table::TRIGGERS;

    #[Override]
    protected static function booted(): void
    {
        static::creating(static function (self $trigger): void {
            $type = $trigger->type;

            if (is_string($trigger->handle) && $trigger->handle !== '' || $type === null || $type === '') {
                return;
            }

            $existing = $trigger->pipelineId !== null
                ? self::query()->where('pipelineId', $trigger->pipelineId)->pluck('handle')->all()
                : [];

            $steps = $trigger->pipelineId !== null ? $trigger->pipeline->steps ?? [] : [];
            $stepHandles = array_values(array_filter(array_column($steps, 'handle'), is_string(...)));

            $baseHandle = $type instanceof TriggerType ? $type->defaultHandle() : NodeDefinition::handleFor($type);

            $trigger->handle = NodeDefinition::uniqueHandle($baseHandle, [...$existing, ...$stepHandles]);
        });
    }

    public function typeValue(): string
    {
        return $this->type instanceof TriggerType ? $this->type->value : (string) $this->type;
    }

    /** @return Attribute<TriggerType|string|null, TriggerType|string|null> */
    protected function type(): Attribute
    {
        return Attribute::make(
            get: static fn(mixed $value): TriggerType|string|null => is_string($value)
                ? TriggerType::tryFrom($value) ?? $value
                : $value,
            set: static fn(TriggerType|string|null $value): ?string => $value instanceof TriggerType
                ? $value->value
                : $value,
        );
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'nextRunAt' => 'datetime',
        ];
    }

    /** @return BelongsTo<Pipeline, $this> */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class, 'pipelineId');
    }
}
