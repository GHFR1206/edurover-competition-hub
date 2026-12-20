<?php

namespace App\Filament\Resources\RunLapResource\Pages;

use App\Filament\Resources\RunLapResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRunLapRecords extends ManageRecords
{
    protected static string $resource = RunLapResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
