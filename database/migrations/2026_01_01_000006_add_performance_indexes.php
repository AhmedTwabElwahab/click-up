<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_comments', function (Blueprint $table) {
            $table->index(['workspace_id', 'is_resolved', 'assigned_to'], 'task_comments_ws_unresolved_idx');
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->index(['workspace_id', 'task_id'], 'attachments_ws_task_idx');
        });
    }

    public function down(): void
    {
        Schema::table('task_comments', function (Blueprint $table) {
            $table->dropIndex('task_comments_ws_unresolved_idx');
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex('attachments_ws_task_idx');
        });
    }
};
