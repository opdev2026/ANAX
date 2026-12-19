<?php

namespace App\Models;

use Database\Factories\PurchaseOrderRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A frozen copy of a purchase order as it stood before a revision (header, lines and charges).
 */
#[Fillable([
    'purchase_order_id',
    'revision',
    'snapshot',
    'reason',
    'created_by',
])]
class PurchaseOrderRevision extends Model
{
    /** @use HasFactory<PurchaseOrderRevisionFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'snapshot' => 'array',
        ];
    }
}
