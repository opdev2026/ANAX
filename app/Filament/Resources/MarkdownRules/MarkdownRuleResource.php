<?php

namespace App\Filament\Resources\MarkdownRules;

use App\Filament\Resources\MarkdownRules\Pages\CreateMarkdownRule;
use App\Filament\Resources\MarkdownRules\Pages\EditMarkdownRule;
use App\Filament\Resources\MarkdownRules\Pages\ListMarkdownRules;
use App\Filament\Resources\MarkdownRules\Schemas\MarkdownRuleForm;
use App\Filament\Resources\MarkdownRules\Tables\MarkdownRulesTable;
use App\Models\MarkdownRule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class MarkdownRuleResource extends Resource
{
    protected static ?string $model = MarkdownRule::class;

    protected static ?string $slug = 'markdown-rules';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return MarkdownRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MarkdownRulesTable::configure($table);
    }

    /**
     * Clears the columns of the scopes that were not picked, so switching scope never leaves a stale target behind.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeScope(array $data): array
    {
        $scope = $data['scope'] ?? null;

        unset($data['scope']);

        if ($scope !== MarkdownRuleForm::SCOPE_CATEGORY) {
            $data['category_id'] = null;
        }

        if ($scope !== MarkdownRuleForm::SCOPE_PRODUCT) {
            $data['product_id'] = null;
        }

        if ($scope !== MarkdownRuleForm::SCOPE_TYPE) {
            $data['applies_to_type'] = null;
        }

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarkdownRules::route('/'),
            'create' => CreateMarkdownRule::route('/create'),
            'edit' => EditMarkdownRule::route('/{record}/edit'),
        ];
    }
}
