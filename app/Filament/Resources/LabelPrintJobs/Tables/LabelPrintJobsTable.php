<?php

namespace App\Filament\Resources\LabelPrintJobs\Tables;

use App\Enums\LabelPrintStatus;
use App\Enums\LabelType;
use App\Models\LabelPrintJob;
use App\Services\Labels\LabelPrintService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LabelPrintJobsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['requester']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('copies')->sortable(),
                TextColumn::make('printer')->placeholder('Default'),
                TextColumn::make('requester.name')->label('Requested by')->placeholder('—'),
                TextColumn::make('printed_at')->label('Printed')->dateTime()->placeholder('Not printed'),
                TextColumn::make('created_at')->label('Queued')->dateTime(),
            ])
            ->filters([
                SelectFilter::make('status')->options(LabelPrintStatus::class),
                SelectFilter::make('type')->options(LabelType::class),
            ])
            ->recordActions([
                self::open(),
                self::reprint(),
                self::markPrinted(),
            ]);
    }

    private static function open(): Action
    {
        return Action::make('open')
            ->label('Open label')
            ->icon(Heroicon::OutlinedDocumentText)
            ->url(fn (LabelPrintJob $record): string => route('filament.admin.label-print-jobs.html', $record), shouldOpenInNewTab: true);
    }

    private static function reprint(): Action
    {
        return Action::make('reprint')
            ->label('Reprint')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (): bool => auth()->user()?->can('print_labels') ?? false)
            ->action(function (LabelPrintJob $record, LabelPrintService $labels): void {
                $labels->reprint(auth()->user(), $record);

                Notification::make()->title('Label queued again')->success()->send();
            });
    }

    private static function markPrinted(): Action
    {
        return Action::make('markPrinted')
            ->label('Mark printed')
            ->icon(Heroicon::OutlinedCheck)
            ->visible(fn (LabelPrintJob $record): bool => $record->status !== LabelPrintStatus::Printed && (auth()->user()?->can('print_labels') ?? false))
            ->action(function (LabelPrintJob $record, LabelPrintService $labels): void {
                $labels->markPrinted(auth()->user(), $record);

                Notification::make()->title('Marked printed')->success()->send();
            });
    }
}
