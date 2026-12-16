<?php

namespace App\Rules;

use App\Filament\Resources\Products\ProductResource;
use App\Models\ProductBarcode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A barcode is global: one unit of one product. The message links to the product that already owns it.
 */
class UniqueBarcode implements ValidationRule
{
    public function __construct(private ?int $ignoreBarcodeId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $message = self::conflictMessage((string) $value, $this->ignoreBarcodeId);

        if ($message !== null) {
            $fail($message);
        }
    }

    /**
     * The validation message when the barcode belongs to another row, otherwise null. Shared with the services.
     */
    public static function conflictMessage(string $barcode, ?int $ignoreBarcodeId = null): ?string
    {
        $existing = ProductBarcode::query()
            ->with('product:id,sku,name')
            ->where('barcode', $barcode)
            ->when($ignoreBarcodeId !== null, fn ($query) => $query->whereKeyNot($ignoreBarcodeId))
            ->first();

        if ($existing === null) {
            return null;
        }

        $product = $existing->product;

        if ($product === null) {
            return "Barcode {$barcode} is already in use.";
        }

        $url = ProductResource::getUrl('edit', ['record' => $product->getKey()], panel: 'admin');

        return "Barcode {$barcode} is already used by {$product->sku} {$product->name}. Open it: {$url}";
    }
}
