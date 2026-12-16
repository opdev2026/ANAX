<?php

namespace App\Filament\Resources\MarkdownRules\Pages;

use App\Filament\Resources\MarkdownRules\MarkdownRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMarkdownRules extends ListRecords
{
    protected static string $resource = MarkdownRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
