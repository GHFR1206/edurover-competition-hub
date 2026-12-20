<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ScoreLineResource\Pages\ManageScoreLineRecords;
use App\Filament\Support\ManagementResource;
use App\Models\ScoreLine;

class ScoreLineResource extends ManagementResource
{
    protected static ?string $model = ScoreLine::class;

    public static function getPages(): array
    {
        return ['index' => ManageScoreLineRecords::route('/')];
    }
}
