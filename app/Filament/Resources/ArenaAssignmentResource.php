<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArenaAssignmentResource\Pages\ManageArenaAssignmentRecords;
use App\Filament\Support\ManagementResource;
use App\Models\ArenaAssignment;

class ArenaAssignmentResource extends ManagementResource
{
    protected static ?string $model = ArenaAssignment::class;

    public static function getPages(): array
    {
        return ['index' => ManageArenaAssignmentRecords::route('/')];
    }
}
