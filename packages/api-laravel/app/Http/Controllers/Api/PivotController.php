<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\VirtualPivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PivotController extends Controller
{
    public function attach(Request $request, string $entitySlug, string $recordId, string $targetSlug): JsonResponse
    {
        $data = $request->validate([
            'target_id'  => 'required|string',
            'pivot_data' => 'array',
        ]);

        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $target = $this->assertPivotRelationship($entity, $targetSlug);

        $record = VirtualData::where('virtual_entity_id', $entity->id)->findOrFail($recordId);
        VirtualData::where('virtual_entity_id', $target->id)->findOrFail($data['target_id']);

        [$slugA, $idA, $slugB, $idB] = self::canonical(
            $entitySlug, $recordId,
            $targetSlug, $data['target_id'],
        );

        $pivot = VirtualPivot::firstOrCreate(
            ['entity_a_slug' => $slugA, 'record_a_id' => $idA, 'entity_b_slug' => $slugB, 'record_b_id' => $idB],
            ['pivot_data' => $data['pivot_data'] ?? null],
        );

        return response()->json($pivot, $pivot->wasRecentlyCreated ? 201 : 200);
    }

    public function detach(string $entitySlug, string $recordId, string $targetSlug, string $targetId): JsonResponse
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $this->assertPivotRelationship($entity, $targetSlug);

        [$slugA, $idA, $slugB, $idB] = self::canonical($entitySlug, $recordId, $targetSlug, $targetId);

        VirtualPivot::where('entity_a_slug', $slugA)
            ->where('record_a_id', $idA)
            ->where('entity_b_slug', $slugB)
            ->where('record_b_id', $idB)
            ->delete();

        return response()->json(null, 204);
    }

    public function updatePivotData(Request $request, string $entitySlug, string $recordId, string $targetSlug, string $targetId): JsonResponse
    {
        $data = $request->validate(['pivot_data' => 'required|array']);

        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();
        $this->assertPivotRelationship($entity, $targetSlug);

        [$slugA, $idA, $slugB, $idB] = self::canonical($entitySlug, $recordId, $targetSlug, $targetId);

        $pivot = VirtualPivot::where('entity_a_slug', $slugA)
            ->where('record_a_id', $idA)
            ->where('entity_b_slug', $slugB)
            ->where('record_b_id', $idB)
            ->firstOrFail();

        $pivot->update(['pivot_data' => $data['pivot_data']]);

        return response()->json($pivot->fresh());
    }

    /**
     * Verifies a pivot relationship is declared on $entity→$targetSlug or reverse.
     * Returns the resolved target VirtualEntity.
     */
    private function assertPivotRelationship(VirtualEntity $entity, string $targetSlug): VirtualEntity
    {
        $hasDirect = collect($entity->relationships ?? [])
            ->contains(fn ($r) => $r['target'] === $targetSlug && ($r['via'] ?? null) === 'pivot');

        $target = VirtualEntity::where('slug', $targetSlug)->firstOrFail();

        if (!$hasDirect) {
            $hasReverse = collect($target->relationships ?? [])
                ->contains(fn ($r) => $r['target'] === $entity->slug && ($r['via'] ?? null) === 'pivot');

            abort_unless($hasReverse, 422, "No pivot relationship between {$entity->slug} and {$targetSlug}.");
        }

        return $target;
    }

    private static function canonical(string $slugA, string $idA, string $slugB, string $idB): array
    {
        return $slugA <= $slugB
            ? [$slugA, $idA, $slugB, $idB]
            : [$slugB, $idB, $slugA, $idA];
    }
}
