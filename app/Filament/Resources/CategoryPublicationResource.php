<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryPublicationResource\Pages\ManageCategoryPublicationRecords;
use App\Filament\Support\ManagementResource;
use App\Models\CategoryPublication;

class CategoryPublicationResource extends ManagementResource
{
    protected static ?string $model = CategoryPublication::class;

    public static function getPages(): array
    {
        return ['index' => ManageCategoryPublicationRecords::route('/')];
    }
}
