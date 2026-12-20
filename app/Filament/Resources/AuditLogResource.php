<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuditLogResource\Pages\ManageAuditLogRecords;
use App\Filament\Support\ManagementResource;
use App\Models\AuditLog;

class AuditLogResource extends ManagementResource
{
    protected static ?string $model = AuditLog::class;

    public static function getPages(): array
    {
        return ['index' => ManageAuditLogRecords::route('/')];
    }
}
