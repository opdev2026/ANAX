<?php

namespace App\Filament\Resources\ApprovalDelegations\Schemas;

use App\Enums\ApprovalRuleKey;
use App\Models\User;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ApprovalDelegationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Delegation')
                    ->columns(2)
                    ->components([
                        Select::make('delegator_id')
                            ->label('Delegator')
                            ->options(fn (): array => User::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (): bool => auth()->user()?->can('manage_approval_delegations') ?? false)
                            ->required(fn (): bool => auth()->user()?->can('manage_approval_delegations') ?? false),
                        Select::make('delegate_id')
                            ->label('Delegate to')
                            ->options(fn (): array => User::query()
                                ->active()
                                ->whereNot('id', auth()->id())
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
                            ->options(ApprovalRuleKey::class)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
