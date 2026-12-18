<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A trigger and an ordered list of steps.
 *
 * @property list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
 */
class Pipeline extends BaseModel
{
    use HasUid;

    #[Override]
    protected $table = Table::PIPELINES;

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'enabled' => 'bool',
            'trigger' => TriggerType::class,
            'triggerSettings' => 'array',
            'steps' => 'array',
            'limits' => 'array',
        ];
    }

    /** @return HasMany<Run, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class, 'pipelineId');
    }
}
