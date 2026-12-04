<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TOOL_TABLES = [
        'tool_branches',
        'tool_devices',
        'tool_cashier_users',
        'tool_transactions',
        'tool_cashier_inputs',
        'tool_cashier_audits',
        'tool_accounting_entries',
        'tool_metrics',
        'tool_branch_metrics',
    ];

    public function up(): void
    {
        // 1. Drop workspace_id FKs and workspace-scoped unique constraints first (MySQL requires FK drop before index changes)
        foreach (self::TOOL_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['workspace_id']);
            });
        }

        Schema::table('tool_devices', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'device_number']);
        });
        Schema::table('tool_cashier_users', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'external_user_id']);
        });
        Schema::table('tool_metrics', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'key']);
        });
        Schema::table('tool_branch_metrics', function (Blueprint $table) {
            $table->dropUnique('tbm_ws_br_met_date_unique');
        });

        // 2. Make workspace_id nullable (non-destructive) and add created_by / updated_by user attribution
        foreach (self::TOOL_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('workspace_id')->nullable()->change();
                $table->foreign('workspace_id')->references('id')->on('workspaces')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        // 3. Enforce global uniqueness on shared catalog tables
        Schema::table('tool_devices', function (Blueprint $table) {
            $table->unique('device_number', 'tool_devices_device_number_unique');
        });
        Schema::table('tool_cashier_users', function (Blueprint $table) {
            $table->unique('external_user_id', 'tool_cashier_users_external_user_id_unique');
        });
        Schema::table('tool_metrics', function (Blueprint $table) {
            $table->unique('key', 'tool_metrics_key_unique');
        });
        Schema::table('tool_branch_metrics', function (Blueprint $table) {
            $table->unique(['branch_id', 'metric_id', 'metric_date'], 'tbm_br_met_date_unique');
        });

        // 4. Make activity_logs.workspace_id nullable so global tool actions log cleanly without FK errors
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['workspace_id']);
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('workspace_id')->nullable()->change();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['workspace_id']);
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('workspace_id')->nullable(false)->change();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
        });

        Schema::table('tool_devices', function (Blueprint $table) {
            $table->dropUnique('tool_devices_device_number_unique');
        });
        Schema::table('tool_cashier_users', function (Blueprint $table) {
            $table->dropUnique('tool_cashier_users_external_user_id_unique');
        });
        Schema::table('tool_metrics', function (Blueprint $table) {
            $table->dropUnique('tool_metrics_key_unique');
        });
        Schema::table('tool_branch_metrics', function (Blueprint $table) {
            $table->dropUnique('tbm_br_met_date_unique');
        });

        foreach (self::TOOL_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['workspace_id']);
                $table->dropForeign(['created_by']);
                $table->dropForeign(['updated_by']);
                $table->dropColumn(['created_by', 'updated_by']);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('workspace_id')->nullable(false)->change();
                $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            });
        }

        Schema::table('tool_devices', function (Blueprint $table) {
            $table->unique(['workspace_id', 'device_number']);
        });
        Schema::table('tool_cashier_users', function (Blueprint $table) {
            $table->unique(['workspace_id', 'external_user_id']);
        });
        Schema::table('tool_metrics', function (Blueprint $table) {
            $table->unique(['workspace_id', 'key']);
        });
        Schema::table('tool_branch_metrics', function (Blueprint $table) {
            $table->unique(['workspace_id', 'branch_id', 'metric_id', 'metric_date'], 'tbm_ws_br_met_date_unique');
        });
    }
};
