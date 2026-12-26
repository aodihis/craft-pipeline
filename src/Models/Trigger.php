<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One way a pipeline starts.
 *
 * @property string $handle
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
            if (is_string($trigger->handle) && $trigger->handle !== '' || !$trigger->type instanceof TriggerType) {
                return;
            }

            $existing = $trigger->pipelineId !== null
                ? self::query()->where('pipelineId', $trigger->pipelineId)->pluck('handle')->all()
                : [];

            $steps = $trigger->pipelineId !== null ? $trigger->pipeline->steps ?? [] : [];
            $stepHandles = array_values(array_filter(array_column($steps, 'handle'), is_string(...)));

            $trigger->handle = NodeDefinition::uniqueHandle(
                $trigger->type->defaultHandle(),
                [...$existing, ...$stepHandles],
            );
        });
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => TriggerType::class,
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
