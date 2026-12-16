<?php

namespace App\Filament\Resources\DistributionAgreements;

use App\Filament\Resources\DistributionAgreements\Pages\CreateDistributionAgreement;
use App\Filament\Resources\DistributionAgreements\Pages\EditDistributionAgreement;
use App\Filament\Resources\DistributionAgreements\Pages\ListDistributionAgreements;
use App\Filament\Resources\DistributionAgreements\Schemas\DistributionAgreementForm;
use App\Filament\Resources\DistributionAgreements\Tables\DistributionAgreementsTable;
use App\Models\DistributionAgreement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DistributionAgreementResource extends Resource
{
    protected static ?string $model = DistributionAgreement::class;

    protected static ?string $slug = 'distribution-agreements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = 'Purchasing';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        return DistributionAgreementForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DistributionAgreementsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDistributionAgreements::route('/'),
            'create' => CreateDistributionAgreement::route('/create'),
            'edit' => EditDistributionAgreement::route('/{record}/edit'),
        ];
    }
}
