<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TeamResource\Pages\ManageTeamRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Team;

class TeamResource extends ManagementResource
{
    protected static ?string $model = Team::class;

    public static function getPages(): array
    {
        return ['index' => ManageTeamRecords::route('/')];
    }
}
