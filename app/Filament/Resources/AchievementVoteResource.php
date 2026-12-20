<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AchievementVoteResource\Pages\ManageAchievementVoteRecords;
use App\Filament\Support\ManagementResource;
use App\Models\AchievementVote;

class AchievementVoteResource extends ManagementResource
{
    protected static ?string $model = AchievementVote::class;

    public static function getPages(): array
    {
        return ['index' => ManageAchievementVoteRecords::route('/')];
    }
}
