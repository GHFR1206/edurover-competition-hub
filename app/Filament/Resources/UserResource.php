<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages\ManageUserRecords;
use App\Filament\Support\ManagementResource;
use App\Models\User;

class UserResource extends ManagementResource
{
    protected static ?string $model = User::class;

    public static function getPages(): array
    {
        return ['index' => ManageUserRecords::route('/')];
    }
}
