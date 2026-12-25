<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Database\Table;
use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Override;

/**
 * Triggers and an ordered list of steps.
 *
 * @property list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
 * @property int $version
 */
class Pipeline extends BaseModel
{
    use HasUid;

    public const int SCHEMA_VERSION = 1;

    #[Override]
    protected $table = Table::PIPELINES;

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'enabled' => 'bool',
            'steps' => 'array',
            'limits' => 'array',
            'version' => 'int',
            'pausedAt' => 'datetime',
        ];
    }

    /** @return HasMany<Trigger, $this> */
    public function triggers(): HasMany
    {
        return $this->hasMany(Trigger::class, 'pipelineId')->orderBy('id');
    }

    /** @return HasMany<Run, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class, 'pipelineId');
    }

    /** @return HasOne<Run, $this> */
    public function latestRun(): HasOne
    {
        return $this->hasOne(Run::class, 'pipelineId')->latestOfMany('id');
    }
}
