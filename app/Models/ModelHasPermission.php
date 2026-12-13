<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphPivot;

class ModelHasPermission extends MorphPivot
{
    /**
     * @var string
     */
    protected $table = 'model_has_permissions';

    /**
     * @var bool
     */
    public $incrementing = true;
}
