<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('name');
            $table->string('cost_center', 50);
            $table->string('acc_number', 64);
            $table->timestamps();

            $table->index(['workspace_id', 'name']);
        });

        Schema::create('tool_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->string('device_number', 64);
            $table->timestamps();

            $table->unique(['workspace_id', 'device_number']);
            $table->index(['workspace_id', 'branch_id']);
        });

        Schema::create('tool_cashier_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->unsignedBigInteger('external_user_id');
            $table->string('cashier_number', 50);
            $table->timestamps();

            $table->unique(['workspace_id', 'external_user_id']);
            $table->index(['workspace_id', 'branch_id']);
        });

        Schema::create('tool_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('tool_devices')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('transaction_date');
            $table->timestamps();

            $table->index(['workspace_id', 'transaction_date']);
            $table->index(['workspace_id', 'branch_id', 'transaction_date']);
        });

        Schema::create('tool_cashier_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->string('cashier_number', 50);
            $table->decimal('cash_value', 12, 2)->default(0);
            $table->decimal('network_value', 12, 2)->default(0);
            $table->decimal('sales_return', 12, 2)->default(0);
            $table->string('bond_number', 64)->nullable();
            $table->date('input_date');
            $table->timestamps();

            $table->index(['workspace_id', 'input_date']);
            $table->index(['workspace_id', 'branch_id', 'input_date']);
        });

        Schema::create('tool_cashier_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->unsignedBigInteger('external_user_id')->nullable();
            $table->string('cashier_number', 50);
            $table->decimal('balance', 15, 2)->default(0);
            $table->date('audit_date');
            $table->timestamps();

            $table->index(['workspace_id', 'audit_date']);
            $table->index(['workspace_id', 'branch_id', 'audit_date']);
        });

        Schema::create('tool_accounting_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('entry_type', 20); // network | cash
            $table->string('account_number', 64);
            $table->string('analytical_account', 64)->nullable();
            $table->string('description')->nullable();
            $table->decimal('debit_local', 15, 2)->default(0);
            $table->decimal('credit_local', 15, 2)->default(0);
            $table->string('currency', 10)->default('SAR');
            $table->string('cost_center', 50)->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'entry_type', 'due_date']);
        });

        Schema::create('tool_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('key', 80);
            $table->string('name');
            $table->string('category', 50)->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'key']);
        });

        Schema::create('tool_branch_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tool_branches')->cascadeOnDelete();
            $table->foreignId('metric_id')->constrained('tool_metrics')->cascadeOnDelete();
            $table->date('metric_date');
            $table->decimal('value', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'branch_id', 'metric_id', 'metric_date'], 'tbm_ws_br_met_date_unique');
            $table->index(['workspace_id', 'metric_date']);
        });

        Schema::create('tool_readiness_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('school_name');
            $table->json('payload');
            $table->decimal('readiness_score', 5, 2)->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_readiness_assessments');
        Schema::dropIfExists('tool_branch_metrics');
        Schema::dropIfExists('tool_metrics');
        Schema::dropIfExists('tool_accounting_entries');
        Schema::dropIfExists('tool_cashier_audits');
        Schema::dropIfExists('tool_cashier_inputs');
        Schema::dropIfExists('tool_transactions');
        Schema::dropIfExists('tool_cashier_users');
        Schema::dropIfExists('tool_devices');
        Schema::dropIfExists('tool_branches');
    }
};
