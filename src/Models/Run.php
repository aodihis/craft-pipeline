<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\RunStatus;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * One execution of a pipeline.
 */
class Run extends BaseModel
{
    use HasUid;

    /** @var array<string, mixed> */
    public array $triggerPayload = [];

    /** @param array<string, mixed> $payload */
    public function withTriggerPayload(array $payload): self
    {
        $this->triggerPayload = $payload;

        return $this;
    }

    #[Override]
    protected $table = Table::RUNS;

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'dryRun' => 'bool',
            'status' => RunStatus::class,
            'scheduledFor' => 'datetime',
            'startedAt' => 'datetime',
            'finishedAt' => 'datetime',
        ];
    }

    /** @return BelongsTo<Pipeline, $this> */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class, 'pipelineId');
    }

    /** @return BelongsTo<Trigger, $this> */
    public function trigger(): BelongsTo
    {
        return $this->belongsTo(Trigger::class, 'triggerId');
    }

    /** @return HasMany<RunStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(RunStep::class, 'runId');
    }
}
