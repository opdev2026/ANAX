<?php

namespace App\Filament\Components;

use App\Enums\ApprovalRuleKey;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Approval limit rows for users and roles: one row per rule, a money limit (entered in dollars, stored in cents)
 * or a discount-percent limit for the discount rule. Switching the rule happens in the browser: the field that
 * no longer applies is hidden and cleared with JS, and is not dehydrated, so it is never saved.
 */
class ApprovalLimitsRepeater
{
    private const string PERCENT_RULE = ApprovalRuleKey::DiscountOverLimit->value;

    public static function make(string $label): Repeater
    {
        $percentRule = self::PERCENT_RULE;

        return Repeater::make('approvalLimits')
            ->relationship()
            ->label($label)
            ->columns(3)
            ->components([
                Select::make('rule_key')
                    ->label('Rule')
                    ->options(ApprovalRuleKey::class)
                    ->required()
                    ->distinct()
                    ->afterStateUpdatedJs(<<<JS
                        \$state === '{$percentRule}' ? \$set('max_value_cents', null) : \$set('max_percent', null)
                        JS),
                MoneyInput::make('max_value_cents')
                    ->label('Max value')
                    ->helperText('Empty means unlimited.')
                    ->visibleJs("\$get('rule_key') !== '{$percentRule}'")
                    ->dehydrated(fn (Get $get): bool => self::ruleValue($get('rule_key')) !== self::PERCENT_RULE),
                TextInput::make('max_percent')
                    ->label('Max discount')
                    ->helperText('Empty means unlimited.')
                    ->suffix('%')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->visibleJs("\$get('rule_key') === '{$percentRule}'")
                    ->dehydrated(fn (Get $get): bool => self::ruleValue($get('rule_key')) === self::PERCENT_RULE),
            ])
            ->addActionLabel('Add limit')
            ->defaultItems(0);
    }

    private static function ruleValue(mixed $ruleKey): ?string
    {
        return $ruleKey instanceof ApprovalRuleKey ? $ruleKey->value : $ruleKey;
    }
}
