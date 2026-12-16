<?php

namespace App\Models;

use App\Enums\CreditRequestStatus;
use App\Models\Concerns\HasApprovals;
use Database\Factories\CreditRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'customer_id',
    'requested_by',
    'requested_limit_cents',
    'requested_payment_term_id',
    'justification',
    'trade_references',
    'status',
    'approved_limit_cents',
    'approved_payment_term_id',
    'decided_by',
    'decided_at',
    'decision_reason',
])]
class CreditRequest extends Model
{
    /** @use HasFactory<CreditRequestFactory> */
    use HasApprovals, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function requestedPaymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'requested_payment_term_id');
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function approvedPaymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'approved_payment_term_id');
    }

    /**
     * @param  Builder<CreditRequest>  $query
     * @return Builder<CreditRequest>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', CreditRequestStatus::Pending->value);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CreditRequestStatus::class,
            'requested_limit_cents' => 'integer',
            'approved_limit_cents' => 'integer',
            'trade_references' => 'array',
            'decided_at' => 'datetime',
        ];
    }
}
