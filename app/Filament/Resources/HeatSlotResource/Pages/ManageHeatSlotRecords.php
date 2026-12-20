<?php

namespace App\Filament\Resources\HeatSlotResource\Pages;

use App\Filament\Resources\HeatSlotResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageHeatSlotRecords extends ManageRecords
{
    protected static string $resource = HeatSlotResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
