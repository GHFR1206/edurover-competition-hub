<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RunResource\Pages\ManageRunRecords;
use App\Filament\Support\ManagementResource;
use App\Models\Run;

use Filament\Forms\Form;
use Filament\Forms\Get;
use Illuminate\Validation\Rules\Unique;

class RunResource extends ManagementResource
{
    protected static ?string $model = Run::class;

    public static function form(Form $form): Form
    {
        $form = parent::form($form);
        foreach ($form->getComponents() as $component) {
            if ($component->getName() === 'attempt_no') {
                $component->label('Nomor percobaan')->visibleOn('edit')->minValue(1)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                        ->where('team_id', $get('team_id'))->where('category_id', $get('category_id')));
            }
        }

        return $form;
    }

    public static function getPages(): array
    {
        return ['index' => ManageRunRecords::route('/')];
    }
}
