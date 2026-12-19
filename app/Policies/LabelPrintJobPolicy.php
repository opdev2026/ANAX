<?php

namespace App\Policies;

use App\Models\LabelPrintJob;
use App\Models\User;

/**
 * Label print job abilities. Printing and reprinting need print_labels; jobs are never created or edited by hand.
 */
class LabelPrintJobPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('print_labels');
    }

    public function view(User $user, LabelPrintJob $labelPrintJob): bool
    {
        return $user->can('print_labels');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LabelPrintJob $labelPrintJob): bool
    {
        return $user->can('print_labels');
    }
}
