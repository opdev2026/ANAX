<?php

namespace App\Filament\Components;

use App\Models\Category;

/**
 * Parent-select options for the category tree. One query, indented by depth; a category's subtree is left out when
 * it is the one being edited, so a category cannot become its own ancestor.
 */
class CategoryOptions
{
    /**
     * @return array<int, string>
     */
    public static function for(?Category $exclude = null): array
    {
        $childrenByParent = Category::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->groupBy(fn (Category $category): string => (string) $category->parent_id);

        $options = [];

        $walk = function (string $parentKey, int $depth) use (&$walk, $childrenByParent, $exclude, &$options): void {
            foreach ($childrenByParent->get($parentKey, collect()) as $category) {
                if ($exclude !== null && $category->getKey() === $exclude->getKey()) {
                    continue;
                }

                $options[$category->getKey()] = str_repeat('— ', $depth).$category->name;

                $walk((string) $category->getKey(), $depth + 1);
            }
        };

        $walk('', 0);

        return $options;
    }
}
