<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TelemetryAttributeResource\Pages;
use App\Models\TelemetryAttribute;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Admin-managed catalog of telemetry attributes.
 *
 * This is the only place sensor names and discrete values come from. Adding a
 * new sensor (e.g. `ultrasonic`) is a new row here, not a code change.
 */
class TelemetryAttributeResource extends Resource
{
    protected static ?string $model = TelemetryAttribute::class;

    protected static ?string $navigationIcon = 'heroicon-o-signal';

    protected static ?string $navigationGroup = 'Kompetisi';

    protected static ?string $modelLabel = 'Atribut Telemetri';

    protected static ?string $pluralModelLabel = 'Atribut Telemetri';

    protected static ?int $navigationSort = 6;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Atribut')
                    ->schema([
                        Forms\Components\TextInput::make('sensor')
                            ->label('Sensor')
                            ->required()
                            ->maxLength(32)
                            ->helperText('Nama yang dikirim robot, mis. color, line, encoder.'),
                        Forms\Components\TextInput::make('value')
                            ->label('Nilai (opsional)')
                            ->maxLength(32)
                            ->helperText('Nilai diskrit, mis. yellow, black. Kosongkan untuk sensor tanpa nilai.'),
                        Forms\Components\TextInput::make('label')
                            ->label('Label tampilan')
                            ->required()
                            ->maxLength(120)
                            ->helperText('Tampil di panel dan dashboard juri, mis. "Kuning".'),
                        Forms\Components\TextInput::make('unit')
                            ->label('Satuan (opsional)')
                            ->maxLength(16)
                            ->helperText('Mis. cm, derajat, tick.'),
                        Forms\Components\TextInput::make('position')
                            ->label('Urutan')
                            ->numeric()
                            ->default(0),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->helperText('Nonaktif = robot tidak boleh memicu atribut ini.'),
                        Forms\Components\Textarea::make('description')
                            ->label('Deskripsi')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sensor')
                    ->label('Sensor')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('value')
                    ->label('Nilai')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('label')
                    ->label('Label')
                    ->searchable(),
                Tables\Columns\TextColumn::make('unit')
                    ->label('Satuan')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('score_objects_count')
                    ->label('Dipakai')
                    ->counts('scoreObjects')
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                Tables\Columns\TextColumn::make('position')
                    ->label('#')
                    ->sortable(),
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->filters([
                Tables\Filters\SelectFilter::make('sensor')
                    ->label('Sensor')
                    ->options(fn () => TelemetryAttribute::query()
                        ->distinct()
                        ->orderBy('sensor')
                        ->pluck('sensor', 'sensor')
                        ->all()),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Aktif'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTelemetryAttributes::route('/'),
            'create' => Pages\CreateTelemetryAttribute::route('/create'),
            'edit' => Pages\EditTelemetryAttribute::route('/{record}/edit'),
        ];
    }
}
