<?php

namespace App\Policies;

use App\Models\ReorderSuggestion;
use App\Models\User;

class ReorderSuggestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_reorder_suggestions');
    }

    public function view(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return $user->can('view_reorder_suggestions');
    }

    public function convert(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return $user->can('convert_reorder_suggestions');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return $user->can('convert_reorder_suggestions');
    }

    public function delete(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return false;
    }

    public function restore(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return false;
    }

    public function forceDelete(User $user, ReorderSuggestion $reorderSuggestion): bool
    {
        return false;
    }
}
