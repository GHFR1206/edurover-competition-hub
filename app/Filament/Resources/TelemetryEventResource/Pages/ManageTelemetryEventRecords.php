<?php

namespace App\Filament\Resources\TelemetryEventResource\Pages;

use App\Filament\Resources\TelemetryEventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTelemetryEventRecords extends ManageRecords
{
    protected static string $resource = TelemetryEventResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
