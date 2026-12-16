<?php

namespace App\Services\Vendors;

use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Vendor master data: create, update, hold and release, and delete-or-deactivate.
 *
 * Status and hold reason change only through the hold methods, never through mass assignment.
 */
class VendorService
{
    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function create(User $actor, array $attributes): Vendor
    {
        Gate::forUser($actor)->authorize('create', Vendor::class);

        return Vendor::query()->create([
            ...Arr::except($attributes, ['status', 'hold_reason']),
            'status' => VendorStatus::Active,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function update(User $actor, Vendor $vendor, array $attributes): Vendor
    {
        Gate::forUser($actor)->authorize('update', $vendor);

        $vendor->fill(Arr::except($attributes, ['status', 'hold_reason', 'code']))->save();

        return $vendor;
    }

    /**
     * Blocks new purchase orders (Phase 05) until the hold is released.
     *
     * @throws AuthorizationException
     * @throws VendorException when the reason is blank
     */
    public function placeOnHold(User $actor, Vendor $vendor, string $reason): Vendor
    {
        Gate::forUser($actor)->authorize('hold_vendor');

        if (trim($reason) === '') {
            throw VendorException::holdReasonRequired();
        }

        $vendor->forceFill([
            'status' => VendorStatus::OnHold,
            'hold_reason' => trim($reason),
        ])->save();

        return $vendor;
    }

    /**
     * @throws AuthorizationException
     * @throws VendorException when the vendor is not on hold
     */
    public function releaseHold(User $actor, Vendor $vendor): Vendor
    {
        Gate::forUser($actor)->authorize('hold_vendor');

        if ($vendor->status !== VendorStatus::OnHold) {
            throw VendorException::notOnHold();
        }

        $vendor->forceFill([
            'status' => VendorStatus::Active,
            'hold_reason' => null,
        ])->save();

        return $vendor;
    }

    /**
     * Soft-deletes the vendor when no transaction references it. Otherwise the vendor becomes Inactive and the
     * delete is refused.
     *
     * @return bool True when the vendor was deleted, false when it was deactivated instead.
     *
     * @throws AuthorizationException
     */
    public function deleteOrDeactivate(User $actor, Vendor $vendor): bool
    {
        Gate::forUser($actor)->authorize('delete', $vendor);

        return DB::transaction(function () use ($vendor): bool {
            if ($vendor->hasTransactions()) {
                $vendor->forceFill(['status' => VendorStatus::Inactive])->save();

                return false;
            }

            return (bool) $vendor->delete();
        });
    }
}
