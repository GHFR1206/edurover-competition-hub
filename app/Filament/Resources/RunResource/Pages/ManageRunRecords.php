<?php

namespace App\Filament\Resources\RunResource\Pages;

use App\Filament\Resources\RunResource;
use App\Models\Run;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRunRecords extends ManageRecords
{
    protected static string $resource = RunResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->using(fn (array $data) => Run::createNextAttempt($data))];
    }
}
