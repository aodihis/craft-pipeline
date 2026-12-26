<?php

declare(strict_types=1);

use aodihis\craftpipeline\Database\Table;
use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn(Table::RUNS, 'siteId')) {
            Schema::table(Table::RUNS, static function (Blueprint $table): void {
                $table->unsignedInteger('siteId')->nullable()->after('entryId');
            });
        }

        if (Schema::hasColumn(Table::PIPELINES, 'limits')) {
            Schema::table(Table::PIPELINES, static function (Blueprint $table): void {
                $table->dropColumn('limits');
            });
        }

        Schema::table(Table::RUN_STEPS, static function (Blueprint $table): void {
            $table->unsignedInteger('position')->default(0)->change();
            $table->index(['runId', 'position', 'id']);
            $table->index('dateCreated');
        });

        Schema::table(Table::PIPELINES, static function (Blueprint $table): void {
            $table->unique('uid');
        });

        Schema::table(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->index(['type', 'nextRunAt']);
        });

        Schema::table(Table::RUNS, static function (Blueprint $table): void {
            $table->unique('uid');
            $table->index(['pipelineId', 'status', 'entryId']);
            $table->index(['pipelineId', 'id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table(Table::RUN_STEPS, static function (Blueprint $table): void {
            $table->dropIndex(['runId', 'position', 'id']);
            $table->dropIndex(['dateCreated']);
        });

        Schema::table(Table::PIPELINES, static function (Blueprint $table): void {
            $table->dropUnique(['uid']);
        });

        Schema::table(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->dropIndex(['type', 'nextRunAt']);
        });

        Schema::table(Table::RUNS, static function (Blueprint $table): void {
            $table->dropUnique(['uid']);
            $table->dropIndex(['pipelineId', 'status', 'entryId']);
            $table->dropIndex(['pipelineId', 'id']);
            $table->dropIndex(['status', 'id']);

            if (Schema::hasColumn(Table::RUNS, 'siteId')) {
                $table->dropColumn('siteId');
            }
        });
    }
};
