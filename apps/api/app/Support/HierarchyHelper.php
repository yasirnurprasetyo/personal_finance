<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class HierarchyHelper
{
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Periksa apakah menetapkan $candidateParentId sebagai induk dari $nodeId menimbulkan siklus.
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function wouldCreateCycle(
        string $modelClass,
        string $workspaceId,
        string $nodeId,
        string $candidateParentId,
    ): bool {
        if ($candidateParentId === $nodeId) {
            return true;
        }

        $visited = [$nodeId => true];
        $currentParentId = $candidateParentId;

        while ($currentParentId !== null) {
            if (isset($visited[$currentParentId])) {
                return true;
            }

            $visited[$currentParentId] = true;

            $nextParentId = $modelClass::query()
                ->where('workspace_id', $workspaceId)
                ->where('id', $currentParentId)
                ->value('parent_id');

            $currentParentId = is_string($nextParentId) && $nextParentId !== '' ? $nextParentId : null;
        }

        return false;
    }

    /**
     * Susun koleksi datar ber-parent_id menjadi pohon hierarki di memori.
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $items
     * @return Collection<int, TModel>
     */
    public static function buildTree(Collection $items): Collection
    {
        $byId = $items->keyBy('id');
        $childrenByParent = $items->groupBy(fn (Model $item): string => (string) ($item->getAttribute('parent_id') ?? ''));

        foreach ($items as $item) {
            /** @var Collection<int, TModel> $children */
            $children = $childrenByParent->get((string) $item->getKey(), new Collection);
            $item->setRelation('children', $children->values());
        }

        return $items
            ->filter(function (Model $item) use ($byId): bool {
                $parentId = $item->getAttribute('parent_id');

                return $parentId === null || ! $byId->has((string) $parentId);
            })
            ->values();
    }
}
