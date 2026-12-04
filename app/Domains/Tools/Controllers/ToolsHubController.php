<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolMetric;
use App\Domains\Tools\Models\ToolTransaction;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ToolsHubController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'hub');

        $stats = [
            'branches' => ToolBranch::count(),
            'devices' => ToolDevice::count(),
            'cashiers' => ToolCashierUser::count(),
            'cashier_inputs' => ToolCashierInput::count(),
            'transactions' => ToolTransaction::count(),
            'audits' => ToolCashierAudit::count(),
            'accounting_entries' => ToolAccountingEntry::count(),
            'metrics' => ToolMetric::count(),
        ];

        return view('tools.index', array_merge($context, ['stats' => $stats]));
    }
}
