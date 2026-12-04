<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\SeedWorkspaceToolsDefaultsAction;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BranchDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'branch-directory');

        return view('tools.branch-directory', array_merge($context, [
            'initialBranches' => ToolBranch::withCount(['devices', 'cashierUsers'])->orderBy('id')->get(),
            'initialDevices' => ToolDevice::with('branch:id,name')->latest('id')->get(),
            'initialCashiers' => ToolCashierUser::with('branch:id,name')->latest('id')->get(),
        ]));
    }

    public function seedDefaults(Request $request, SeedWorkspaceToolsDefaultsAction $action): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $seeded = $action->execute($workspaceId);

        return response()->json([
            'seeded' => $seeded,
            'branches' => ToolBranch::withCount(['devices', 'cashierUsers'])->orderBy('id')->get(),
            'devices' => ToolDevice::with('branch:id,name')->latest('id')->get(),
            'cashiers' => ToolCashierUser::with('branch:id,name')->latest('id')->get(),
        ]);
    }

    public function storeBranch(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'cost_center' => ['required', 'string', 'max:50'],
            'acc_number' => ['required', 'string', 'max:64'],
        ]);

        $branch = ToolBranch::create(array_merge($data, ['workspace_id' => $workspaceId]));
        $branch->devices_count = 0;
        $branch->cashier_users_count = 0;

        return response()->json(['branch' => $branch], 201);
    }

    public function updateBranch(Request $request, ToolBranch $branch): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'cost_center' => ['required', 'string', 'max:50'],
            'acc_number' => ['required', 'string', 'max:64'],
        ]);

        $branch->update($data);

        return response()->json(['branch' => $branch->fresh()->loadCount(['devices', 'cashierUsers'])]);
    }

    public function destroyBranch(ToolBranch $branch): JsonResponse
    {
        $branch->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId)],
            'device_number' => ['required', 'string', 'max:64', Rule::unique('tool_devices', 'device_number')->where('workspace_id', $workspaceId)],
        ]);

        $device = ToolDevice::create(array_merge($data, ['workspace_id' => $workspaceId]))->load('branch:id,name');

        return response()->json(['device' => $device], 201);
    }

    public function updateDevice(Request $request, ToolDevice $device): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId)],
            'device_number' => ['required', 'string', 'max:64', Rule::unique('tool_devices', 'device_number')->where('workspace_id', $workspaceId)->ignore($device->id)],
        ]);

        $device->update($data);

        return response()->json(['device' => $device->fresh('branch:id,name')]);
    }

    public function destroyDevice(ToolDevice $device): JsonResponse
    {
        $device->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeCashier(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId)],
            'external_user_id' => ['required', 'integer', 'min:1', Rule::unique('tool_cashier_users', 'external_user_id')->where('workspace_id', $workspaceId)],
            'cashier_number' => ['required', 'string', 'max:50'],
        ]);

        $cashier = ToolCashierUser::create(array_merge($data, ['workspace_id' => $workspaceId]))->load('branch:id,name');

        return response()->json(['cashier' => $cashier], 201);
    }

    public function updateCashier(Request $request, ToolCashierUser $cashier): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId)],
            'external_user_id' => ['required', 'integer', 'min:1', Rule::unique('tool_cashier_users', 'external_user_id')->where('workspace_id', $workspaceId)->ignore($cashier->id)],
            'cashier_number' => ['required', 'string', 'max:50'],
        ]);

        $cashier->update($data);

        return response()->json(['cashier' => $cashier->fresh('branch:id,name')]);
    }

    public function destroyCashier(ToolCashierUser $cashier): JsonResponse
    {
        $cashier->delete();

        return response()->json(['deleted' => true]);
    }
}
