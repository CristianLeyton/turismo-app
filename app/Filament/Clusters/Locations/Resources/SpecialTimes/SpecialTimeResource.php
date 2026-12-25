<?php

namespace App\Filament\Clusters\Locations\Resources\SpecialTimes;

use App\Filament\Clusters\Locations\LocationsCluster;
use App\Filament\Clusters\Locations\Resources\SpecialTimes\Pages\ManageSpecialTimes;
use App\Filament\Clusters\Locations\Resources\SpecialTimes\Schemas\SpecialTimeForm;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Services\ScheduleSpecialTimesService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Wizard;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Fechas en las que un servicio sale a otra hora. La tabla guarda una fila por
 * parada; acá se ve una por fecha y servicio (la de menor id de cada grupo).
 * Guardar reemplaza esas filas: las acciones trabajan con la fecha y el
 * horario del registro, nunca con su id.
 */
class SpecialTimeResource extends Resource
{
    protected static ?string $model = ScheduleSpecialTime::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CalendarDays;

    protected static ?string $cluster = LocationsCluster::class;

    protected static ?string $slug = 'special-times';

    protected static ?string $modelLabel = 'horas especiales';

    protected static ?string $pluralModelLabel = 'Horas especiales';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('id', ScheduleSpecialTime::query()->selectRaw('min(id)')->groupBy('date', 'schedule_id'))
            ->with('schedule.route');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->recordAction(null)
            ->columns([
                TextColumn::make('date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('schedule.route.name')
                    ->label('Servicio')
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('habitual')
                    ->label('Habitual')
                    ->state(fn (ScheduleSpecialTime $record): ?string => self::hours($record->schedule))
                    ->placeholder('—')
                    ->visibleFrom('md'),
                TextColumn::make('that_day')
                    ->label('Ese día')
                    ->state(fn (ScheduleSpecialTime $record): ?string => self::hours($record->schedule?->forDate($record->date)))
                    ->badge()
                    ->color('warning')
                    ->placeholder('—'),
            ])
            ->filters([
                Filter::make('upcoming')
                    ->label('Solo de hoy en adelante')
                    ->toggle()
                    ->default()
                    // Es lo que se ve siempre: sin la barra "Filtros activos".
                    ->indicateUsing(fn (): array => [])
                    ->query(fn (Builder $query): Builder => $query->whereDate('date', '>=', today())),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('date')->orderBy('schedule_id'))
            ->emptyStateHeading('No hay horas especiales')
            ->emptyStateDescription('Cargá acá los días en que un servicio sale a otra hora, por ejemplo un feriado. Los demás días no cambian.')
            ->recordActions([
                // Menú de tres puntitos (sólo celular): los ítems conservan su label.
                ActionGroup::make([
                    self::passengersAction(),
                    self::editTimesAction(),
                    self::restoreAction(),
                ])->icon('heroicon-m-ellipsis-vertical')
                    ->hiddenLabel()
                    ->size('sm')
                    ->extraAttributes(['class' => 'md:hidden']),

                // Con texto: es lo que hay que hacer después de cargar.
                self::passengersAction()->button()->extraAttributes(['class' => 'hidden md:inline-flex']),
                self::editTimesAction()->button()->hiddenLabel()->extraAttributes([
                    'title' => 'Editar', 'class' => 'hidden md:inline-flex',
                ]),
                self::restoreAction()->button()->outlined()->hiddenLabel()->extraAttributes([
                    'title' => 'Volver a las horas habituales', 'class' => 'hidden md:inline-flex',
                ]),
            ]);
    }

    public static function loadAction(): Action
    {
        return Action::make('load')
            ->label('Cargar horas')
            ->visible(fn (): bool => (bool) Auth::user()?->can('create', ScheduleSpecialTime::class))
            ->modalHeading('Cargar horas especiales')
            ->modalWidth(Width::TwoExtraLarge)
            ->closeModalByClickingAway(false)
            ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->nextAction(fn (Action $action): Action => $action->label('Revisar cambios')))
            ->modalSubmitActionLabel('Guardar horas')
            ->steps(SpecialTimeForm::steps())
            ->action(function (array $data, Action $action): void {
                // El servicio llega del navegador: solo valen los que ofrece el formulario.
                self::save($action, Schedule::query()->bookable()->find($data['schedule_id']), $data['date'], $data['times'] ?? []);
            });
    }

