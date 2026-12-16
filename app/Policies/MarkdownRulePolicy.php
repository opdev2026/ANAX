<?php

namespace App\Policies;

use App\Models\MarkdownRule;
use App\Models\User;

class MarkdownRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_markdown_rules');
    }

    public function view(User $user, MarkdownRule $markdownRule): bool
    {
        return $user->can('manage_markdown_rules');
    }

    public function create(User $user): bool
    {
        return $user->can('manage_markdown_rules');
    }

    public function update(User $user, MarkdownRule $markdownRule): bool
    {
        return $user->can('manage_markdown_rules');
    }

    public function delete(User $user, MarkdownRule $markdownRule): bool
    {
        return $user->can('manage_markdown_rules');
    }

    public function restore(User $user, MarkdownRule $markdownRule): bool
    {
        return false;
    }

    public function forceDelete(User $user, MarkdownRule $markdownRule): bool
    {
        return false;
    }
}
