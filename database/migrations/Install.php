<?php

declare(strict_types=1);

use aodihis\craftpipeline\Database\Table;
use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create(Table::PIPELINES, static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('enabled')->default(true);
            $table->json('steps');
            $table->unsignedSmallInteger('version')->default(1);
            $table->dateTime('pausedAt')->nullable();
            $table->text('pausedReason')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->unique();
        });

        Schema::create(Table::TRIGGERS, static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pipelineId')->constrained(Table::PIPELINES)->cascadeOnDelete();
            $table->string('handle');
            $table->string('type');
            $table->json('settings')->nullable();
            $table->dateTime('nextRunAt')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid');
            $table->unique(['pipelineId', 'handle']);
            $table->index(['type', 'nextRunAt']);
        });

        Schema::create(Table::RUNS, static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pipelineId')->constrained(Table::PIPELINES)->cascadeOnDelete();
            $table->foreignId('triggerId')->nullable()->constrained(Table::TRIGGERS)->nullOnDelete();
            $table->dateTime('scheduledFor')->nullable();
            $table->uuid('chainId')->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->boolean('dryRun')->default(false);
            $table->string('status');
            $table->unsignedBigInteger('entryId')->nullable();
            $table->unsignedInteger('siteId')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('startedAt')->nullable();
            $table->dateTime('finishedAt')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->unique();
            $table->unique(['triggerId', 'scheduledFor']);
            $table->index('dateCreated');
            $table->index(['pipelineId', 'dateCreated']);
            $table->index(['pipelineId', 'status', 'entryId']);
            $table->index(['pipelineId', 'id']);
            $table->index(['status', 'id']);
        });

        Schema::create(Table::RUN_STEPS, static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('runId')->constrained(Table::RUNS)->cascadeOnDelete();
            $table->string('handle');
            $table->unsignedInteger('position')->default(0);
            $table->string('status')->nullable();
            $table->unsignedInteger('tokens')->nullable();
            $table->unsignedInteger('durationMs')->nullable();
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid');
            $table->index(['runId', 'position', 'id']);
            $table->index('dateCreated');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Table::RUN_STEPS);
        Schema::dropIfExists(Table::RUNS);
        Schema::dropIfExists(Table::TRIGGERS);
        Schema::dropIfExists(Table::PIPELINES);
    }
};
