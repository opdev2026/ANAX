<?php

namespace App\Models;

use Database\Factories\RecallLotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pivot between a recall and the lots it covers.
 */
#[Fillable(['recall_id', 'lot_id'])]
class RecallLot extends Pivot
{
    /** @use HasFactory<RecallLotFactory> */
    use HasFactory, SoftDeletes;

    public $incrementing = true;

    protected $table = 'recall_lots';
}
