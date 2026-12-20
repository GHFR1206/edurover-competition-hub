<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IncidentReportResource\Pages\ManageIncidentReportRecords;
use App\Filament\Support\ManagementResource;
use App\Models\IncidentReport;

class IncidentReportResource extends ManagementResource
{
    protected static ?string $model = IncidentReport::class;

    public static function getPages(): array
    {
        return ['index' => ManageIncidentReportRecords::route('/')];
    }
}
