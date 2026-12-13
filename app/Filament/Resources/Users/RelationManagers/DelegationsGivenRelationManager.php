<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\ApprovalRuleKey;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DelegationsGivenRelationManager extends RelationManager
{
    protected static string $relationship = 'delegationsGiven';

    protected static ?string $title = 'Delegations given';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Delegation')
                    ->columns(2)
                    ->components([
                        Select::make('delegate_id')
                            ->label('Delegate to')
                            ->options(fn (): array => User::query()
                                ->active()
                                ->whereNot('id', $this->getOwnerRecord()->getKey())
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                        DateTimePicker::make('starts_at')->required(),
                        DateTimePicker::make('ends_at')->required()->after('starts_at'),
                        Select::make('rule_keys')
                            ->label('Rules (empty means all)')
                            ->multiple()
                            ->options(ApprovalRuleKey::class),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('delegate.name')->label('Delegate'),
                TextColumn::make('starts_at')->dateTime()->sortable(),
                TextColumn::make('ends_at')->dateTime()->sortable(),
                TextColumn::make('rule_keys')
                    ->label('Rules')
                    ->formatStateUsing(fn (?array $state): string => blank($state) ? 'All rules' : implode(', ', $state)),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateFormDataUsing(fn (array $data): array => [
                        ...$data,
                        'delegator_id' => $this->getOwnerRecord()->getKey(),
                        'created_by' => auth()->id(),
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
