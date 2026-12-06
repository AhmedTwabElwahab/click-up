<?php

namespace App\Domains\Automation\Controllers;

use App\Domains\Automation\Models\Automation;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AutomationController extends Controller
{
    public function index(TaskList $list): JsonResponse
    {
        $automations = Automation::where(function ($q) use ($list): void {
            $q->where('task_list_id', $list->id)
                ->orWhereNull('task_list_id');
        })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'automations' => $automations,
        ]);
    }

    public function store(Request $request, TaskList $list): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage automations.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'scope' => ['sometimes', Rule::in(['list', 'workspace'])],
            'is_active' => ['sometimes', 'boolean'],
            'trigger_event' => ['required', Rule::in(Automation::TRIGGER_EVENTS)],
            'trigger_conditions' => ['nullable', 'array'],
            'action_type' => ['required', Rule::in(Automation::ACTION_TYPES)],
            'action_payload' => ['required', 'array'],
        ]);

        $scope = $data['scope'] ?? 'list';
        $targetListId = $scope === 'workspace' ? null : $list->id;

        $conditions = $this->sanitizeConditions($workspace, $list, $data['trigger_event'], $data['trigger_conditions'] ?? []);
        $payload = $this->sanitizePayload($workspace, $list, $data['action_type'], $data['action_payload']);

        $automation = Automation::create([
            'task_list_id' => $targetListId,
            'name' => trim($data['name']),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'trigger_event' => $data['trigger_event'],
            'trigger_conditions' => $conditions,
            'action_type' => $data['action_type'],
            'action_payload' => $payload,
            'created_by' => $request->user()->id,
        ]);

        Log::info('Workflow automation rule created.', [
            'workspace_id' => $workspace->id,
            'automation_id' => $automation->id,
            'task_list_id' => $targetListId,
            'trigger_event' => $automation->trigger_event,
            'action_type' => $automation->action_type,
        ]);

        return response()->json(['automation' => $automation], 201);
    }

    public function update(Request $request, Automation $automation): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage automations.');

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:140'],
            'is_active' => ['sometimes', 'boolean'],
            'trigger_event' => ['sometimes', 'required', Rule::in(Automation::TRIGGER_EVENTS)],
            'trigger_conditions' => ['sometimes', 'nullable', 'array'],
            'action_type' => ['sometimes', 'required', Rule::in(Automation::ACTION_TYPES)],
            'action_payload' => ['sometimes', 'required', 'array'],
        ]);

        $updates = [];
        if (array_key_exists('name', $data)) {
            $updates['name'] = trim($data['name']);
        }
        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }

        $list = $automation->task_list_id ? TaskList::find($automation->task_list_id) : null;

        if (array_key_exists('trigger_event', $data) || array_key_exists('trigger_conditions', $data)) {
            $event = $data['trigger_event'] ?? $automation->trigger_event;
            $rawConditions = $data['trigger_conditions'] ?? ($automation->trigger_conditions ?? []);
            $updates['trigger_event'] = $event;
            $updates['trigger_conditions'] = $this->sanitizeConditions($workspace, $list, $event, $rawConditions);
        }

        if (array_key_exists('action_type', $data) || array_key_exists('action_payload', $data)) {
            $actionType = $data['action_type'] ?? $automation->action_type;
            $rawPayload = $data['action_payload'] ?? ($automation->action_payload ?? []);
            $updates['action_type'] = $actionType;
            $updates['action_payload'] = $this->sanitizePayload($workspace, $list, $actionType, $rawPayload);
        }

        if ($updates !== []) {
            $automation->update($updates);
        }

        Log::info('Workflow automation rule updated.', [
            'workspace_id' => $workspace->id,
            'automation_id' => $automation->id,
            'is_active' => $automation->is_active,
        ]);

        return response()->json(['automation' => $automation->fresh()]);
    }

    public function destroy(Request $request, Automation $automation): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot delete automations.');

        $id = $automation->id;
        $automation->delete();

        Log::info('Workflow automation rule deleted.', [
            'workspace_id' => $workspace->id,
            'automation_id' => $id,
        ]);

        return response()->json(['deleted' => true]);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function sanitizeConditions(Workspace $workspace, ?TaskList $list, string $triggerEvent, array $raw): array
    {
        $clean = [];

        if ($triggerEvent === 'status_changed') {
            foreach (['from_status_id', 'to_status_id'] as $key) {
                if (! empty($raw[$key])) {
                    $statusId = (int) $raw[$key];
                    $statusQuery = Status::where('id', $statusId);
                    if ($list !== null) {
                        $statusQuery->where('task_list_id', $list->id);
                    }
                    if (! $statusQuery->exists()) {
                        throw ValidationException::withMessages(["trigger_conditions.{$key}" => 'Selected status does not belong to this list.']);
                    }
                    $clean[$key] = $statusId;
                }
            }
        }

        if (! empty($raw['priority'])) {
            $priority = (string) $raw['priority'];
            if (! in_array($priority, Task::PRIORITIES, true)) {
                throw ValidationException::withMessages(['trigger_conditions.priority' => 'Invalid task priority filter.']);
            }
            $clean['priority'] = $priority;
        }

        if ($triggerEvent === 'assignee_added' && ! empty($raw['assignee_id'])) {
            $assigneeId = (int) $raw['assignee_id'];
            if (! $this->userBelongsToWorkspace($workspace, $assigneeId)) {
                throw ValidationException::withMessages(['trigger_conditions.assignee_id' => 'Selected assignee must belong to this workspace.']);
            }
            $clean['assignee_id'] = $assigneeId;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function sanitizePayload(Workspace $workspace, ?TaskList $list, string $actionType, array $raw): array
    {
        if ($actionType === 'assign_user') {
            $userId = (int) ($raw['user_id'] ?? 0);
            if ($userId <= 0 || ! $this->userBelongsToWorkspace($workspace, $userId)) {
                throw ValidationException::withMessages(['action_payload.user_id' => 'Please choose a valid member in this workspace.']);
            }

            return ['user_id' => $userId];
        }

        if ($actionType === 'change_status') {
            $statusId = (int) ($raw['status_id'] ?? 0);
            $statusQuery = Status::where('id', $statusId);
            if ($list !== null) {
                $statusQuery->where('task_list_id', $list->id);
            }
            if ($statusId <= 0 || ! $statusQuery->exists()) {
                throw ValidationException::withMessages(['action_payload.status_id' => 'Please choose a valid status in this list.']);
            }

            return ['status_id' => $statusId];
        }

        if ($actionType === 'change_priority') {
            $priority = (string) ($raw['priority'] ?? '');
            if (! in_array($priority, Task::PRIORITIES, true)) {
                throw ValidationException::withMessages(['action_payload.priority' => 'Please choose a valid priority level.']);
            }

            return ['priority' => $priority];
        }

        // add_comment
        $body = trim((string) ($raw['comment_body'] ?? ''));
        if ($body === '') {
            throw ValidationException::withMessages(['action_payload.comment_body' => 'Automated comment text is required.']);
        }

        $payload = ['comment_body' => $body];
        if (! empty($raw['assigned_to'])) {
            $assigneeId = (int) $raw['assigned_to'];
            if (! $this->userBelongsToWorkspace($workspace, $assigneeId)) {
                throw ValidationException::withMessages(['action_payload.assigned_to' => 'Assigned user must belong to this workspace.']);
            }
            $payload['assigned_to'] = $assigneeId;
        }

        return $payload;
    }

    private function userBelongsToWorkspace(Workspace $workspace, int $userId): bool
    {
        return $workspace->users()->where('users.id', $userId)->exists();
    }
}
