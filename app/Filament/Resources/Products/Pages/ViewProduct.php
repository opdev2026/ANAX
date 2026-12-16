<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\Schemas\ProductForm;
use Filament\Schemas\Schema;

/**
 * Read-only product page for users who may view but not edit (sellers, cashiers, cpa).
 */
class ViewProduct extends EditProduct
{
    public function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema)->disabled();
    }

    /**
     * Viewing needs view_product, not update_product (EditRecord would authorize update).
     */
    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canView($this->getRecord()), 403);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
