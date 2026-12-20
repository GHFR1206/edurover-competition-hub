<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RunLapResource\Pages\ManageRunLapRecords;
use App\Filament\Support\ManagementResource;
use App\Models\RunLap;

class RunLapResource extends ManagementResource
{
    protected static ?string $model = RunLap::class;

    public static function getPages(): array
    {
        return ['index' => ManageRunLapRecords::route('/')];
    }
}
