<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\TaskList;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CustomFieldController extends Controller
{
    public function store(Request $request, TaskList $list): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(CustomField::TYPES)],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:80'],
        ]);

        $field = CustomField::create([
            'task_list_id' => $list->id,
            'name' => $data['name'],
            'type' => $data['type'],
            'options' => $data['type'] === 'dropdown' ? ($data['options'] ?? []) : null,
            'order' => (int) $list->customFields()->max('order') + 1,
        ]);

        Log::info('Custom field created.', ['custom_field_id' => $field->id, 'task_list_id' => $list->id]);

        return response()->json(['custom_field' => $field], 201);
    }

    public function update(Request $request, CustomField $customField): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:80'],
            'order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $customField->update($data);

        return response()->json(['custom_field' => $customField]);
    }

    public function destroy(CustomField $customField): JsonResponse
    {
        $fieldId = $customField->id;
        $customField->delete();
        Log::info('Custom field deleted.', ['custom_field_id' => $fieldId]);

        return response()->json(['deleted' => true]);
    }
}
