<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DeviceResource\Pages\ManageDeviceRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Device;

class DeviceResource extends ManagementResource
{
    protected static ?string $model = Device::class;

    public static function getPages(): array
    {
        return ['index' => ManageDeviceRecords::route('/')];
    }
}
