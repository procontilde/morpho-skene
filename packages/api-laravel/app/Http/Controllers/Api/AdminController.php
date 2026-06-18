<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;

class AdminController extends Controller
{
    public function workspaces(): JsonResponse
    {
        $workspaces = Workspace::withoutGlobalScopes()
            ->select('id', 'name', 'slug', 'created_at', 'deleted_at')
            ->withCount(['users', 'virtualEntities'])
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => $workspaces]);
    }

    public function disable(string $id): JsonResponse
    {
        $workspace = Workspace::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $workspace->delete();

        return response()->json(['message' => 'Workspace disabled.']);
    }

    public function enable(string $id): JsonResponse
    {
        $workspace = Workspace::withoutGlobalScopes()
            ->whereNotNull('deleted_at')
            ->findOrFail($id);

        $workspace->restore();

        return response()->json(['message' => 'Workspace enabled.']);
    }

    public function changePlan(string $id, \Illuminate\Http\Request $request): JsonResponse
    {
        $request->validate([
            'plan' => ['required', 'string', 'in:free,pro,enterprise'],
        ]);

        $workspace = Workspace::withoutGlobalScopes()->findOrFail($id);
        $workspace->update(['plan' => $request->input('plan')]);

        return response()->json([
            'message' => "Plan updated to \"{$workspace->plan}\".",
            'plan'    => $workspace->plan,
        ]);
    }
}
