<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Database\Table;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * The record of one step in a run.
 */
class RunStep extends BaseModel
{
    use HasUid;

    #[Override]
    protected $table = Table::RUN_STEPS;

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'input' => 'array',
            'output' => 'array',
        ];
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class, 'runId');
    }
}
