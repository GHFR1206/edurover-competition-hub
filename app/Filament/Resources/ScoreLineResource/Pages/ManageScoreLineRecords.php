<?php

namespace App\Filament\Resources\ScoreLineResource\Pages;

use App\Filament\Resources\ScoreLineResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageScoreLineRecords extends ManageRecords
{
    protected static string $resource = ScoreLineResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
