<?php

namespace App\Filament\Resources\DeviceResource\Pages;

use App\Filament\Resources\DeviceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDeviceRecords extends ManageRecords
{
    protected static string $resource = DeviceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->using(function (array $data) {
            $key = \App\Models\Device::generateKey();
            $device = \App\Models\Device::create($data + [
                'api_key_hash' => \App\Models\Device::hashKey($key),
                'api_key_prefix' => \App\Models\Device::prefixFor($key),
            ]);
            \Filament\Notifications\Notification::make()->title('Salin kunci perangkat')->body($key)->persistent()->send();

            return $device;
        })];
    }
}
