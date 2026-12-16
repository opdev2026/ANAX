<?php

namespace App\Services\Agreements;

use App\Enums\AgreementStatus;
use App\Models\DistributionAgreement;
use App\Models\Product;
use App\Models\User;
use App\Services\Alerts\ManagerAlertService;
use App\Services\Numbering\DocumentNumberService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Distribution agreement lifecycle (Active, Expiring, Expired) and product coverage by agreements.
 */
class AgreementService
{
    public function __construct(
        private ManagerAlertService $alerts,
        private DocumentNumberService $numbers,
    ) {}

    /**
     * Creates an agreement with the next AGR number and the status its dates give it.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function create(User $actor, array $attributes): DistributionAgreement
    {
        Gate::forUser($actor)->authorize('create', DistributionAgreement::class);

        return DB::transaction(function () use ($attributes): DistributionAgreement {
            $agreement = new DistributionAgreement(Arr::except($attributes, ['number', 'status']));
            $agreement->number = $this->numbers->next('distribution_agreement');
            $agreement->status = $this->statusOn($agreement, now()->startOfDay());
            $agreement->save();

            return $agreement;
        });
    }

    /**
     * Updates an agreement and, unless it is a draft or terminated, recomputes its status from the new dates.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function update(User $actor, DistributionAgreement $agreement, array $attributes): DistributionAgreement
    {
        Gate::forUser($actor)->authorize('update', $agreement);

        $agreement->fill(Arr::except($attributes, ['number', 'status']));

        if (in_array($agreement->status, [AgreementStatus::Active, AgreementStatus::Expiring, AgreementStatus::Expired], true)) {
            $agreement->status = $this->statusOn($agreement, now()->startOfDay());
        }

        $agreement->save();

        return $agreement;
    }

    /**
     * Moves Active and Expiring agreements to Expiring or Expired from their end dates and alerts Managers and
     * Owners on each change. Drafts and terminated agreements are left alone.
     *
     * @return int Number of agreements whose status changed.
     */
    public function refreshStatuses(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $changed = 0;

        DistributionAgreement::query()
            ->with('vendor:id,legal_name')
            ->whereIn('status', [AgreementStatus::Active->value, AgreementStatus::Expiring->value])
            ->chunkById(200, function ($agreements) use ($today, &$changed): void {
                foreach ($agreements as $agreement) {
                    $next = $this->statusOn($agreement, $today);

                    if ($next === $agreement->status) {
                        continue;
                    }

                    DB::transaction(fn () => $agreement->forceFill(['status' => $next])->save());
                    $changed++;

                    if (in_array($next, [AgreementStatus::Expiring, AgreementStatus::Expired], true)) {
                        $this->alerts->notifyManagersAndOwners(
                            "Distribution agreement {$next->getLabel()}",
                            "{$agreement->number} with {$agreement->vendor->legal_name} is {$next->getLabel()} (ends "
                            .$agreement->ends_on->toFormattedDateString().').',
                        );
                    }
                }
            });

        return $changed;
    }

    /**
     * The status an agreement should have on a given day, from its dates. Only Active and Expiring are computed.
     */
    public function statusOn(DistributionAgreement $agreement, CarbonInterface $today): AgreementStatus
    {
        if ($agreement->ends_on !== null) {
            if ($agreement->ends_on->lt($today)) {
                return AgreementStatus::Expired;
            }

            if ($agreement->ends_on->lte($today->copy()->addDays((int) $agreement->alert_days_before_end))) {
                return AgreementStatus::Expiring;
            }
        }

        return AgreementStatus::Active;
    }

    /**
     * The coverage status a product reports from the agreements that name it directly or through its brand.
     * Active when any covering agreement is Active, else Expiring, else Expired. Null when no agreement covers it.
     * Draft and terminated agreements do not count.
     */
    public function agreementStatusFor(Product $product): ?AgreementStatus
    {
        $statuses = DistributionAgreement::query()
            ->whereIn('status', [
                AgreementStatus::Active->value,
                AgreementStatus::Expiring->value,
                AgreementStatus::Expired->value,
            ])
            ->where(function ($query) use ($product): void {
                $query->whereHas('products', fn ($products) => $products->whereKey($product->getKey()));

                if ($product->brand_id !== null) {
                    $query->orWhereHas('brands', fn ($brands) => $brands->whereKey($product->brand_id));
                }
            })
            ->distinct()
            ->pluck('status')
            ->map(fn (mixed $status): AgreementStatus => $status instanceof AgreementStatus ? $status : AgreementStatus::from((string) $status));

        foreach ([AgreementStatus::Active, AgreementStatus::Expiring, AgreementStatus::Expired] as $priority) {
            if ($statuses->contains($priority)) {
                return $priority;
            }
        }

        return null;
    }
}
