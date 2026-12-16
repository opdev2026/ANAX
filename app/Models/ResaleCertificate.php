<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use Database\Factories\ResaleCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'customer_id',
    'type',
    'number',
    'state',
    'issued_on',
    'expires_on',
    'verified_by',
    'verified_at',
    'status',
])]
class ResaleCertificate extends Model implements HasMedia
{
    /** @use HasFactory<ResaleCertificateFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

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
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Verified and not yet expired on the given day: the only certificates that exempt a customer from tax.
     */
    public function isValidOn(Carbon $date): bool
    {
        return $this->status === CertificateStatus::Valid
            && ($this->expires_on === null || $this->expires_on->gte($date->copy()->startOfDay()));
    }

    /**
     * @param  Builder<ResaleCertificate>  $query
     * @return Builder<ResaleCertificate>
     */
    public function scopeResalePermit(Builder $query): Builder
    {
        return $query->where('type', CertificateType::ResalePermit->value);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('certificate')->singleFile();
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
            'type' => CertificateType::class,
            'status' => CertificateStatus::class,
            'issued_on' => 'date',
            'expires_on' => 'date',
            'verified_at' => 'datetime',
        ];
    }
}
