<?php

namespace App\Domains\Tools\Services;

use App\Domains\Hierarchy\Models\TaskList;
use Illuminate\Http\Request;

class ToolsViewContext
{
    /**
     * Build shared layout context (workspace, user, and workspace TaskLists for "Convert to Task").
     *
     * @return array<string, mixed>
     */
    public static function forRequest(Request $request, string $activeTool): array
    {
        $user = $request->user();
        $sessionWorkspaceId = session('current_workspace_id');

        $workspace = $sessionWorkspaceId
            ? $user->workspaces()->where('workspaces.id', (int) $sessionWorkspaceId)->first()
            : null;
        $workspace ??= $user->workspaces()->orderBy('workspaces.id')->first();

        $taskLists = $workspace
            ? TaskList::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->with(['space' => fn ($q) => $q->withoutGlobalScope('workspace')->select('id', 'name')])
                ->orderBy('space_id')
                ->orderBy('order')
                ->get(['id', 'space_id', 'name'])
                ->map(fn (TaskList $l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'space_name' => $l->space?->name ?? 'Space',
                ])
                ->values()
                ->all()
            : [];

        return [
            'workspace' => [
                'id' => $workspace?->id,
                'name' => $workspace?->name ?? 'Global Tools',
            ],
            'currentUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'taskLists' => $taskLists,
            'activeTool' => $activeTool,
            'toolsNav' => self::navItems(),
        ];
    }

    /**
     * Single source of truth for Sidebar Drawer & Tools Layout navigation links.
     *
     * @return array<int, array{slug: string, label: string, ar_label: string, route: string, desc: string}>
     */
    public static function navItems(): array
    {
        return [
            [
                'slug' => 'hub',
                'label' => 'Tools Overview',
                'ar_label' => 'مركز الأدوات',
                'route' => 'tools.index',
                'desc' => 'All workspace operational & accounting tools in one hub.',
            ],
            [
                'slug' => 'cashier-inputs',
                'label' => 'Cashier Inputs',
                'ar_label' => 'مبيعات الكاشيرات',
                'route' => 'tools.cashier-inputs.index',
                'desc' => 'Daily bulk multi-branch cashier sales, network, returns & bond entry.',
            ],
            [
                'slug' => 'transaction-import',
                'label' => 'Transaction Import',
                'ar_label' => 'استيراد حركات الشبكة',
                'route' => 'tools.transaction-import.index',
                'desc' => 'Upload POS Excel/CSV settlement files matched automatically to devices.',
            ],
            [
                'slug' => 'balance-audits',
                'label' => 'Balance Audits',
                'ar_label' => 'أرصدة وجرد الصناديق',
                'route' => 'tools.balance-audits.index',
                'desc' => 'Import Excel box balances and manage cashier audit records.',
            ],
            [
                'slug' => 'accounting-exports',
                'label' => 'Accounting Exports',
                'ar_label' => 'القيود والتقارير المحاسبية',
                'route' => 'tools.accounting-exports.index',
                'desc' => 'Generate ERP 22-column Network/Cash entries, Box Audit Excel & discrepancy tasks.',
            ],
            [
                'slug' => 'branch-directory',
                'label' => 'Branch Directory',
                'ar_label' => 'الفروع والأجهزة والكاشيرات',
                'route' => 'tools.branch-directory.index',
                'desc' => 'Manage branches, POS terminal numbers, and cashier mappings.',
            ],
            [
                'slug' => 'branch-metrics',
                'label' => 'Branch Metrics',
                'ar_label' => 'مؤشرات أداء الفروع',
                'route' => 'tools.branch-metrics.index',
                'desc' => 'Track daily sales KPIs per branch and export date-filtered Excel summaries.',
            ],
            [
                'slug' => 'bank-reconciliation',
                'label' => 'Bank Reconciliation',
                'ar_label' => 'التسوية البنكية',
                'route' => 'tools.bank-reconciliation.index',
                'desc' => 'Automated 4-pass CPA reconciliation between Onyx ERP ledger and Al Rajhi bank statements.',
            ],
            [
                'slug' => 'vendor-reconciliation',
                'label' => 'Vendor Reconciliation',
                'ar_label' => 'مطابقة كشوف الموردين',
                'route' => 'tools.vendor-reconciliation.index',
                'desc' => 'Adaptive 4-pass supplier statement reconciliation with auto column mapping & Onyx adjustments.',
            ],
        ];
    }
}
