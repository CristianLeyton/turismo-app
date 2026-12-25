<?php

namespace App\Filament\Clusters\Locations\Resources\SpecialTimes\Schemas;

use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Ticket;
use App\Services\ScheduleSpecialTimesService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Asistente para cargar las horas de un servicio en una fecha: elegir las
 * horas y revisar antes de guardar. Las reglas viven en
 * ScheduleSpecialTimesService, igual que para el comando.
 */
class SpecialTimeForm
{
    /**
     * @return array<Step>
     */
    public static function steps(bool $isEditing = false): array
    {
        return [
            Step::make('Horas')
                ->key('horas')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        DatePicker::make('date')
                            ->label('Fecha')
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->minDate(fn () => today())
                            ->disabled($isEditing)
                            ->dehydrated()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::fillTimes($get, $set))
                            ->validationMessages([
                                'required' => 'Elegí la fecha.',
                                'after_or_equal' => 'La fecha no puede ser anterior a hoy.',
                            ]),
                        Select::make('schedule_id')
                            ->label('Servicio')
                            ->options(fn (Get $get): array => self::scheduleOptions($isEditing ? (int) $get('schedule_id') : null))
                            ->searchable()
                            ->required()
                            ->disabled($isEditing)
                            ->dehydrated()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::fillTimes($get, $set))
                            ->validationMessages(['required' => 'Elegí el servicio.']),
                    ]),
                    Text::make('Este servicio ya tiene horas especiales ese día. Al guardar se reemplazan por las que cargues ahora.')
                        ->key('ya-cargado')
                        ->color('warning')
                        ->visible(fn (Get $get): bool => ! $isEditing && self::alreadyLoaded($get)),
                    Section::make('Mover todo el recorrido')
                        ->description('Opcional. Calcula todas las paradas desde su hora habitual. Aplicalo primero y después corregí las que hagan falta.')
                        ->compact()
                        ->visible(fn (Get $get): bool => self::schedule($get) !== null)
                        ->columns(['default' => 2, 'md' => 4])
                        ->schema([
                            Select::make('direction')
                                ->label('Mover')
                                ->options(['before' => 'Adelantar', 'after' => 'Atrasar'])
                                ->default('before')
                                ->selectablePlaceholder(false)
                                ->columnSpan(['default' => 2, 'md' => 1])
                                ->dehydrated(false),
                            TextInput::make('hours')
                                ->label('Horas')
                                ->integer()
                                ->minValue(0)
                                ->maxValue(23)
                                ->placeholder('0')
                                ->dehydrated(false),
                            TextInput::make('minutes')
                                ->label('Minutos')
                                ->integer()
                                ->minValue(0)
                                ->maxValue(59)
                                ->placeholder('0')
                                ->dehydrated(false),
                            Actions::make([self::applyShiftAction()])
                                ->key('mover')
                                ->verticallyAlignEnd()
                                ->columnSpan(['default' => 2, 'md' => 1]),
                        ]),
                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->key('paradas')
                        ->schema(fn (Get $get): array => self::timeFields(self::schedule($get))),
                ])
                ->afterValidation(function (Get $get): void {
                    self::changesOrHalt($get);
                }),
            Step::make('Revisar')
                ->key('revisar')
                ->schema(fn (Get $get): array => [
                    self::changesEntry()->state(self::changes($get)->all()),
                    Text::make(self::passengersNotice($get))->color('warning'),
                ]),
        ];
    }

    /**
     * Pasajeros con boleto vigente en el viaje, con la hora a la que suben.
     */
    public static function passengersEntry(ScheduleSpecialTime $record): RepeatableEntry
    {
        return RepeatableEntry::make('passengers')
            ->label('Pasajeros a avisar')
            ->hiddenLabel()
            ->state(self::passengers($record)->all())
            ->placeholder('No hay pasajeros a avisar: ese viaje no tiene boletos vendidos.')
            ->table([
                TableColumn::make('Boleto'),
                TableColumn::make('Pasajero'),
                TableColumn::make('Teléfono'),
                TableColumn::make('Sube en'),
                TableColumn::make('Hora nueva'),
                TableColumn::make('Vendió'),
            ])
            // En celular la tabla se apila y cada dato muestra su propio rótulo.
            ->schema([
                TextEntry::make('ticket')->label('Boleto')->badge()->color('gray'),
                TextEntry::make('passenger')->label('Pasajero'),
                TextEntry::make('phone')->label('Teléfono')->placeholder('Sin teléfono'),
                TextEntry::make('stop')->label('Sube en'),
                TextEntry::make('time')->label('Hora nueva')->badge()->color('info'),
                TextEntry::make('seller')->label('Vendió')->placeholder('—'),
            ]);
    }

    /**
     * Paradas que cambian, o corta el asistente avisando qué corregir.
     *
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    public static function changesOrHalt(Get $get): Collection
    {
        try {
            $schedule = self::schedule($get) ?? throw new InvalidArgumentException('El servicio ya no está disponible.');

            return app(ScheduleSpecialTimesService::class)->planFromTimes($schedule, (string) $get('date'), self::times($get('times')));
        } catch (InvalidArgumentException $e) {
            self::notifyError($e->getMessage());

            throw new Halt;
        }
    }

    public static function notifyError(string $message): void
    {
        Notification::make()
            ->title('Revisá las horas')
            ->body($message)
            ->danger()
            ->send();
    }

    /**
     * @param  array<int|string, string|null>|null  $times
     * @return array<int, string|null> localidad => H:i
     */
    public static function times(?array $times): array
    {
        return collect($times)->map(fn (?string $time): ?string => blank($time) ? null : substr($time, 0, 5))->all();
    }

    /**
     * @return array<int, string> localidad => H:i vigente en la fecha
     */
    public static function currentTimes(Schedule $schedule, ?string $date): array
    {
        return app(ScheduleSpecialTimesService::class)
            ->stops($schedule, $date)
            ->pluck('current', 'location_id')
            ->all();
    }

    /**
     * Nombre del servicio con sus horas habituales. Muchos horarios se llaman
     * igual que su ruta: en ese caso no se repite.
     */
    public static function scheduleLabel(Schedule $schedule): string
    {
        $route = $schedule->route?->name ?? '—';

        return blank($schedule->name) || $schedule->name === $route
            ? "{$route} ({$schedule->formatted_departure_time} - {$schedule->formatted_arrival_time})"
            : "{$route} · {$schedule->display_name}";
    }

    private static function applyShiftAction(): Action
    {
        return Action::make('applyShift')
            ->label('Aplicar a todas')
            ->color('gray')
            ->icon(Heroicon::ArrowsRightLeft)
            ->action(function (Get $get, Set $set): void {
                $minutes = (int) $get('hours') * 60 + (int) $get('minutes');

                try {
                    if ($minutes <= 0) {
                        throw new InvalidArgumentException('Indicá cuántas horas o minutos se mueve el recorrido.');
                    }

                    $plan = app(ScheduleSpecialTimesService::class)->plan(
                        self::schedule($get),
                        $get('date') ?: today(),
                        $get('direction') === 'after' ? $minutes : -$minutes,
                    );
                } catch (InvalidArgumentException $e) {
                    self::notifyError($e->getMessage());

                    return;
                }

                $set('times', $plan->pluck('after', 'location_id')->all());
            });
    }

    /**
     * @return array<TimePicker>
     */
    private static function timeFields(?Schedule $schedule): array
    {
        if (! $schedule) {
            return [];
        }

        try {
            $stops = app(ScheduleSpecialTimesService::class)->stops($schedule);
        } catch (InvalidArgumentException) {
            return [];
        }

        return $stops->map(fn (array $stop): TimePicker => TimePicker::make("times.{$stop['location_id']}")
            ->label($stop['name'])
            ->hint("Habitual {$stop['habitual']}")
            ->helperText($stop['ticket_arrival'] === null ? null : "Hoy el boleto muestra {$stop['ticket_arrival']} de llegada. Si no cambiás esta hora, sigue igual.")
            ->seconds(false)
            ->displayFormat('H:i')
            ->required()
            ->validationMessages(['required' => "Indicá la hora de {$stop['name']}."]))
            ->all();
    }

    private static function fillTimes(Get $get, Set $set): void
    {
        $schedule = self::schedule($get);

        try {
            $set('times', $schedule ? self::currentTimes($schedule, $get('date')) : []);
        } catch (InvalidArgumentException $e) {
            $set('times', []);
            self::notifyError($e->getMessage());
        }
    }

    private static function alreadyLoaded(Get $get): bool
    {
        return filled($get('date')) && filled($get('schedule_id')) && ScheduleSpecialTime::query()
            ->where('schedule_id', $get('schedule_id'))
            ->whereDate('date', $get('date'))
            ->exists();
    }

    private static function changesEntry(): RepeatableEntry
    {
        return RepeatableEntry::make('changes')
            ->label('Paradas que cambian')
            ->table([
                TableColumn::make('Parada'),
                TableColumn::make('Habitual'),
                TableColumn::make('Ese día'),
            ])
            ->schema([
                TextEntry::make('name')->label('Parada'),
                TextEntry::make('before')->label('Habitual')->badge()->color('gray'),
                TextEntry::make('after')->label('Ese día')->badge()->color('info'),
            ]);
    }

    /**
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    private static function changes(Get $get): Collection
    {
        $schedule = self::schedule($get);

        try {
            return $schedule && filled($get('date'))
                ? app(ScheduleSpecialTimesService::class)->planFromTimes($schedule, (string) $get('date'), self::times($get('times')))
                : collect();
        } catch (InvalidArgumentException) {
            return collect();
        }
    }

    private static function passengersNotice(Get $get): string
    {
        $schedule = self::schedule($get);
        $count = $schedule && filled($get('date'))
            ? app(ScheduleSpecialTimesService::class)->tickets($schedule, (string) $get('date'))->count()
            : 0;

        return match ($count) {
            0 => 'Ese viaje todavía no tiene boletos vendidos.',
            1 => 'Hay 1 pasajero a avisar: ya tiene boleto y el sistema no le avisa solo.',
            default => "Hay {$count} pasajeros a avisar: ya tienen boleto y el sistema no les avisa solo.",
        };
    }

    private static function schedule(Get $get): ?Schedule
    {
        return filled($get('schedule_id'))
            ? Schedule::query()->with('route')->find($get('schedule_id'))
            : null;
    }

    /**
     * Servicios activos. Al editar suma el de la carga, por si se desactivó.
     *
     * @return array<int, string>
     */
    private static function scheduleOptions(?int $currentId): array
    {
        return Schedule::query()
            ->with('route')
            ->where(fn ($query) => $query->bookable()->when($currentId, fn ($query) => $query->orWhere('id', $currentId)))
            ->get()
            ->mapWithKeys(fn (Schedule $schedule): array => [$schedule->id => self::scheduleLabel($schedule)])
            ->sort()
            ->all();
    }

    /**
     * @return Collection<int, array{ticket: string, passenger: string, phone: ?string, stop: string, time: string, seller: ?string}>
     */
    private static function passengers(ScheduleSpecialTime $record): Collection
    {
        $schedule = $record->schedule;

        if (! $schedule) {
            return collect();
        }

        $service = app(ScheduleSpecialTimesService::class);
        $times = self::currentTimes($schedule, $record->date->format('Y-m-d'));

        return $service->tickets($schedule, $record->date)->map(fn (Ticket $ticket): array => [
            'ticket' => "N° {$ticket->id}",
            'passenger' => $ticket->passenger?->full_name ?? '—',
            'phone' => $ticket->passenger?->phone_number ?: null,
            'stop' => $ticket->origin?->name ?? '—',
            'time' => $times[$ticket->origin_location_id] ?? '—',
            'seller' => $ticket->sale?->user?->name,
        ]);
    }
}
