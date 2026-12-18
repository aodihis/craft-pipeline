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
            $table->string('trigger');
            $table->json('triggerSettings')->nullable();
            $table->json('steps');
            $table->json('limits')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid');
        });

        Schema::create(Table::RUNS, static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pipelineId')->constrained(Table::PIPELINES)->cascadeOnDelete();
            $table->string('status');
            $table->unsignedBigInteger('entryId')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('startedAt')->nullable();
            $table->dateTime('finishedAt')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid');
        });

        Schema::create(Table::RUN_STEPS, static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('runId')->constrained(Table::RUNS)->cascadeOnDelete();
            $table->string('handle');
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Table::RUN_STEPS);
        Schema::dropIfExists(Table::RUNS);
        Schema::dropIfExists(Table::PIPELINES);
    }
};
