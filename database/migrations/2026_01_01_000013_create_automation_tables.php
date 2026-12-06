<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('task_list_id')->nullable()->constrained('task_lists')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->string('trigger_event', 50);
            $table->json('trigger_conditions')->nullable();
            $table->string('action_type', 50);
            $table->json('action_payload')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(
                ['workspace_id', 'is_active', 'trigger_event', 'task_list_id'],
                'automations_ws_active_trigger_list_idx'
            );
        });

        Schema::create('task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('frequency', 20);
            $table->unsignedInteger('interval')->default(1);
            $table->json('days_of_week')->nullable();
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->timestamp('next_run_at')->index();
            $table->timestamp('last_run_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('task_id', 'task_recurrences_task_unique');
            $table->index(['is_active', 'next_run_at'], 'task_recurrences_active_next_run_idx');
            $table->index(['workspace_id', 'is_active'], 'task_recurrences_ws_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_recurrences');
        Schema::dropIfExists('automations');
    }
};
