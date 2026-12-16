<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Support\Config;

class Role extends SpatieRole
{
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'guard_name', 'description', 'alert_on_new_device', 'is_system'];

    /**
     * @return BelongsToMany<Permission, $this, RoleHasPermission>
     */
    public function permissions(): BelongsToMany
    {
        $registrar = app(PermissionRegistrar::class);

        return $this->belongsToMany(
            Config::permissionModel(),
            Config::roleHasPermissionsTable(),
            $registrar->pivotRole,
            $registrar->pivotPermission
        )->using(RoleHasPermission::class);
    }

    /**
     * @return MorphToMany<User, $this, ModelHasRole>
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(
            User::class,
            'model',
            Config::modelHasRolesTable(),
            app(PermissionRegistrar::class)->pivotRole,
            Config::morphKey()
        )->using(ModelHasRole::class);
    }

    /**
     * @return HasMany<RoleApprovalLimit, $this>
     */
    public function approvalLimits(): HasMany
    {
        return $this->hasMany(RoleApprovalLimit::class);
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
            'alert_on_new_device' => 'boolean',
            'is_system' => 'boolean',
        ];
    }
}
