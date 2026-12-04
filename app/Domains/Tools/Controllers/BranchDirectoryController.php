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
            'initialBranches' => ToolBranch::with(['creator:id,name', 'updater:id,name'])->withCount(['devices', 'cashierUsers'])->orderBy('id')->get(),
            'initialDevices' => ToolDevice::with(['branch:id,name', 'creator:id,name', 'updater:id,name'])->latest('id')->get(),
            'initialCashiers' => ToolCashierUser::with(['branch:id,name', 'creator:id,name', 'updater:id,name'])->latest('id')->get(),
        ]));
    }

    public function seedDefaults(SeedWorkspaceToolsDefaultsAction $action): JsonResponse
    {
        $seeded = $action->execute();

        return response()->json([
            'seeded' => $seeded,
            'branches' => ToolBranch::with(['creator:id,name', 'updater:id,name'])->withCount(['devices', 'cashierUsers'])->orderBy('id')->get(),
            'devices' => ToolDevice::with(['branch:id,name', 'creator:id,name', 'updater:id,name'])->latest('id')->get(),
            'cashiers' => ToolCashierUser::with(['branch:id,name', 'creator:id,name', 'updater:id,name'])->latest('id')->get(),
        ]);
    }

    public function storeBranch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'cost_center' => ['required', 'string', 'max:50'],
            'acc_number' => ['required', 'string', 'max:64'],
        ]);

        $branch = ToolBranch::create($data)->load(['creator:id,name', 'updater:id,name']);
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

        return response()->json(['branch' => $branch->fresh(['creator:id,name', 'updater:id,name'])->loadCount(['devices', 'cashierUsers'])]);
    }

    public function destroyBranch(ToolBranch $branch): JsonResponse
    {
        $branch->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')],
            'device_number' => ['required', 'string', 'max:64', Rule::unique('tool_devices', 'device_number')],
        ]);

        $device = ToolDevice::create($data)->load(['branch:id,name', 'creator:id,name', 'updater:id,name']);

        return response()->json(['device' => $device], 201);
    }

    public function updateDevice(Request $request, ToolDevice $device): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')],
            'device_number' => ['required', 'string', 'max:64', Rule::unique('tool_devices', 'device_number')->ignore($device->id)],
        ]);

        $device->update($data);

        return response()->json(['device' => $device->fresh(['branch:id,name', 'creator:id,name', 'updater:id,name'])]);
    }

    public function destroyDevice(ToolDevice $device): JsonResponse
    {
        $device->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeCashier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')],
            'external_user_id' => ['required', 'integer', 'min:1', Rule::unique('tool_cashier_users', 'external_user_id')],
            'cashier_number' => ['required', 'string', 'max:50'],
        ]);

        $cashier = ToolCashierUser::create($data)->load(['branch:id,name', 'creator:id,name', 'updater:id,name']);

        return response()->json(['cashier' => $cashier], 201);
    }

    public function updateCashier(Request $request, ToolCashierUser $cashier): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')],
            'external_user_id' => ['required', 'integer', 'min:1', Rule::unique('tool_cashier_users', 'external_user_id')->ignore($cashier->id)],
            'cashier_number' => ['required', 'string', 'max:50'],
        ]);

        $cashier->update($data);

        return response()->json(['cashier' => $cashier->fresh(['branch:id,name', 'creator:id,name', 'updater:id,name'])]);
    }

    public function destroyCashier(ToolCashierUser $cashier): JsonResponse
    {
        $cashier->delete();

        return response()->json(['deleted' => true]);
    }
}
