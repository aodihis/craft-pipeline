<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn(Table::TRIGGERS, 'handle')) {
            return;
        }

        Schema::table(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->string('handle')->default('')->after('pipelineId');
        });

        $usedByPipeline = [];
        $pipelines = DB::table(Table::PIPELINES)->select(['id', 'steps'])->get();

        foreach ($pipelines as $pipeline) {
            $steps = is_string($pipeline->steps) ? json_decode($pipeline->steps, associative: true) : $pipeline->steps;

            if (!is_array($steps)) {
                continue;
            }

            $usedByPipeline[(int) $pipeline->id] = array_values(array_filter(
                array_column($steps, 'handle'),
                is_string(...),
            ));
        }

        $rows = DB::table(Table::TRIGGERS)->orderBy('pipelineId')->orderBy('id')->get();

        foreach ($rows as $row) {
            $pipelineId = (int) $row->pipelineId;
            $type = TriggerType::tryFrom((string) $row->type);
            $base = $type?->defaultHandle() ?? 'trigger';
            $used = $usedByPipeline[$pipelineId] ?? [];
            $handle = NodeDefinition::uniqueHandle($base, $used);
            $usedByPipeline[$pipelineId] = [...$used, $handle];

            DB::table(Table::TRIGGERS)->where('id', $row->id)->update(['handle' => $handle]);
        }

        Schema::table(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->string('handle')->change();
            $table->unique(['pipelineId', 'handle']);
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn(Table::TRIGGERS, 'handle')) {
            return;
        }

        Schema::table(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->index('pipelineId');
            $table->dropUnique(['pipelineId', 'handle']);
            $table->dropColumn('handle');
        });
    }
};
