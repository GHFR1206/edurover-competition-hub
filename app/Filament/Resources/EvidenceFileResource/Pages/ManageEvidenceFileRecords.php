<?php

namespace App\Filament\Resources\EvidenceFileResource\Pages;

use App\Filament\Resources\EvidenceFileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEvidenceFileRecords extends ManageRecords
{
    protected static string $resource = EvidenceFileResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
