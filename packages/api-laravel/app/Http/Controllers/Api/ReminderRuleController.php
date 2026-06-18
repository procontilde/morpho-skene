<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReminderRule;
use App\Models\VirtualEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReminderRuleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => ReminderRule::with('entity:id,slug,display_name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entity_slug'    => ['required', 'string'],
            'date_field'     => ['required', 'string', 'max:100'],
            'title_field'    => ['nullable', 'string', 'max:100'],
            'assignee_field' => ['nullable', 'string', 'max:100'],
            'lead_minutes'   => ['nullable', 'integer', 'min:0', 'max:525600'],
            'enabled'        => ['nullable', 'boolean'],
        ]);

        $entity = VirtualEntity::where('slug', $validated['entity_slug'])->firstOrFail();

        $this->assertFieldExists($entity, $validated['date_field'], 'date_field');
        if (!empty($validated['title_field'])) {
            $this->assertFieldExists($entity, $validated['title_field'], 'title_field');
        }
        if (!empty($validated['assignee_field'])) {
            $this->assertFieldExists($entity, $validated['assignee_field'], 'assignee_field');
        }

        $rule = ReminderRule::updateOrCreate(
            [
                'virtual_entity_id' => $entity->id,
                'date_field'        => $validated['date_field'],
            ],
            [
                'title_field'    => $validated['title_field'] ?? null,
                'assignee_field' => $validated['assignee_field'] ?? null,
                'lead_minutes'   => $validated['lead_minutes'] ?? 1440,
                'enabled'        => $validated['enabled'] ?? true,
            ],
        );

        return response()->json($rule->load('entity:id,slug,display_name'), 201);
    }

    public function destroy(string $id): JsonResponse
    {
        ReminderRule::findOrFail($id)->delete();

        return response()->json(['message' => 'reminder rule deleted']);
    }

    /**
     * Ensure the named field is part of the entity schema (and a date field for date_field).
     */
    private function assertFieldExists(VirtualEntity $entity, string $field, string $key): void
    {
        $match = collect($entity->schema_definition)->firstWhere('name', $field);

        if (!$match) {
            throw ValidationException::withMessages([
                $key => ["Field '{$field}' does not exist in {$entity->display_name}."],
            ]);
        }

        if ($key === 'date_field' && ($match['type'] ?? null) !== 'date') {
            throw ValidationException::withMessages([
                $key => ["Field '{$field}' must be of type 'date'."],
            ]);
        }
    }
}
