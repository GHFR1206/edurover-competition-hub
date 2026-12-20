<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CoachResource\Pages\ManageCoachRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Coach;

class CoachResource extends ManagementResource
{
    protected static ?string $model = Coach::class;

    public static function getPages(): array
    {
        return ['index' => ManageCoachRecords::route('/')];
    }
}
