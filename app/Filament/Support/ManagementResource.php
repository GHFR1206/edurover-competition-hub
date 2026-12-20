<?php

namespace App\Filament\Support;

use App\Models\Participant;
use App\Models\Team;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class ManagementResource extends Resource
{
    protected static ?string $navigationGroup = 'Pengelolaan data';

    public static function can(string $action, ?Model $record = null): bool
    {
        $user = auth()->user();

        return $user?->is_active && ($user->isSuperAdmin() ||
            ($user->hasRole('event_admin') && in_array(static::getModel(), [Team::class, Participant::class], true)));
    }

    public static function form(Form $form): Form
    {
        $model = app(static::getModel());
        $table = $model->getTable();
        $columns = collect(Schema::getColumns($table))->keyBy('name');
        $foreign = collect(Schema::getForeignKeys($table))->keyBy(fn ($key) => $key['columns'][0]);
        $unique = collect(Schema::getIndexes($table))->where('unique', true)
            ->filter(fn ($index) => count($index['columns']) === 1)->pluck('columns')->flatten();
        $fields = [];
        foreach ($model->getFillable() as $name) {
            if (!isset($columns[$name]) || in_array($name, ['uuid', 'nisn_hash', 'api_key_hash', 'api_key_prefix'], true)) {
                continue;
            }
            $column = $columns[$name];
            $cast = $model->getCasts()[$name] ?? '';
            $required = !$column['nullable'] && $column['default'] === null;
            if (enum_exists($cast)) {
                $field = Select::make($name)->options(collect($cast::cases())->mapWithKeys(fn ($case) => [
                    $case->value => method_exists($case, 'label') ? $case->label() : Str::headline($case->value),
                ]));
            } elseif (isset($foreign[$name])) {
                $reference = $foreign[$name]['foreign_table'];
                $labels = array_intersect(['name', 'label', 'username', 'code', 'key', 'uuid'], Schema::getColumnListing($reference));
                $label = reset($labels) ?: 'id';
                $query = fn () => DB::table($reference)->when(Schema::hasColumn($reference, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'));
                $field = Select::make($name)->searchable()
                    ->options(fn () => $query()->orderBy($label)->limit(50)->pluck($label, 'id'))
                    ->getSearchResultsUsing(fn (string $search) => $query()->where($label, 'like', "%{$search}%")->orderBy($label)->limit(50)->pluck($label, 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => $query()->where('id', $value)->value($label))
                    ->exists($reference, 'id');
            } elseif ($name === 'nisn') {
                $fields[] = TextInput::make($name)->label('NISN')->rule('digits:10')
                    ->formatStateUsing(fn () => null)->dehydrated(fn ($state) => filled($state))
                    ->helperText('Pada saat edit, kosongkan untuk mempertahankan NISN.');
                continue;
            } elseif ($name === 'password') {
                $fields[] = TextInput::make($name)->password()->minLength(8)->formatStateUsing(fn () => null)
                    ->required(fn ($record) => !$record)->dehydrated(fn ($state) => filled($state));
                continue;
            } elseif ($cast === 'boolean') {
                $fields[] = Toggle::make($name)->default((bool) $column['default']);
                continue;
            } elseif ($cast === 'array') {
                $field = Textarea::make($name)->rule('json')
                    ->formatStateUsing(fn ($state) => isset($state) ? json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : null)
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? json_decode($state, true, flags: JSON_THROW_ON_ERROR) : null);
            } elseif ($cast === 'date' || $column['type_name'] === 'date') {
                $field = DatePicker::make($name);
            } elseif (in_array($column['type_name'], ['datetime','timestamp'], true) || $cast === 'datetime') {
                $field = DateTimePicker::make($name);
            } elseif (str_contains($column['type_name'], 'int')) {
                $field = TextInput::make($name)->integer();
            } elseif (str_contains($column['type_name'], 'text')) {
                $field = Textarea::make($name);
            } else {
                $field = TextInput::make($name);
                if ($name === 'email') {
                    $field->email();
                }
                if (preg_match('/varchar\((\d+)\)/', $column['type'], $match)) {
                    $field->maxLength((int) $match[1]);
                }
            }
            if ($unique->contains($name)) {
                $field->unique(ignoreRecord: true);
            }
            if ($column['default'] !== null && !str_contains((string) $column['default'], '(')) {
                $field->default(trim((string) $column['default'], "'"));
            }
            $fields[] = $field->required($required);
        }

        return $form->schema($fields);
    }

    public static function table(Table $table): Table
    {
        $model = app(static::getModel());
        $summary = array_slice(array_intersect(
            ['name','email','key','code','label','username','team_id','run_id','action','event_type','status','decision','type','category_id'],
            $model->getFillable()
        ), 0, 4);
        $columns = [TextColumn::make('id')->sortable()];
        foreach ($summary as $name) {
            $columns[] = TextColumn::make($name)->searchable();
        }

        return $table->columns($columns)->defaultSort('id', 'desc')
            ->actions([EditAction::make(), DeleteAction::make()]);
    }
}
