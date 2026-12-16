<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

class AgreementProduct extends Pivot
{
    use SoftDeletes;

    public $incrementing = true;

    protected $table = 'agreement_product';
}
