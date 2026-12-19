<?php

namespace App\Filament\Resources\ReorderSuggestions\Pages;

use App\Enums\ReorderSuggestionStatus;
use App\Filament\Resources\ReorderSuggestions\ReorderSuggestionResource;
use App\Services\Purchasing\ReorderService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListReorderSuggestions extends ListRecords
{
    protected static string $resource = ReorderSuggestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('regenerate')
                ->label('Regenerate today')
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->visible(fn (): bool => auth()->user()?->can('convert_reorder_suggestions') ?? false)
                ->action(function (ReorderService $reorders): void {
                    $count = $reorders->generate();

                    Notification::make()->title("{$count} suggestion(s) generated")->success()->send();
                }),
        ];
    }

    /**
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ReorderSuggestionStatus::Open->value)),
            'converted' => Tab::make('Converted')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ReorderSuggestionStatus::Converted->value)),
            'dismissed' => Tab::make('Dismissed')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ReorderSuggestionStatus::Dismissed->value)),
        ];
    }
}
