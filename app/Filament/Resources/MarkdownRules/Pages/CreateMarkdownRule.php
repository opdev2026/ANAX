<?php

namespace App\Filament\Resources\MarkdownRules\Pages;

use App\Filament\Resources\MarkdownRules\MarkdownRuleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMarkdownRule extends CreateRecord
{
    protected static string $resource = MarkdownRuleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return MarkdownRuleResource::normalizeScope($data);
    }
}
