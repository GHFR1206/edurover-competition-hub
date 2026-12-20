<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SettingResource\Pages\ManageSettingRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Setting;

class SettingResource extends ManagementResource
{
    protected static ?string $model = Setting::class;

    public static function getPages(): array
    {
        return ['index' => ManageSettingRecords::route('/')];
    }
}
