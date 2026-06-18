<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Support\DynamicValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VirtualEntityController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(VirtualEntity::paginate(15));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name'                  => 'required|string|max:255',
            'slug'                          => 'required|string|alpha_dash|max:100',
            'schema_definition'             => 'required|array|min:1|max:100',
            'schema_definition.*.name'      => ['required', 'string', 'regex:/^[a-z][a-z0-9_]*$/'],
            'schema_definition.*.type'      => ['required', Rule::in(self::FIELD_TYPES)],
            'schema_definition.*.required'  => 'boolean',
            'schema_definition.*.options'   => 'array|max:50',
            'schema_definition.*.options.*' => 'string|max:100',
            'relationships'                 => 'array',
            'relationships.*.type'          => ['required_with:relationships', Rule::in(['hasMany', 'belongsTo', 'belongsToMany'])],
            'relationships.*.target'        => 'required_with:relationships|string|alpha_dash',
            'relationships.*.via'           => ['nullable', Rule::in(['pivot'])],
        ]);

        if (VirtualEntity::where('slug', $data['slug'])->exists()) {
            return response()->json([
                'errors' => ['slug' => ['Slug already taken in this workspace.']],
            ], 422);
        }

        return response()->json(VirtualEntity::create($data), 201);
    }

    public function show(string $slug): JsonResponse
    {
        return response()->json(
            VirtualEntity::where('slug', $slug)->firstOrFail()
        );
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'display_name'                  => 'string|max:255',
            'schema_definition'             => 'array|min:1|max:100',
            'schema_definition.*.name'      => ['required_with:schema_definition', 'string', 'regex:/^[a-z][a-z0-9_]*$/'],
            'schema_definition.*.type'      => ['required_with:schema_definition', Rule::in(self::FIELD_TYPES)],
            'schema_definition.*.required'  => 'boolean',
            'schema_definition.*.options'   => 'array|max:50',
            'schema_definition.*.options.*' => 'string|max:100',
            'relationships'                 => 'array',
            'relationships.*.type'          => ['required_with:relationships', Rule::in(['hasMany', 'belongsTo', 'belongsToMany'])],
            'relationships.*.target'        => 'required_with:relationships|string|alpha_dash',
            'relationships.*.via'           => ['nullable', Rule::in(['pivot'])],
        ]);

        $entity->update($data);

        return response()->json($entity->fresh());
    }

    public function destroy(string $slug): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $slug)->firstOrFail();

        // Soft-delete data rows then soft-delete the schema definition
        $entity->virtualData()->delete();
        $entity->delete();

        return response()->json(null, 204);
    }

    private const FIELD_TYPES = DynamicValidator::FIELD_TYPES;
}
