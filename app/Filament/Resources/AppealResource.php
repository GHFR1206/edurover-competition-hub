<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppealResource\Pages\ManageAppealRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Appeal;

class AppealResource extends ManagementResource
{
    protected static ?string $model = Appeal::class;

    public static function getPages(): array
    {
        return ['index' => ManageAppealRecords::route('/')];
    }
}
