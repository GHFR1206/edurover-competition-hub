<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ScoreResource\Pages\ManageScoreRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Score;

class ScoreResource extends ManagementResource
{
    protected static ?string $model = Score::class;

    public static function getPages(): array
    {
        return ['index' => ManageScoreRecords::route('/')];
    }
}
