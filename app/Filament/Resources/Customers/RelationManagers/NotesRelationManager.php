<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\CustomerNoteType;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $title = 'Notes & calls';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Select::make('type')->options(CustomerNoteType::class)->required()->default('note'),
                Textarea::make('body')->required()->maxLength(5000),
                DatePicker::make('follow_up_on'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('author:id,name'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('body')->limit(80),
                TextColumn::make('author.name')->label('By'),
                TextColumn::make('follow_up_on')->date(),
                TextColumn::make('created_at')->dateTime(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id()]),
            ])
            ->defaultSort('id', 'desc');
    }
}
