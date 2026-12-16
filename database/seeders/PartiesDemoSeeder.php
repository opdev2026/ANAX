<?php

namespace Database\Seeders;

use App\Enums\AddressType;
use App\Enums\AgreementStatus;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerContact;
use App\Models\DistributionAgreement;
use App\Models\PaymentTerm;
use App\Models\ProductUnit;
use App\Models\ResaleCertificate;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Models\VendorProduct;
use App\Services\Vendors\VendorCostService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Local demo parties: vendors with agreements and vendor prices, and customers of each type with addresses, contacts
 * and certificates. Runs the real services and is idempotent by code, email and title.
 */
class PartiesDemoSeeder extends Seeder
{
    public function run(VendorCostService $costs): void
    {
        $this->call([CatalogSeeder::class, PaymentTermSeeder::class, DocumentSequenceSeeder::class]);

        $actor = User::query()->withRole('owner')->firstOrFail();

        $net30 = PaymentTerm::query()->where('code', 'NET30')->firstOrFail();
        $cod = PaymentTerm::query()->where('code', 'COD')->firstOrFail();

        $units = ProductUnit::query()->with('product')->whereHas('product')->orderBy('id')->limit(4)->get();
        $brand = Brand::query()->where('slug', 'harbor-foods')->first();

        $harbor = Vendor::query()->firstOrCreate(['code' => 'V-HARBOR'], [
            'legal_name' => 'Harbor Foods Distribution LLC',
            'type' => VendorType::BrandOwner,
            'status' => VendorStatus::Active,
            'payment_term_id' => $net30->getKey(),
            'lead_time_days' => 5,
            'minimum_order_cents' => 25000,
            'tax_id' => '12-3456789',
            'is_1099_eligible' => true,
        ]);

        $coastal = Vendor::query()->firstOrCreate(['code' => 'V-COASTAL'], [
            'legal_name' => 'Coastal Closeouts Inc.',
            'type' => VendorType::CloseoutSource,
            'status' => VendorStatus::Active,
            'payment_term_id' => $cod->getKey(),
            'lead_time_days' => 2,
            'tax_id' => '98-7654321',
        ]);

        Vendor::query()->firstOrCreate(['code' => 'V-OLDMILL'], [
            'legal_name' => 'Old Mill Grains',
            'type' => VendorType::Manufacturer,
            'status' => VendorStatus::OnHold,
            'hold_reason' => 'Missing W-9',
            'payment_term_id' => $net30->getKey(),
            'lead_time_days' => 14,
        ]);

        foreach ([$harbor, $coastal] as $vendor) {
            VendorContact::query()->firstOrCreate(
                ['vendor_id' => $vendor->getKey(), 'email' => 'orders@'.$vendor->code.'.example.test'],
                ['name' => 'Order desk', 'title' => 'Sales', 'phone' => '(555) 010-0100', 'is_primary' => true, 'receives_po' => true],
            );
        }

        DistributionAgreement::query()->firstOrCreate(['title' => 'Harbor Foods exclusive West Coast'], [
            'vendor_id' => $harbor->getKey(),
            'status' => AgreementStatus::Active,
            'territory' => ['CA', 'OR', 'WA'],
            'starts_on' => now()->subMonths(3)->toDateString(),
            'ends_on' => now()->addMonths(9)->toDateString(),
            'is_exclusive' => true,
            'pricing_terms' => 'Net cost per case, reviewed quarterly.',
            'rebate_terms' => [['type' => 'rebate', 'basis' => '% of purchases', 'rate' => 2]],
        ])->brands()->syncWithoutDetaching(array_filter([$brand?->getKey()]));

        DistributionAgreement::query()->firstOrCreate(['title' => 'Coastal closeout terms'], [
            'vendor_id' => $coastal->getKey(),
            'status' => AgreementStatus::Active,
            'territory' => ['CA'],
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
        ]);

        foreach ($units as $index => $unit) {
            $vendor = $index % 2 === 0 ? $harbor : $coastal;

            $alreadyPriced = VendorProduct::query()
                ->where('vendor_id', $vendor->getKey())
                ->where('product_unit_id', $unit->getKey())
                ->exists();

            if (! $alreadyPriced) {
                $costs->setCost(
                    actor: $actor,
                    vendor: $vendor,
                    product: $unit->product,
                    unit: $unit,
                    costCents: 1200 + ($index * 150),
                    effectiveFrom: Carbon::now()->subMonths(2),
                    attributes: [
                        'vendor_part_number' => 'VPN-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                        'case_pack_text' => '12/CS',
                        'is_preferred' => $vendor === $harbor,
                    ],
                    breaks: [['min_qty' => 10, 'cost_cents' => 1100 + ($index * 150)]],
                );
            }
        }

        $this->seedCustomers($cod, $net30);
    }

