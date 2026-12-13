<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphPivot;

class ModelHasRole extends MorphPivot
{
    /**
     * @var string
     */
    protected $table = 'model_has_roles';

    /**
     * @var bool
     */
    public $incrementing = true;
}
