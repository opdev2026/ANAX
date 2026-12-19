<?php

namespace App\Filament\Resources\LabelPrintJobs;

use App\Filament\Resources\LabelPrintJobs\Pages\ListLabelPrintJobs;
use App\Filament\Resources\LabelPrintJobs\Tables\LabelPrintJobsTable;
use App\Models\LabelPrintJob;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Label print jobs: the queue of labels to print. Jobs are created by receiving, by the print labels page or by a
 * record's print action; here they are listed, opened, reprinted and marked printed.
 */
class LabelPrintJobResource extends Resource
{
    protected static ?string $model = LabelPrintJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $modelLabel = 'label print job';

    protected static ?string $pluralModelLabel = 'label print jobs';

    public static function table(Table $table): Table
    {
        return LabelPrintJobsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLabelPrintJobs::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
