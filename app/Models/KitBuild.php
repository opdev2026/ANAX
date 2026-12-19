<?php

namespace App\Models;

use App\Enums\KitBuildState;
use App\Enums\KitBuildType;
use App\Models\Concerns\HasDocumentNumber;
use Database\Factories\KitBuildFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Assembly of kits from components (Build) or taking a kit lot apart again (Break).
 */
#[Fillable([
    'number',
    'type',
    'kit_product_id',
    'qty',
    'warehouse_id',
    'location_id',
    'kit_lot_id',
    'original_kit_build_id',
    'state',
    'total_cost_cents',
    'user_id',
    'posted_at',
])]
class KitBuild extends Model
{
    /** @use HasFactory<KitBuildFactory> */
    use HasDocumentNumber, HasFactory, SoftDeletes;

    protected static string $documentType = 'kit_build';

    /**
     * @return BelongsTo<Product, $this>
     */
    public function kitProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'kit_product_id');
    }

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function kitLot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'kit_lot_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<KitBuild, $this>
     */
    public function originalBuild(): BelongsTo
    {
        return $this->belongsTo(KitBuild::class, 'original_kit_build_id');
    }

    /**
     * @return HasMany<KitBuildLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(KitBuildLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => KitBuildType::class,
            'state' => KitBuildState::class,
            'qty' => 'decimal:4',
            'total_cost_cents' => 'integer',
            'posted_at' => 'datetime',
        ];
    }
}
