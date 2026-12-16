<?php

namespace App\Services\Customers;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Models\Customer;
use App\Models\ResaleCertificate;
use App\Models\User;
use App\Services\Alerts\ManagerAlertService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Resale certificates: verification by a manager, expiry, and the tax exemption each customer derives from a valid
 * permit. An expired permit makes the customer taxable but leaves the account Active.
 */
class ResaleCertificateService
{
    public function __construct(private ManagerAlertService $alerts) {}

    /**
     * @throws AuthorizationException
     */
    public function verify(User $verifier, ResaleCertificate $certificate): ResaleCertificate
    {
        Gate::forUser($verifier)->authorize('approve_wholesale_account_approval');

        return DB::transaction(function () use ($verifier, $certificate): ResaleCertificate {
            $certificate->forceFill([
                'status' => CertificateStatus::Valid,
                'verified_by' => $verifier->getKey(),
                'verified_at' => now(),
            ])->save();

            $this->recomputeTaxExemption($certificate->customer()->firstOrFail());

            return $certificate;
        });
    }

    /**
     * Expires valid certificates whose end date has passed, alerts Managers and Owners, and recomputes the tax
     * exemption of every exempt customer.
     *
     * @return int Number of certificates expired.
     */
    public function refreshStatuses(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $expired = 0;

        ResaleCertificate::query()
            ->with('customer:id,account_number,display_name')
            ->where('status', CertificateStatus::Valid->value)
            ->whereDate('expires_on', '<', $today->toDateString())
            ->chunkById(200, function ($certificates) use (&$expired): void {
                foreach ($certificates as $certificate) {
                    $certificate->forceFill(['status' => CertificateStatus::Expired])->save();
                    $expired++;

                    $this->alerts->notifyManagersAndOwners(
                        'Resale permit expired',
                        "The resale permit for {$certificate->customer->display_name} ({$certificate->customer->account_number}) expired on "
                        .$certificate->expires_on->toFormattedDateString().'.',
                    );
                }
            });

        Customer::query()
            ->where('is_tax_exempt', true)
            ->chunkById(200, function ($customers): void {
                foreach ($customers as $customer) {
                    $this->recomputeTaxExemption($customer);
                }
            });

        return $expired;
    }

    /**
     * Sets is_tax_exempt from whether a valid resale permit covers today. Saves only when the flag changes.
     */
    public function recomputeTaxExemption(Customer $customer): bool
    {
        $exempt = ResaleCertificate::query()
            ->where('customer_id', $customer->getKey())
            ->where('type', CertificateType::ResalePermit->value)
            ->where('status', CertificateStatus::Valid->value)
            ->whereDate('expires_on', '>=', now()->toDateString())
            ->exists();

        if ((bool) $customer->is_tax_exempt !== $exempt) {
            $customer->forceFill(['is_tax_exempt' => $exempt])->save();
        }

        return $exempt;
    }
}
