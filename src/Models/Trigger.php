<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One way a pipeline starts.
 *
 * @property array<string, mixed>|null $settings
 */
class Trigger extends BaseModel
{
    use HasUid;

    #[Override]
    protected $table = Table::TRIGGERS;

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
