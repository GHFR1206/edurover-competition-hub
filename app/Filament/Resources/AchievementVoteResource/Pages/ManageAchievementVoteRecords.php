<?php

namespace App\Filament\Resources\AchievementVoteResource\Pages;

use App\Filament\Resources\AchievementVoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAchievementVoteRecords extends ManageRecords
{
    protected static string $resource = AchievementVoteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
