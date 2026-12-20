<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AchievementEventResource\Pages\ManageAchievementEventRecords;
use App\Filament\Support\ManagementResource;
use App\Models\AchievementEvent;

class AchievementEventResource extends ManagementResource
{
    protected static ?string $model = AchievementEvent::class;

    public static function getPages(): array
    {
        return ['index' => ManageAchievementEventRecords::route('/')];
    }
}