    protected static function editTimesAction(): Action
    {
        return Action::make('editTimes')
            ->label('Editar')
            ->icon(Heroicon::PencilSquare)
            ->visible(fn (ScheduleSpecialTime $record): bool => self::isEditable($record)
                && $record->schedule !== null
                && (bool) Auth::user()?->can('update', $record))
            ->modalHeading('Editar horas especiales')
            ->modalWidth(Width::TwoExtraLarge)
            ->closeModalByClickingAway(false)
            ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->nextAction(fn (Action $action): Action => $action->label('Revisar cambios')))
            ->modalSubmitActionLabel('Guardar horas')
            ->modalDescription(fn (ScheduleSpecialTime $record): string => SpecialTimeForm::scheduleLabel($record->schedule).', '.$record->date->format('d/m/Y'))
            ->fillForm(fn (ScheduleSpecialTime $record): array => SpecialTimeForm::data($record->schedule, $record->date->format('Y-m-d')))
            ->steps(SpecialTimeForm::steps(isEditing: true))
            ->action(function (ScheduleSpecialTime $record, array $data, Action $action): void {
                self::save($action, $record->schedule, $record->date->format('Y-m-d'), $data['times'] ?? []);
            });
    }

    protected static function passengersAction(): Action
    {
        return Action::make('passengers')
            ->label('Pasajeros a avisar')
            ->icon(Heroicon::UserGroup)
            ->color('gray')
            ->modalHeading('Pasajeros a avisar')
            ->modalDescription(fn (ScheduleSpecialTime $record): string => sprintf(
                '%s, %s. El sistema no les avisa solo: conviene llamarlos y volver a enviarles el boleto.',
                $record->schedule?->route?->name ?? '—',
                $record->date->format('d/m/Y'),
            ))
            ->modalWidth(Width::FiveExtraLarge)
            ->schema(fn (ScheduleSpecialTime $record): array => [SpecialTimeForm::passengersEntry($record)])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }

    protected static function restoreAction(): Action
    {
        return Action::make('restoreTimes')
            ->label('Volver a las habituales')
            ->icon(Heroicon::ArrowUturnLeft)
            ->color('danger')
            ->visible(fn (ScheduleSpecialTime $record): bool => self::isEditable($record)
                && (bool) Auth::user()?->can('delete', $record))
            ->requiresConfirmation()
            ->modalHeading('Volver a las horas habituales')
            ->modalDescription(fn (ScheduleSpecialTime $record): string => self::restoreDescription($record))
            ->modalSubmitActionLabel('Volver a las habituales')
            ->action(function (ScheduleSpecialTime $record): void {
                // Por id de horario: también sirve si el horario fue eliminado.
                app(ScheduleSpecialTimesService::class)->delete((new Schedule)->forceFill(['id' => $record->schedule_id]), $record->date);

                Notification::make()
                    ->title('Horas habituales restauradas')
                    ->body('Los boletos de ese día vuelven a mostrar la hora de siempre.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Vuelve a validar y guarda: lo revisado en el asistente no garantiza que
     * nada haya cambiado hasta confirmar.
     *
     * @param  array<int|string, string|null>  $times
     */
    private static function save(Action $action, ?Schedule $schedule, string $date, array $times): void
    {
        $service = app(ScheduleSpecialTimesService::class);

        try {
            $schedule ??= throw new InvalidArgumentException('El servicio ya no está disponible.');
            $service->save($schedule, $date, $service->planFromTimes($schedule, $date, SpecialTimeForm::times($times)));
        } catch (InvalidArgumentException $e) {
            $livewire = $action->getLivewire();

            SpecialTimeForm::fail($e, $livewire, $livewire->{$livewire->getMountedActionSchemaName()}->getStatePath());
        }

        $count = $service->tickets($schedule, $date)->count();

        Notification::make()
            ->title('Horas especiales guardadas')
            ->body($count === 0
                ? 'Rigen solo ese día. No hay boletos vendidos para ese viaje.'
                : 'Rigen solo ese día. Avisales a los pasajeros que ya tienen boleto: están en "Pasajeros a avisar".')
            ->success()
            ->send();
    }

    private static function restoreDescription(ScheduleSpecialTime $record): string
    {
        $count = $record->schedule
            ? app(ScheduleSpecialTimesService::class)->tickets($record->schedule, $record->date)->count()
            : 0;

        return ($record->schedule?->route?->name ?? 'El servicio').' vuelve a su horario de siempre el '.$record->date->format('d/m/Y').'. '
            .match ($count) {
                0 => 'No hay boletos vendidos para ese viaje.',
                1 => 'Hay 1 boleto vendido que va a volver a mostrar la hora habitual.',
                default => "Hay {$count} boletos vendidos que van a volver a mostrar la hora habitual.",
            };
    }

    /** Las fechas pasadas se consultan, pero no se cambian. */
    private static function isEditable(ScheduleSpecialTime $record): bool
    {
        return $record->date->gte(today());
    }

    private static function hours(?Schedule $schedule): ?string
    {
        return $schedule ? "{$schedule->formatted_departure_time} - {$schedule->formatted_arrival_time}" : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSpecialTimes::route('/'),
        ];
    }
}
