<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\VirtualPivot;

final class RelationshipResolver
{
    /**
     * Resolve requested includes for a single VirtualData record.
     *
     * Relationship types:
     *   hasMany        → target records have content->{parentSlug}_id = record.id
     *   belongsTo      → current record has content->{targetSlug}_id pointing to target
     *   belongsToMany  → JSON: content->{targetSlug}_ids array (simple, no pivot attrs)
     *   belongsToMany via:pivot → virtual_entity_pivots table (bidirectional, pivot_data)
     *
     * All queries carry the BelongsToWorkspace global scope.
     *
     * @param  string[] $includes  Slugs requested via ?include=a,b,c
     */
    public static function resolve(VirtualEntity $entity, VirtualData $record, array $includes): array
    {
        $defined = collect($entity->relationships ?? []);
        $results = [];

        foreach ($includes as $targetSlug) {
            $targetSlug = trim($targetSlug);
            $rel = $defined->firstWhere('target', $targetSlug);

            if (!$rel) {
                continue;
            }

            $targetEntity = VirtualEntity::where('slug', $targetSlug)->first();

            if (!$targetEntity) {
                continue;
            }

            $results[$targetSlug] = match ($rel['type']) {
                'hasMany'   => self::resolveHasMany($entity, $record, $targetEntity),
                'belongsTo' => self::resolveBelongsTo($record, $targetEntity),
                'belongsToMany' => ($rel['via'] ?? null) === 'pivot'
                    ? self::resolveBelongsToManyPivot($entity, $record, $targetEntity)
                    : self::resolveBelongsToMany($record, $targetEntity),
                default => null,
            };
        }

        return array_filter($results, fn ($v) => $v !== null && $v !== []);
    }

    private static function resolveHasMany(
        VirtualEntity $parent,
        VirtualData   $record,
        VirtualEntity $target,
    ): array {
        return VirtualData::where('virtual_entity_id', $target->id)
            ->where('content->' . $parent->slug . '_id', $record->id)
            ->get()
            ->toArray();
    }

    private static function resolveBelongsTo(VirtualData $record, VirtualEntity $target): ?array
    {
        $fkValue = $record->content[$target->slug . '_id'] ?? null;

        if (!$fkValue) {
            return null;
        }

        return VirtualData::where('virtual_entity_id', $target->id)
            ->find($fkValue)
            ?->toArray();
    }

    private static function resolveBelongsToMany(VirtualData $record, VirtualEntity $target): array
    {
        $ids = $record->content[$target->slug . '_ids'] ?? [];

        if (empty($ids) || !is_array($ids)) {
            return [];
        }

        return VirtualData::where('virtual_entity_id', $target->id)
            ->whereIn('id', array_slice($ids, 0, 200))
            ->get()
            ->toArray();
    }

    private static function resolveBelongsToManyPivot(
        VirtualEntity $entity,
        VirtualData   $record,
        VirtualEntity $target,
    ): array {
        $targetIds = VirtualPivot::where(function ($q) use ($entity, $record, $target) {
            $q->where('entity_a_slug', $entity->slug)
              ->where('record_a_id', (string) $record->id)
              ->where('entity_b_slug', $target->slug);
        })->orWhere(function ($q) use ($entity, $record, $target) {
            $q->where('entity_b_slug', $entity->slug)
              ->where('record_b_id', (string) $record->id)
              ->where('entity_a_slug', $target->slug);
        })
        ->get()
        ->map(fn ($pivot) => $pivot->entity_a_slug === $entity->slug
            ? $pivot->record_b_id
            : $pivot->record_a_id
        );

        if ($targetIds->isEmpty()) {
            return [];
        }

        return VirtualData::where('virtual_entity_id', $target->id)
            ->whereIn('id', $targetIds->take(200)->all())
            ->get()
            ->toArray();
    }
}
