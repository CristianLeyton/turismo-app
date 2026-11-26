<?php

namespace App\Filament\Resources\SeatClasses;

use App\Filament\Clusters\Buses\BusesCluster;
use App\Filament\Resources\SeatClasses\Pages\ManageSeatClasses;
use App\Models\SeatClass;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de clases de asiento. La clase base "Normal" no está acá: es la
 * de los asientos sin clase y cobra el "Precio del boleto" del período.
 */
class SeatClassResource extends Resource
{
    protected static ?string $model = SeatClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $cluster = BusesCluster::class;

    protected static ?string $modelLabel = 'clase de asiento';

    protected static ?string $pluralModelLabel = 'Clases de asiento';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->placeholder('Ej: Planta alta, Planta baja, Cama')
                    ->required()
                    ->minLength(SeatClass::NAME_MIN_LENGTH)
                    ->maxLength(SeatClass::NAME_MAX_LENGTH)
                    ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state))
                    ->rules([self::nameRule()])
                    ->validationMessages([
                        'required' => 'Ingresá el nombre de la clase.',
                        'min' => 'El nombre debe tener al menos :min caracteres.',
                        'max' => 'El nombre no debe exceder los :max caracteres.',
                    ]),
                ColorPicker::make('color')
                    ->label('Color')
                    ->hex()
                    ->required()
                    ->regex('/^#[0-9a-fA-F]{6}$/')
                    ->default('#0ea5e9')
                    ->helperText('Marca los asientos de esta clase en el plano y en el selector.')
                    ->validationMessages([
                        'required' => 'Elegí el color de la clase.',
                        'regex' => 'Elegí un color válido.',
                    ]),
            ]);
    }

    /**
     * Nombre único sin distinguir mayúsculas y distinto de la clase base.
     * La base de producción compara sin mayúsculas, pero la de los tests no:
     * por eso se valida acá y no con la regla `unique`.
     */
    private static function nameRule(): Closure
    {
        return function (?Model $record): Closure {
            return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                $name = mb_strtolower(trim((string) $value));

                if ($name === mb_strtolower(SeatClass::BASE_NAME)) {
                    $fail('Normal es la clase base y ya existe.');

                    return;
                }

                $exists = SeatClass::query()
                    ->whereRaw('LOWER(name) = ?', [$name])
                    ->when($record?->getKey(), fn (Builder $query, int $id) => $query->whereKeyNot($id))
                    ->exists();

                if ($exists) {
                    $fail('Ya existe una clase con ese nombre.');
                }
            };
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->recordUrl(null)
            ->recordAction(null)
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('seats'))
            ->defaultSort('name')
            ->columns([
                ColorColumn::make('color')
                    ->label('Color'),
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('seats_count')
                    ->label('Asientos')
                    ->alignCenter(),
            ])
            ->recordActions([
                // Menú de tres puntitos (sólo celular): los ítems conservan
                // su label para que el menú abierto muestre el texto.
                ActionGroup::make([
                    EditAction::make()->button(),
                    self::guardAgainstAssignedSeats(DeleteAction::make()->button()),
                ])->icon('heroicon-m-ellipsis-vertical')
                    ->hiddenLabel()
                    ->size('sm')
                    ->extraAttributes(['class' => 'md:hidden']),

                EditAction::make()->button()->hiddenLabel()->extraAttributes([
                    'title' => 'Editar', 'class' => 'hidden md:inline-flex',
                ]),
                self::guardAgainstAssignedSeats(DeleteAction::make()->button()->hiddenLabel()->extraAttributes([
                    'title' => 'Eliminar', 'class' => 'hidden md:inline-flex',
                ])),
            ]);
    }

    /** Explicación cuando una clase no se puede borrar porque está en asientos. */
    public static function cannotDeleteMessage(int $count): string
    {
        $seats = $count === 1 ? '1 asiento' : "{$count} asientos";

        return "La clase está asignada a {$seats}. Sacala de los asientos antes de borrarla.";
    }

    /**
     * Una clase asignada a asientos no se borra: el modal explica el motivo y
     * no deja confirmar, y se vuelve a chequear antes de borrar por si el
     * estado cambió con el modal abierto. Los boletos vendidos con la clase
     * no la bloquean: conservan su nombre y su precio registrados.
     *
     * @template TAction of Action
     *
     * @param  TAction  $action
     * @return TAction
     */
    public static function guardAgainstAssignedSeats(Action $action): Action
    {
        $seatsCount = fn (SeatClass $record): int => (int) ($record->seats_count ?? $record->seats()->count());

        return $action
            ->modalHeading(fn (SeatClass $record): ?string => $seatsCount($record) > 0 ? 'No se puede eliminar la clase' : null)
            ->modalDescription(fn (SeatClass $record): ?string => $seatsCount($record) > 0
                ? self::cannotDeleteMessage($seatsCount($record))
                : null)
            ->modalSubmitAction(fn (SeatClass $record): ?bool => $seatsCount($record) > 0 ? false : null)
            ->modalCancelActionLabel(fn (SeatClass $record): ?string => $seatsCount($record) > 0 ? 'Cerrar' : null)
            ->before(function (Action $action, SeatClass $record): void {
                $count = $record->seats()->count();

                if ($count === 0) {
                    return;
                }

                Notification::make()
                    ->title('No se puede eliminar la clase')
                    ->body(self::cannotDeleteMessage($count))
                    ->danger()
                    ->send();

                $action->cancel();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSeatClasses::route('/'),
        ];
    }
}
