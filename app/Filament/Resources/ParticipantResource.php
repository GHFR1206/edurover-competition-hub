<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ParticipantResource\Pages\ManageParticipantRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Participant;

class ParticipantResource extends ManagementResource
{
    protected static ?string $model = Participant::class;

    public static function getPages(): array
    {
        return ['index' => ManageParticipantRecords::route('/')];
    }
}
