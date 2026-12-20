<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SchoolResource\Pages\ManageSchoolRecords;
use App\Filament\Support\ManagementResource;
use App\Models\School;

class SchoolResource extends ManagementResource
{
    protected static ?string $model = School::class;

    public static function getPages(): array
    {
        return ['index' => ManageSchoolRecords::route('/')];
    }
}
