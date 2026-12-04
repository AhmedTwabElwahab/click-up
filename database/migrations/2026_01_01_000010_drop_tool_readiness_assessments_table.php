<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tool_readiness_assessments');
    }

    public function down(): void
    {
        if (! Schema::hasTable('tool_readiness_assessments')) {
            Schema::create('tool_readiness_assessments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('school_name');
                $table->json('payload');
                $table->decimal('readiness_score', 5, 2)->default(0);
                $table->timestamps();
                $table->index(['workspace_id', 'created_at']);
            });
        }
    }
};