    private function seedCustomers(PaymentTerm $cod, PaymentTerm $net30): void
    {
        $retail = Customer::query()->firstOrCreate(['email' => 'walkin@demo.example.test'], [
            'type' => CustomerType::Retail,
            'status' => CustomerStatus::Active,
            'first_name' => 'Walk',
            'last_name' => 'In',
            'phone' => '(555) 010-0200',
            'payment_term_id' => $cod->getKey(),
            'source' => 'counter',
        ]);

        $online = Customer::query()->firstOrCreate(['email' => 'online@demo.example.test'], [
            'type' => CustomerType::Online,
            'status' => CustomerStatus::Active,
            'first_name' => 'Online',
            'last_name' => 'Shopper',
            'phone' => '(555) 010-0300',
            'payment_term_id' => $cod->getKey(),
            'source' => 'online',
        ]);

        $wholesale = Customer::query()->firstOrCreate(['email' => 'buyer@grocer.example.test'], [
            'type' => CustomerType::Wholesale,
            'status' => CustomerStatus::PendingApproval,
            'business_name' => 'Corner Grocer Co.',
            'phone' => '(555) 010-0400',
            'payment_term_id' => $cod->getKey(),
            'source' => 'phone',
        ]);

        $approved = Customer::query()->firstOrCreate(['email' => 'orders@bayside.example.test'], [
            'type' => CustomerType::Wholesale,
            'status' => CustomerStatus::Active,
            'business_name' => 'Bayside Market',
            'phone' => '(555) 010-0500',
            'payment_term_id' => $net30->getKey(),
            'credit_limit_cents' => 500000,
            'source' => 'phone',
        ]);

        foreach ([$retail, $online, $wholesale, $approved] as $customer) {
            CustomerAddress::query()->firstOrCreate(
                ['customer_id' => $customer->getKey(), 'type' => AddressType::Shipping->value, 'line1' => '100 Demo Way'],
                ['label' => 'Main', 'city' => 'Oakland', 'state' => 'CA', 'zip' => '94601', 'country' => 'US', 'is_default' => true],
            );

            CustomerContact::query()->firstOrCreate(
                ['customer_id' => $customer->getKey(), 'email' => 'contact@'.$customer->getKey().'.example.test'],
                ['name' => 'Account contact', 'title' => 'Buyer', 'phone' => '(555) 010-0600', 'receives_invoices' => true, 'receives_statements' => true],
            );
        }

        ResaleCertificate::query()->firstOrCreate(['customer_id' => $approved->getKey(), 'type' => CertificateType::ResalePermit->value], [
            'number' => 'RP-DEMO-0001',
            'state' => 'CA',
            'issued_on' => now()->subYear()->toDateString(),
            'expires_on' => now()->addMonths(10)->toDateString(),
            'status' => CertificateStatus::Valid,
            'verified_at' => now(),
        ]);

        ResaleCertificate::query()->firstOrCreate(['customer_id' => $wholesale->getKey(), 'type' => CertificateType::ResalePermit->value], [
            'number' => 'RP-DEMO-0002',
            'state' => 'CA',
            'issued_on' => now()->subMonths(2)->toDateString(),
            'expires_on' => now()->addYear()->toDateString(),
            'status' => CertificateStatus::Pending,
        ]);
    }
}
