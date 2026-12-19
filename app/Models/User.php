<?php

namespace App\Models;

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Services\Approvals\ApprovalLimit;
use App\Services\Approvals\ApproverResolver;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Support\Config;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'phone',
    'password',
    'status',
    'pos_pin',
    'home_warehouse_id',
    'login_hours_start',
    'login_hours_end',
    'allowed_ip_ranges',
    'must_reset_password',
    'deactivated_at',
    'deactivated_by',
])]
#[Hidden(['password', 'remember_token', 'pos_pin'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('password')) {
                $user->must_reset_password = false;
            }
        });
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function homeWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'home_warehouse_id');
    }

    /**
     * Roles are linked through the custom pivot model so each assignment gets its own id.
     */
    public function roles(): MorphToMany
    {
        $relation = $this->morphToMany(
            Config::roleModel(),
            'model',
            Config::modelHasRolesTable(),
            Config::morphKey(),
            app(PermissionRegistrar::class)->pivotRole
        )->using(ModelHasRole::class);

        return $relation;
    }

    /**
     * Direct permissions are linked through the custom pivot model so each grant gets its own id.
     */
    public function permissions(): MorphToMany
    {
        return $this->morphToMany(
            Config::permissionModel(),
            'model',
            Config::modelHasPermissionsTable(),
            Config::morphKey(),
            app(PermissionRegistrar::class)->pivotPermission
        )->using(ModelHasPermission::class);
    }

    /**
     * @return HasMany<UserApprovalLimit, $this>
     */
    public function approvalLimits(): HasMany
    {
        return $this->hasMany(UserApprovalLimit::class);
    }

    /**
     * @return HasMany<ApprovalDelegation, $this>
     */
    public function delegationsGiven(): HasMany
    {
        return $this->hasMany(ApprovalDelegation::class, 'delegator_id');
    }

    /**
     * @return HasMany<ApprovalDelegation, $this>
     */
    public function delegationsReceived(): HasMany
    {
        return $this->hasMany(ApprovalDelegation::class, 'delegate_id');
    }

    /**
     * @return HasMany<ApprovalRequest, $this>
     */
    public function approvalRequests(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class, 'requested_by');
    }

    /**
     * @return HasMany<ApprovalRequest, $this>
     */
    public function decidedApprovals(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class, 'decided_by');
    }

    /**
     * @return HasMany<LoginAttempt, $this>
     */
    public function loginAttempts(): HasMany
    {
        return $this->hasMany(LoginAttempt::class);
    }

    /**
     * @return HasMany<UserDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isActive() && $this->can('access_panel_'.$panel->getId());
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Sign-ins from an unknown device raise a security alert for users in these roles.
     */
    public function alertsOnNewDevice(): bool
    {
        return $this->roles()->where('roles.alert_on_new_device', true)->exists();
    }

    /**
     * The user's own override wins; otherwise the most permissive role limit applies.
     * Null means no limit is configured for the rule (permission alone decides).
     */
    public function approvalLimitFor(ApprovalRuleKey $rule): ?ApprovalLimit
    {
        return app(ApproverResolver::class)->limitsForUsers([$this->id], $rule)[$this->id][$rule->value] ?? null;
    }

    public function verifyPin(string $pin): bool
    {
        return filled($this->pos_pin) && Hash::check($pin, $this->pos_pin);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Active->value);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithRole(Builder $query, string $roleName): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $roleName));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->logExcept(['password', 'remember_token', 'pos_pin'])
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pos_pin' => 'hashed',
            'status' => UserStatus::class,
            'allowed_ip_ranges' => 'array',
            'must_reset_password' => 'boolean',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }
}
