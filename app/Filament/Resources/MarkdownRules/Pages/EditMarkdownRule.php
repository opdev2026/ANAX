<?php

namespace App\Filament\Resources\MarkdownRules\Pages;

use App\Filament\Resources\MarkdownRules\MarkdownRuleResource;
use App\Filament\Resources\MarkdownRules\Schemas\MarkdownRuleForm;
use App\Models\MarkdownRule;
use Filament\Resources\Pages\EditRecord;

class EditMarkdownRule extends EditRecord
{
    protected static string $resource = MarkdownRuleResource::class;

    /**
     * The scope picker is not a column: it is derived from which target column is set.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var MarkdownRule $rule */
        $rule = $this->getRecord();

        $scope = match (true) {
            $rule->product_id !== null => MarkdownRuleForm::SCOPE_PRODUCT,
            $rule->category_id !== null => MarkdownRuleForm::SCOPE_CATEGORY,
            default => MarkdownRuleForm::SCOPE_TYPE,
        };

        return [...$data, 'scope' => $scope];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MarkdownRuleResource::normalizeScope($data);
    }
}
