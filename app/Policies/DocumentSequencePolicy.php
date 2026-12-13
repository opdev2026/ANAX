<?php

namespace App\Policies;

use App\Models\DocumentSequence;
use App\Models\User;

class DocumentSequencePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_document_sequences');
    }

    public function view(User $user, DocumentSequence $sequence): bool
    {
        return $user->can('manage_document_sequences');
    }

    /**
     * Sequences are created by seeding; the owner adjusts prefixes and padding.
     */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DocumentSequence $sequence): bool
    {
        return $user->can('manage_document_sequences');
    }

    public function delete(User $user, DocumentSequence $sequence): bool
    {
        return false;
    }
}
