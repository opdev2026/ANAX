<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class RoleHasPermission extends Pivot
{
    /**
     * @var string
     */
    protected $table = 'role_has_permissions';

    /**
     * @var bool
     */
    public $incrementing = true;
}
