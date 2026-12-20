<?php

namespace App\Filament\Resources\ArenaAssignmentResource\Pages;

use App\Filament\Resources\ArenaAssignmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArenaAssignmentRecords extends ManageRecords
{
    protected static string $resource = ArenaAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
