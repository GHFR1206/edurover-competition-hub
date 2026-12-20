<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TelemetryEventResource\Pages\ManageTelemetryEventRecords;
use App\Filament\Support\ManagementResource;
use App\Models\TelemetryEvent;

class TelemetryEventResource extends ManagementResource
{
    protected static ?string $model = TelemetryEvent::class;

    public static function getPages(): array
    {
        return ['index' => ManageTelemetryEventRecords::route('/')];
    }
}
