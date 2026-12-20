<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HeatSlotResource\Pages\ManageHeatSlotRecords;
use App\Filament\Support\ManagementResource;
use App\Models\HeatSlot;

class HeatSlotResource extends ManagementResource
{
    protected static ?string $model = HeatSlot::class;

    public static function getPages(): array
    {
        return ['index' => ManageHeatSlotRecords::route('/')];
    }
}
