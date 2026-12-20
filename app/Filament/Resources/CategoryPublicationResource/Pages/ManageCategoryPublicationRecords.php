<?php

namespace App\Filament\Resources\CategoryPublicationResource\Pages;

use App\Filament\Resources\CategoryPublicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategoryPublicationRecords extends ManageRecords
{
    protected static string $resource = CategoryPublicationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
