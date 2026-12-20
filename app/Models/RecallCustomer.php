<?php

namespace App\Models;

use Database\Factories\RecallCustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One customer who received a recalled lot: quantity, date and the document it came on. sales_order_id, invoice_id and
 * customer_return_id are plain ids until Phases 09, 11 and 12 add their tables and relations.
 */
#[Fillable([
    'recall_id',
    'customer_id',
    'lot_id',
    'sales_order_id',
    'invoice_id',
    'document_label',
    'qty_base',
    'shipped_at',
    'notified_at',
    'customer_return_id',
])]
class RecallCustomer extends Model
{
    /** @use HasFactory<RecallCustomerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Recall, $this>
     */
    public function recall(): BelongsTo
    {
        return $this->belongsTo(Recall::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:4',
            'shipped_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }
}
