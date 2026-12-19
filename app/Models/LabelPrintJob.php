<?php

namespace App\Models;

use App\Enums\LabelPrintStatus;
use App\Enums\LabelType;
use Database\Factories\LabelPrintJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A label queued for a printer. The payload holds the rendered ZPL text and the fields it was built from, so a
 * reprint does not depend on the source record having changed.
 */
#[Fillable([
    'type',
    'printable_type',
    'printable_id',
    'copies',
    'printer',
    'payload',
    'status',
    'requested_by',
    'printed_at',
])]
class LabelPrintJob extends Model
{
    /** @use HasFactory<LabelPrintJobFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return MorphTo<Model, $this>
     */
    public function printable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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
            'type' => LabelType::class,
            'copies' => 'integer',
            'payload' => 'array',
            'status' => LabelPrintStatus::class,
            'printed_at' => 'datetime',
        ];
    }
}
