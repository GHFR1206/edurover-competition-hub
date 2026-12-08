<?php

namespace App\Filament\Resources\TelemetryAttributeResource\Pages;

use App\Filament\Resources\TelemetryAttributeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTelemetryAttribute extends EditRecord
{
    protected static string $resource = TelemetryAttributeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
