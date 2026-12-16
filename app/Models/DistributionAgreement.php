<?php

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\TracksUserstamps;
use Database\Factories\DistributionAgreementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'number',
    'vendor_id',
    'title',
    'status',
    'territory',
    'starts_on',
    'ends_on',
    'is_exclusive',
    'pricing_terms',
    'rebate_terms',
    'alert_days_before_end',
    'created_by',
    'updated_by',
])]
class DistributionAgreement extends Model implements HasMedia
{
    /** @use HasFactory<DistributionAgreementFactory> */
    use HasDocumentNumber, HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes, TracksUserstamps;

    protected static string $documentType = 'distribution_agreement';

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsToMany<Brand, $this>
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'agreement_brand')
            ->using(AgreementBrand::class)
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'agreement_product')
            ->using(AgreementProduct::class)
            ->withTimestamps();
    }

    /**
     * An agreement covers a product when it names the product or the product's brand. Needs brands and products loaded.
     */
    public function covers(Product $product): bool
    {
        $this->loadMissing(['brands:id', 'products:id']);

        return $this->products->contains('id', $product->getKey())
            || ($product->brand_id !== null && $this->brands->contains('id', $product->brand_id));
    }

    /**
     * An empty territory means no state or country restriction.
     */
    public function coversTerritory(string $state): bool
    {
        $territory = $this->territory ?? [];

        if ($territory === []) {
            return true;
        }

        return in_array(strtoupper($state), array_map('strtoupper', $territory), true);
    }

    public function isValidOn(Carbon $date): bool
    {
        if (! $this->status?->isInForce()) {
            return false;
        }

        if ($this->starts_on !== null && $this->starts_on->gt($date->copy()->startOfDay())) {
            return false;
        }

        return $this->ends_on === null || $this->ends_on->gte($date->copy()->startOfDay());
    }

    /**
     * Agreements in force that end within the given number of days, ending today or later.
     *
     * @param  Builder<DistributionAgreement>  $query
     * @return Builder<DistributionAgreement>
     */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query
            ->whereIn('status', [AgreementStatus::Active->value, AgreementStatus::Expiring->value])
            ->whereNotNull('ends_on')
            ->whereDate('ends_on', '<=', now()->addDays($days)->toDateString())
            ->whereDate('ends_on', '>=', now()->toDateString());
    }

    /**
     * @param  Builder<DistributionAgreement>  $query
     * @return Builder<DistributionAgreement>
     */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereIn('status', [AgreementStatus::Active->value, AgreementStatus::Expiring->value]);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('contract')->singleFile();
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
            'status' => AgreementStatus::class,
            'territory' => 'array',
            'rebate_terms' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_exclusive' => 'boolean',
            'alert_days_before_end' => 'integer',
        ];
    }
}
