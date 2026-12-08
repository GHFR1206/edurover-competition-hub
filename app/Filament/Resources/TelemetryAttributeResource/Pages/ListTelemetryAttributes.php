<?php

namespace App\Filament\Resources\TelemetryAttributeResource\Pages;

use App\Filament\Resources\TelemetryAttributeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTelemetryAttributes extends ListRecords
{
    protected static string $resource = TelemetryAttributeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
