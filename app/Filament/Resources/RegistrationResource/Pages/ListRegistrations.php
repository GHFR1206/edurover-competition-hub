<?php

namespace App\Filament\Resources\RegistrationResource\Pages;

use App\Filament\Resources\RegistrationResource;
use Filament\Resources\Pages\ListRecords;

class ListRegistrations extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }

    protected static string $resource = RegistrationResource::class;
}
