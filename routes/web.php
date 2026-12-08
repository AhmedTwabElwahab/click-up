<?php

use App\Domains\Collaboration\Controllers\AttachmentController;
use App\Domains\Collaboration\Controllers\CommentController;
use App\Domains\Hierarchy\Controllers\CustomFieldController;
use App\Domains\Hierarchy\Controllers\FolderController;
use App\Domains\Hierarchy\Controllers\SpaceController;
use App\Domains\Hierarchy\Controllers\StatusController;
use App\Domains\Hierarchy\Controllers\TaskListController;
use App\Domains\Hierarchy\Controllers\WorkspaceMemberController;
use App\Domains\Tasks\Controllers\ListViewDataController;
use App\Domains\Tasks\Controllers\TaskController;
use App\Domains\TimeTracking\Controllers\TimeEntryController;
use App\Domains\Tools\Controllers\AccountingExportController;
use App\Domains\Tools\Controllers\BalanceAuditController;
use App\Domains\Tools\Controllers\BankReconciliationController;
use App\Domains\Tools\Controllers\BranchDirectoryController;
use App\Domains\Tools\Controllers\BranchMetricController;
use App\Domains\Tools\Controllers\CashierInputController;
use App\Domains\Tools\Controllers\ToolsHubController;
use App\Domains\Tools\Controllers\TransactionImportController;
use App\Domains\Tools\Controllers\VendorReconciliationController;
use App\Http\Controllers\AppController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\WorkspaceController;
use App\Shared\Controllers\ActivityLogController;
use Illuminate\Support\Facades\Route;

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-attempts')->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-attempts')->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Workspace creation, switching & Global Tools Suite (authenticated, no workspace isolation on Tools)
Route::middleware(['auth', 'maintenance.access'])->group(function () {
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    // Globally Shared Workspace Tools Suite (Beet Tofer Financial & Retail Ops)
    Route::prefix('tools')->name('tools.')->group(function () {
        Route::get('/', [ToolsHubController::class, 'index'])->name('index');

        // 1. Cashier Inputs
        Route::get('/cashier-inputs', [CashierInputController::class, 'index'])->name('cashier-inputs.index');
        Route::post('/cashier-inputs', [CashierInputController::class, 'store'])->middleware('throttle:workspace-mutations')->name('cashier-inputs.store');
        Route::patch('/cashier-inputs/{cashierInput}', [CashierInputController::class, 'update'])->middleware('throttle:workspace-mutations')->name('cashier-inputs.update');
        Route::delete('/cashier-inputs/{cashierInput}', [CashierInputController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('cashier-inputs.destroy');

        // 2. POS Transaction Import & Al Rajhi Bank Statement Parser / Onyx Commission Export
        Route::get('/transaction-import', [TransactionImportController::class, 'index'])->name('transaction-import.index');
        Route::post('/transaction-import/preview', [TransactionImportController::class, 'preview'])->middleware('throttle:uploads')->name('transaction-import.preview');
        Route::post('/transaction-import/export-commissions', [TransactionImportController::class, 'exportCommissions'])->middleware('throttle:uploads')->name('transaction-import.export-commissions');
        Route::post('/transaction-import/map-device', [TransactionImportController::class, 'mapDevice'])->middleware('throttle:workspace-mutations')->name('transaction-import.map-device');
        Route::post('/transaction-import', [TransactionImportController::class, 'import'])->middleware('throttle:uploads')->name('transaction-import.import');
        Route::delete('/transaction-import/{transaction}', [TransactionImportController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('transaction-import.destroy');

        // 3. Balance Audits (Import + CRUD)
        Route::get('/balance-audits', [BalanceAuditController::class, 'index'])->name('balance-audits.index');
        Route::post('/balance-audits/import', [BalanceAuditController::class, 'import'])->middleware('throttle:uploads')->name('balance-audits.import');
        Route::post('/balance-audits', [BalanceAuditController::class, 'store'])->middleware('throttle:workspace-mutations')->name('balance-audits.store');
        Route::patch('/balance-audits/{cashierAudit}', [BalanceAuditController::class, 'update'])->middleware('throttle:workspace-mutations')->name('balance-audits.update');
        Route::delete('/balance-audits/{cashierAudit}', [BalanceAuditController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('balance-audits.destroy');

        // 4. Accounting Exports (Network, Cash, Box Audits + Safe Reset)
        Route::get('/accounting-exports', [AccountingExportController::class, 'index'])->name('accounting-exports.index');
        Route::post('/accounting-exports/network', [AccountingExportController::class, 'exportNetwork'])->name('accounting-exports.network');
        Route::post('/accounting-exports/cash', [AccountingExportController::class, 'exportCash'])->name('accounting-exports.cash');
        Route::post('/accounting-exports/audits', [AccountingExportController::class, 'exportAudits'])->name('accounting-exports.audits');
        Route::post('/accounting-exports/reset', [AccountingExportController::class, 'reset'])->middleware('throttle:workspace-mutations')->name('accounting-exports.reset');

        // 5. Branch Directory (Branches, POS Devices, Cashiers + Seed Defaults)
        Route::get('/branch-directory', [BranchDirectoryController::class, 'index'])->name('branch-directory.index');
        Route::post('/branch-directory/seed-defaults', [BranchDirectoryController::class, 'seedDefaults'])->middleware('throttle:workspace-mutations')->name('branch-directory.seed-defaults');
        Route::post('/branch-directory/branches', [BranchDirectoryController::class, 'storeBranch'])->middleware('throttle:workspace-mutations')->name('branch-directory.branches.store');
        Route::patch('/branch-directory/branches/{branch}', [BranchDirectoryController::class, 'updateBranch'])->middleware('throttle:workspace-mutations')->name('branch-directory.branches.update');
        Route::delete('/branch-directory/branches/{branch}', [BranchDirectoryController::class, 'destroyBranch'])->middleware('throttle:workspace-mutations')->name('branch-directory.branches.destroy');
        Route::post('/branch-directory/devices', [BranchDirectoryController::class, 'storeDevice'])->middleware('throttle:workspace-mutations')->name('branch-directory.devices.store');
        Route::patch('/branch-directory/devices/{device}', [BranchDirectoryController::class, 'updateDevice'])->middleware('throttle:workspace-mutations')->name('branch-directory.devices.update');
        Route::delete('/branch-directory/devices/{device}', [BranchDirectoryController::class, 'destroyDevice'])->middleware('throttle:workspace-mutations')->name('branch-directory.devices.destroy');
        Route::post('/branch-directory/cashiers', [BranchDirectoryController::class, 'storeCashier'])->middleware('throttle:workspace-mutations')->name('branch-directory.cashiers.store');
        Route::patch('/branch-directory/cashiers/{cashier}', [BranchDirectoryController::class, 'updateCashier'])->middleware('throttle:workspace-mutations')->name('branch-directory.cashiers.update');
        Route::delete('/branch-directory/cashiers/{cashier}', [BranchDirectoryController::class, 'destroyCashier'])->middleware('throttle:workspace-mutations')->name('branch-directory.cashiers.destroy');

        // 6. Branch KPIs / Metrics
        Route::get('/branch-metrics', [BranchMetricController::class, 'index'])->name('branch-metrics.index');
        Route::post('/branch-metrics/import', [BranchMetricController::class, 'import'])->middleware('throttle:workspace-mutations')->name('branch-metrics.import');
        Route::get('/branch-metrics/export', [BranchMetricController::class, 'export'])->name('branch-metrics.export');

        // 7. Bank Reconciliation (Universal Multi-Bank & Multi-ERP 4-Pass CPA Engine)
        Route::get('/bank-reconciliation', [BankReconciliationController::class, 'index'])->name('bank-reconciliation.index');
        Route::post('/bank-reconciliation/inspect', [BankReconciliationController::class, 'inspect'])->middleware('throttle:uploads')->name('bank-reconciliation.inspect');
        Route::post('/bank-reconciliation/analyze', [BankReconciliationController::class, 'analyze'])->middleware('throttle:uploads')->name('bank-reconciliation.analyze');
        Route::post('/bank-reconciliation/export-statement', [BankReconciliationController::class, 'exportStatement'])->middleware('throttle:uploads')->name('bank-reconciliation.export-statement');
        Route::post('/bank-reconciliation/export-onyx', [BankReconciliationController::class, 'exportOnyxAdjustments'])->middleware('throttle:uploads')->name('bank-reconciliation.export-onyx');

        // 8. Vendor Reconciliation (Adaptive 4-Pass Supplier Statement × Onyx ERP)
        Route::get('/vendor-reconciliation', [VendorReconciliationController::class, 'index'])->name('vendor-reconciliation.index');
        Route::post('/vendor-reconciliation/inspect', [VendorReconciliationController::class, 'inspect'])->middleware('throttle:uploads')->name('vendor-reconciliation.inspect');
        Route::post('/vendor-reconciliation/analyze', [VendorReconciliationController::class, 'analyze'])->middleware('throttle:uploads')->name('vendor-reconciliation.analyze');
        Route::post('/vendor-reconciliation/export-statement', [VendorReconciliationController::class, 'exportStatement'])->middleware('throttle:uploads')->name('vendor-reconciliation.export-statement');
        Route::post('/vendor-reconciliation/export-onyx', [VendorReconciliationController::class, 'exportOnyxAdjustments'])->middleware('throttle:uploads')->name('vendor-reconciliation.export-onyx');
    });
});

// Tenant-Isolated Application & API Endpoints
Route::middleware(['auth', 'maintenance.access', 'workspace'])->group(function () {
    Route::get('/', [AppController::class, 'index'])->name('app.index');

    // Workspace User & Role Management (Admin / Owner only)
    Route::get('/workspace/members', [WorkspaceMemberController::class, 'index'])->name('workspace.members.index');
    Route::post('/workspace/members', [WorkspaceMemberController::class, 'store'])->name('workspace.members.store');
    Route::patch('/workspace/members/{user}/role', [WorkspaceMemberController::class, 'updateRole'])->name('workspace.members.update-role');
    Route::delete('/workspace/members/{user}', [WorkspaceMemberController::class, 'destroy'])->name('workspace.members.destroy');

    // Workspace & Task Activity Log (Audit Trail)
    Route::get('/workspace/activity', [ActivityLogController::class, 'index'])->name('workspace.activity.index');
    Route::get('/tasks/{task}/activity', [ActivityLogController::class, 'taskActivity'])->name('tasks.activity');

    // Hierarchy: Spaces, Folders, TaskLists, Statuses, Custom Fields
    Route::get('/spaces', [SpaceController::class, 'index'])->name('spaces.index');
    Route::post('/spaces', [SpaceController::class, 'store'])->name('spaces.store');
    Route::patch('/spaces/reorder', [SpaceController::class, 'reorder'])->name('spaces.reorder');
    Route::patch('/spaces/{space}', [SpaceController::class, 'update'])->name('spaces.update');
    Route::delete('/spaces/{space}', [SpaceController::class, 'destroy'])->name('spaces.destroy');

    Route::post('/spaces/{space}/folders', [FolderController::class, 'store'])->name('folders.store');
    Route::patch('/folders/reorder', [FolderController::class, 'reorder'])->name('folders.reorder');
    Route::patch('/folders/{folder}', [FolderController::class, 'update'])->name('folders.update');
    Route::delete('/folders/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');

    Route::post('/spaces/{space}/lists', [TaskListController::class, 'store'])->name('lists.store');
    Route::patch('/lists/reorder', [TaskListController::class, 'reorder'])->name('lists.reorder');
    Route::patch('/lists/{list}', [TaskListController::class, 'update'])->name('lists.update');
    Route::delete('/lists/{list}', [TaskListController::class, 'destroy'])->name('lists.destroy');

    Route::post('/lists/{list}/statuses', [StatusController::class, 'store'])->name('statuses.store');
    Route::patch('/statuses/{status}', [StatusController::class, 'update'])->name('statuses.update');
    Route::delete('/statuses/{status}', [StatusController::class, 'destroy'])->name('statuses.destroy');

    Route::post('/lists/{list}/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
    Route::patch('/custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
    Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');

    // Tasks & Single Source of Truth Projection + Shared-Hosting Delta Sync
    Route::get('/lists/{list}/projection', [ListViewDataController::class, 'projection'])->name('lists.projection');
    Route::get('/lists/{list}/sync', [ListViewDataController::class, 'sync'])->name('lists.sync');
    Route::post('/lists/{list}/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/lists/{list}/tasks/reorder', [TaskController::class, 'reorder'])->name('tasks.reorder');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::patch('/tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('/tasks/{task}/dependencies', [TaskController::class, 'storeDependency'])->name('tasks.dependencies.store');
    Route::delete('/tasks/{task}/dependencies/{dependency}', [TaskController::class, 'destroyDependency'])->name('tasks.dependencies.destroy');

    // Collaboration: Assigned Comments & Proofing Attachments
    Route::get('/tasks/{task}/attachments', [AttachmentController::class, 'index'])->name('attachments.index');
    Route::post('/tasks/{task}/attachments', [AttachmentController::class, 'store'])->middleware('throttle:uploads')->name('attachments.store');
    Route::get('/attachments/{attachment}/file', [AttachmentController::class, 'file'])->name('attachments.file');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('attachments.destroy');

    Route::get('/tasks/{task}/comments', [CommentController::class, 'index'])->name('comments.index');
    Route::post('/tasks/{task}/comments', [CommentController::class, 'store'])->middleware('throttle:workspace-mutations')->name('comments.store');
    Route::patch('/comments/{comment}', [CommentController::class, 'update'])->middleware('throttle:workspace-mutations')->name('comments.update');
    Route::patch('/comments/{comment}/resolve', [CommentController::class, 'resolve'])->middleware('throttle:workspace-mutations')->name('comments.resolve');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('comments.destroy');

    // Time Tracking (Task-Level Only — Locked Scope)
    Route::get('/tasks/{task}/time-entries', [TimeEntryController::class, 'index'])->name('time-entries.index');
    Route::post('/tasks/{task}/timer/start', [TimeEntryController::class, 'start'])->middleware('throttle:workspace-mutations')->name('timer.start');
    Route::post('/tasks/{task}/timer/stop', [TimeEntryController::class, 'stop'])->middleware('throttle:workspace-mutations')->name('timer.stop');
    Route::post('/tasks/{task}/time-entries', [TimeEntryController::class, 'storeManual'])->middleware('throttle:workspace-mutations')->name('time-entries.store');
    Route::patch('/time-entries/{timeEntry}', [TimeEntryController::class, 'update'])->middleware('throttle:workspace-mutations')->name('time-entries.update');
    Route::delete('/time-entries/{timeEntry}', [TimeEntryController::class, 'destroy'])->middleware('throttle:workspace-mutations')->name('time-entries.destroy');
});
