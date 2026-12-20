<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CertificateResource\Pages\ManageCertificateRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Certificate;

class CertificateResource extends ManagementResource
{
    protected static ?string $model = Certificate::class;

    public static function getPages(): array
    {
        return ['index' => ManageCertificateRecords::route('/')];
    }
}
