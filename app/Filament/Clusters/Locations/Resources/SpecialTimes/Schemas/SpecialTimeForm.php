<?php

namespace App\Filament\Clusters\Locations\Resources\SpecialTimes\Schemas;

use App\Exceptions\SpecialTimeException;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Ticket;
use App\Services\ScheduleSpecialTimesService;
use App\Support\ServiceDays;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Asistente para cargar las horas de un servicio en una fecha: elegir las
 * horas y revisar antes de guardar. Las reglas viven en
 * ScheduleSpecialTimesService, igual que para el comando.
 */
class SpecialTimeForm
{
    private const NO_PHONE = 'Sin teléfono';

    /**
     * @return array<Step>
     */
    public static function steps(bool $isEditing = false): array
    {
        return [
            Step::make('Horas')
                ->key('horas')
                ->schema([
                    ...($isEditing ? [Hidden::make('date'), Hidden::make('schedule_id')] : self::serviceFields()),
                    Text::make('Este servicio ya tiene horas especiales ese día. Al guardar se reemplazan por las que cargues ahora.')
                        ->key('ya-cargado')
                        ->color('warning')
                        ->visible(fn (Get $get): bool => ! $isEditing && self::alreadyLoaded($get)),
                    Text::make('Ese día no hay servicio según el calendario. Revisá la fecha: podés guardar las horas, pero solo van a servir si ese día sale el colectivo.')
                        ->key('sin-servicio')
                        ->color('warning')
                        ->visible(fn (Get $get): bool => self::hasNoService($get)),
                    Hidden::make('moved_from')->dehydrated(false),
                    Toggle::make('move_others')
                        ->label('Al cambiar la salida, mover también las demás paradas')
                        ->default(true)
                        ->dehydrated(false)
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire, Toggle $component) => $get('move_others')
                            ? self::moveOthers($get, $set, $livewire, $component->getContainer()->getStatePath())
                            : self::keepOthers($get, $set))
                        ->visible(fn (Get $get): bool => self::stops($get)->isNotEmpty()),
                    Grid::make(1)
                        ->key('paradas')
                        ->dense()
                        ->schema(fn (Get $get): array => self::timeFields(self::stops($get))),
                ])
                ->afterValidation(function (Get $get, Step $component, Component $livewire) use ($isEditing): void {
                    try {
                        self::changes($get);
                    } catch (InvalidArgumentException $e) {
                        self::fail($e, $livewire, $component->getContainer()->getStatePath(), $isEditing);
                    }
                }),
            Step::make('Revisar')
                ->key('revisar')
                ->schema(fn (Get $get): array => [
                    self::changesEntry($get),
                    Text::make(self::passengersNotice($get))->color('warning'),
                ]),
        ];
    }

    /**
     * Pasajeros con boleto vigente en el viaje, con la hora a la que suben. Sin
     * tabla: en celular se apilaría en un renglón por dato.
     */
    public static function passengersEntry(ScheduleSpecialTime $record): RepeatableEntry
    {
        return RepeatableEntry::make('passengers')
            ->label('Pasajeros a avisar')
            ->hiddenLabel()
            ->state(self::passengers($record)->all())
            ->placeholder('No hay pasajeros a avisar: ese viaje no tiene boletos vendidos.')
            ->columns(['default' => 2, 'md' => 4])
            ->schema([
                TextEntry::make('passenger')->label('Pasajero')->hiddenLabel()->weight(FontWeight::SemiBold),
                TextEntry::make('phone')
                    ->label('Teléfono')
                    ->hiddenLabel()
                    ->icon(fn (string $state): ?Heroicon => $state === self::NO_PHONE ? null : Heroicon::Phone)
                    ->color(fn (string $state): string => $state === self::NO_PHONE ? 'gray' : 'primary')
                    ->url(fn (string $state): ?string => $state === self::NO_PHONE ? null : 'tel:'.preg_replace('/[^\d+]/', '', $state)),
                TextEntry::make('boarding')->label('Sube en')->hiddenLabel()->columnSpan(['default' => 2, 'md' => 1]),
                TextEntry::make('sold')->label('Boleto')->hiddenLabel()->color('gray')->columnSpan(['default' => 2, 'md' => 1]),
            ]);
    }

    /**
     * Muestra el error debajo de la parada que lo causó y no deja seguir. Lo
     * que no es de una parada sale como aviso.
     */
    public static function fail(InvalidArgumentException $error, Component $livewire, string $statePath, bool $isEditing = false): never
    {
        if (! $error instanceof SpecialTimeException) {
            Notification::make()
                ->title('Revisá las horas')
                ->body($error->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }

        // Lleva la pantalla hasta la parada con error, como las validaciones de Filament.
        $livewire->dispatch('form-validation-error', livewireId: $livewire->getId());

        throw ValidationException::withMessages([
            "{$statePath}.times.{$error->locationId}" => $error->getMessage()
                .($isEditing && $error->getMessage() === ScheduleSpecialTimesService::NOTHING_CHANGES ? ' Para quitar las horas especiales, cerrá y usá "Volver a las habituales".' : ''),
        ]);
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
     * Datos iniciales del formulario para un servicio y una fecha.
     *
     * @return array{date: string, schedule_id: int, times: array<int, string>, moved_from: ?string, move_others: bool}
     */
    public static function data(Schedule $schedule, string $date): array
    {
        $times = self::currentTimes($schedule, $date);

        return [
            'date' => $date,
            'schedule_id' => $schedule->id,
            'times' => $times,
            'moved_from' => array_values($times)[0] ?? null,
            'move_others' => true,
        ];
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

    /**
     * @return array<Grid>
     */
    private static function serviceFields(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                DatePicker::make('date')
                    ->label('Fecha')
                    ->displayFormat('d/m/Y')
                    ->required()
                    ->minDate(fn () => today())
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillTimes($get, $set))
                    ->validationMessages([
                        'required' => 'Elegí la fecha.',
                        'after_or_equal' => 'La fecha no puede ser anterior a hoy.',
                    ]),
                Select::make('schedule_id')
                    ->label('Servicio')
                    ->options(fn (): array => self::scheduleOptions())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillTimes($get, $set))
                    ->validationMessages(['required' => 'Elegí el servicio.']),
            ]),
        ];
    }

    /**
     * Una parada por renglón, en el orden del recorrido.
     *
     * @param  Collection<int, array{location_id: int, name: string, habitual: string, current: string, ticket_arrival: ?string}>  $stops
     * @return array<TimePicker>
     */
    private static function timeFields(Collection $stops): array
    {
        return $stops->map(fn (array $stop, int $index): TimePicker => TimePicker::make("times.{$stop['location_id']}")
            ->label($stop['name'])
            ->inlineLabel()
            ->suffix("Habitual {$stop['habitual']}")
            ->helperText($stop['ticket_arrival'] === null ? null : "Hoy el boleto muestra {$stop['ticket_arrival']} de llegada. Si no cambiás esta hora, sigue igual.")
            ->seconds(false)
            ->displayFormat('H:i')
            ->required()
            ->markAsRequired(false)
            ->validationMessages(['required' => "Indicá la hora de {$stop['name']}."])
            ->when($index === 0, fn (TimePicker $field): TimePicker => $field
                // Al salir del campo: mientras se escribe, la hora está incompleta.
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire, TimePicker $component) => $get('move_others')
                    ? self::moveOthers($get, $set, $livewire, $component->getContainer()->getStatePath())
                    : null)))
            ->all();
    }

    /**
     * Mueve las demás paradas lo mismo que la salida desde la última vez.
     */
    private static function moveOthers(Get $get, Set $set, Component $livewire, string $statePath): void
    {
        $stops = self::stops($get);
        $times = self::times($get('times'));

        if ($stops->isEmpty() || blank($get('moved_from')) || blank($times[$stops->first()['location_id']] ?? null)) {
            return;
        }

        $departurePath = "{$statePath}.times.{$stops->first()['location_id']}";
        $livewire->resetErrorBag($departurePath);

        try {
            $times = app(ScheduleSpecialTimesService::class)->moveWithDeparture($stops, $times, $get('moved_from'));
        } catch (InvalidArgumentException $e) {
            // Sin actualizar moved_from: al corregir la salida se mueven bien.
            $livewire->addError($departurePath, $e->getMessage());

            return;
        }

        $set('times', $times);
        $set('moved_from', $times[$stops->first()['location_id']]);
    }

    /**
     * Solo cambia la salida: las demás vuelven a la hora que tenían al abrir.
     */
    private static function keepOthers(Get $get, Set $set): void
    {
        $stops = self::stops($get);
        $origin = $stops->first()['location_id'];
        $times = $stops->pluck('current', 'location_id')->all();

        $set('moved_from', $times[$origin]);
        $set('times', array_replace($times, [$origin => self::times($get('times'))[$origin] ?? null]));
    }

    private static function fillTimes(Get $get, Set $set): void
    {
        $times = self::stops($get)->pluck('current', 'location_id')->all();

        $set('times', $times);
        $set('moved_from', array_values($times)[0] ?? null);
        $set('move_others', true);
    }

    /**
     * Paradas del servicio elegido con las horas de la fecha elegida.
     *
     * @return Collection<int, array{location_id: int, name: string, habitual: string, current: string, ticket_arrival: ?string}>
     */
    private static function stops(Get $get): Collection
    {
        $schedule = self::schedule($get);

        try {
            return $schedule ? app(ScheduleSpecialTimesService::class)->stops($schedule, $get('date')) : collect();
        } catch (InvalidArgumentException) {
            return collect();
        }
    }

    private static function hasNoService(Get $get): bool
    {
        $schedule = self::schedule($get);

        return $schedule !== null && filled($get('date')) && ! ServiceDays::hasService((string) $get('date'), (int) $schedule->route_id);
    }

    private static function alreadyLoaded(Get $get): bool
    {
        return filled($get('date')) && filled($get('schedule_id')) && ScheduleSpecialTime::query()
            ->where('schedule_id', $get('schedule_id'))
            ->whereDate('date', $get('date'))
            ->exists();
    }

    /**
     * Un renglón por parada también en celular.
     */
    private static function changesEntry(Get $get): KeyValueEntry
    {
        try {
            $changes = self::changes($get);
        } catch (InvalidArgumentException) {
            $changes = collect();
        }

        return KeyValueEntry::make('changes')
            ->label('Paradas que cambian')
            ->keyLabel('Parada')
            ->valueLabel('Habitual → Ese día')
            ->state($changes->mapWithKeys(fn (array $row): array => [$row['name'] => "{$row['before']} → {$row['after']}"])->all());
    }

    /**
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    private static function changes(Get $get): Collection
    {
        $schedule = self::schedule($get) ?? throw new InvalidArgumentException('El servicio ya no está disponible.');

        return app(ScheduleSpecialTimesService::class)->planFromTimes($schedule, (string) $get('date'), self::times($get('times')));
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
     * @return array<int, string>
     */
    private static function scheduleOptions(): array
    {
        return Schedule::query()
            ->with('route')
            ->bookable()
            ->get()
            ->mapWithKeys(fn (Schedule $schedule): array => [$schedule->id => self::scheduleLabel($schedule)])
            ->sort()
            ->all();
    }

    /**
     * @return Collection<int, array{passenger: string, phone: string, boarding: string, sold: string}>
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
            'passenger' => $ticket->passenger?->full_name ?? '—',
            'phone' => $ticket->passenger?->phone_number ?: self::NO_PHONE,
            'boarding' => sprintf('Sube en %s a las %s', $ticket->origin?->name ?? '—', $times[$ticket->origin_location_id] ?? '—'),
            'sold' => "Boleto N° {$ticket->id}".($ticket->sale?->user ? " · Vendió {$ticket->sale->user->name}" : ''),
        ]);
    }
}
