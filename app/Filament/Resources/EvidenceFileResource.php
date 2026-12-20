<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EvidenceFileResource\Pages\ManageEvidenceFileRecords;
use App\Filament\Support\ManagementResource;
use App\Models\EvidenceFile;

class EvidenceFileResource extends ManagementResource
{
    protected static ?string $model = EvidenceFile::class;

    public static function getPages(): array
    {
        return ['index' => ManageEvidenceFileRecords::route('/')];
    }
}
