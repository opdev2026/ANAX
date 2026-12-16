<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Services\Catalog\ProductService;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    public function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema, creating: true);
    }

    /**
     * Units (with barcodes) go through ProductService, which creates the piece unit. Images and variant
     * attributes are saved by Filament after the record exists.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(ProductService::class)->create(
            Arr::except($data, ['units', 'images', 'variantAttributes']),
            $data['units'] ?? [],
        );
    }
}
