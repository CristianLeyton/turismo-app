<?php

namespace App\Filament\Pages;

use App\Models\Route;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Setting;
use App\Support\BrandPalette;
use App\Support\FixedTicketPrice;
use BackedEnum;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Página Configuración > Parámetros (solo quien tiene `settings.manage`).
 *
 * Agrupa los parámetros del sistema en pestañas según a qué afectan: Venta,
 * Boleto (la sección de emisión solo con `settings.ticket_emission`), Calendario
 * (solo con `settings.calendar`), Seguridad (solo con `settings.security`),
 * Clientes (esta solo con el permiso `settings.client_panel`) y
 * Apariencia (solo con `settings.appearance`). Un parámetro nuevo lleva una constante en
 * Setting, su campo en la pestaña que corresponde y su entrada en TAB_FIELDS
 * (ver la sección "Parámetros" del skill filament-ui).
 */
class TicketSettings extends Page
{
    /** Cuántas salidas próximas se muestran debajo de cada ruta. */
    protected const UPCOMING_DEPARTURES = 4;

    /** @var array<string, string> Días ISO para los campos de días por ruta. */
    protected const WEEKDAY_SHORT_OPTIONS = [
        '1' => 'Lu',
        '2' => 'Ma',
        '3' => 'Mi',
        '4' => 'Ju',
        '5' => 'Vi',
        '6' => 'Sá',
        '7' => 'Do',
    ];

    /** @var array<int, string> Abreviaturas para el resumen de las excepciones, sin depender del locale. */
    protected const WEEKDAY_SHORT_NAMES = [
        1 => 'Lun',
        2 => 'Mar',
        3 => 'Mié',
        4 => 'Jue',
        5 => 'Vie',
        6 => 'Sáb',
        7 => 'Dom',
    ];

    /**
     * Campos de cada pestaña. Alimenta el badge de errores y la notificación
     * de guardado fallido, así ambos nombran siempre las mismas pestañas.
     *
     * @var array<string, list<string>>
     */
    public const TAB_FIELDS = [
        'Venta' => ['permitir_acompanantes', 'venta_limite_horas', 'limite_pasajeros_venta', 'selectores_detallados', 'observaciones_activas', 'precio_fijo_activo', 'precio_fijo_periodos'],
        'Boleto' => ['descarga_automatica_pdf', 'whatsapp_mensaje', 'contact_lines'],
        'Calendario' => ['route_weekdays', 'service_exceptions'],
        'Seguridad' => ['require_password_ticket_delete', 'require_password_ticket_reschedule', 'require_password_ticket_edit'],
        'Clientes' => ['panel_clientes_activo', 'client_advance_notice_hours'],
        'Apariencia' => ['primary_color'],
    ];

    /** Permiso para ver la pestaña Clientes y prender o apagar el panel. */
    public const CLIENT_PANEL_PERMISSION = 'settings.client_panel';

    /** Permiso para ver la pestaña Apariencia y cambiar el color principal. */
    public const APPEARANCE_PERMISSION = 'settings.appearance';

    /** Permiso para ver y cambiar el estilo de los selectores de origen y destino. */
    public const SALE_SELECTORS_PERMISSION = 'settings.sale_selectors';

    /** Permiso para ver y prender o apagar las observaciones de la venta. */
    public const SALE_OBSERVATIONS_PERMISSION = 'settings.sale_observations';

    /** Permiso para ver y cambiar la emisión al finalizar la venta (PDF automático y mensaje de WhatsApp). */
    public const TICKET_EMISSION_PERMISSION = 'settings.ticket_emission';

    /** Permiso para ver y cambiar el precio fijo de los boletos. */
    public const FIXED_PRICE_PERMISSION = 'settings.fixed_price';

    /** Permiso para ver y cambiar el máximo de pasajeros por venta. */
    public const PASSENGER_LIMIT_PERMISSION = 'settings.passenger_limit';

    /** Permiso para ver la pestaña Calendario y cambiar los días de servicio y sus excepciones. */
    public const CALENDAR_PERMISSION = 'settings.calendar';

    /** Permiso para ver la pestaña Seguridad y cambiar la confirmación de contraseña. */
    public const SECURITY_PERMISSION = 'settings.security';

    /** Tope de los montos del precio fijo (mismo máximo que el precio a mano). */
    private const FIXED_PRICE_MAX = 999999;

    /** Mensaje de la grilla cuando ningún período rige hoy (vacía o solo futuros). */
    private const FIXED_PRICE_NO_CURRENT_PERIOD_MESSAGE = 'Tiene que haber un precio vigente para hoy: cargá un período que empiece hoy o antes.';

    private const PRIMARY_COLOR_INVALID_MESSAGE = 'Elegí un color válido en formato #RRGGBB (por ejemplo, #10288c).';

    public const WHATSAPP_MENSAJE_MAX = 300;

    private const PHONE_INVALID_MESSAGE = 'Ingresá un teléfono válido (solo números, espacios, guiones, paréntesis y +).';

    /** @var array<string, mixed> */
    public ?array $data = [];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Cog6Tooth;

    protected static ?string $navigationLabel = 'Parámetros';

    protected static ?string $title = 'Parámetros';

    protected ?string $heading = 'Parámetros';

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 100;

    public static function canAccess(): bool
    {
        return Auth::check() && (bool) Auth::user()?->can('settings.manage');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $this->form->fill($this->getFormData());
    }

    /**
     * Valores actuales de los parámetros para el formulario. Las excepciones
     * de fechas ya pasadas no se cargan: no afectan nada y fallarían la
     * validación de fecha mínima.
     *
     * @return array<string, mixed>
     */
    protected function getFormData(): array
    {
        $today = today()->format('Y-m-d');

        return [
            'require_password_ticket_delete' => Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE),
            'require_password_ticket_reschedule' => Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE),
            'require_password_ticket_edit' => Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT),
            'venta_limite_horas' => Setting::ventaLimiteHoras(),
            'limite_pasajeros_venta' => Setting::limitePasajerosVenta(),
            'permitir_acompanantes' => Setting::permiteAcompanantes(),
            'descarga_automatica_pdf' => Setting::descargaAutomaticaPdf(),
            'whatsapp_mensaje' => Setting::whatsappMensaje(),
            'contact_lines' => array_map(fn (array $line): array => [
                'name' => $line['name'],
                'phone' => $line['phone'],
            ], Setting::contactLines()),
            'route_weekdays' => self::routeWeekdaysFormData(),
            'service_exceptions' => array_values(array_map(fn (array $exception): array => [
                'date' => $exception['date'],
                'has_service' => $exception['has_service'] ? '1' : '0',
                'reason' => $exception['reason'],
                // Solo las rutas que siguen existiendo: una ruta eliminada no
                // está entre las opciones y trabaría el guardado.
                'route_ids' => array_map('strval', array_values(array_intersect(
                    $exception['route_ids'],
                    array_keys(self::exceptionRouteOptions()),
                ))),
            ], collect(Setting::serviceExceptions())
                ->filter(fn (array $exception): bool => $exception['date'] >= $today)
                ->sortBy('date')
                ->all())),
            'panel_clientes_activo' => Setting::panelClientesActivo(),
            'client_advance_notice_hours' => Setting::clientAdvanceNoticeHours(),
            'selectores_detallados' => Setting::selectoresDetallados(),
            'observaciones_activas' => Setting::observacionesActivas(),
            'precio_fijo_activo' => Setting::precioFijoActivo(),
            'precio_fijo_periodos' => array_map(fn (array $period): array => [
                'desde' => $period['desde'],
                'boleto' => $period['boleto'],
                // Una columna por clase del catálogo; vacía si el período no
                // tiene su precio (los períodos anteriores a las clases).
                'clases' => self::seatClassCatalog()
                    ->mapWithKeys(fn (SeatClass $class): array => [$class->id => $period['clases'][$class->id] ?? null])
                    ->all(),
                'seguro' => $period['seguro'],
            ], Setting::precioFijoPeriodos()),
            'primary_color' => Setting::primaryColor(),
        ];
    }

    /**
     * ¿Quien usa la página puede ver la pestaña Clientes y cambiar el panel?
     */
    protected function canManageClientPanel(): bool
    {
        return (bool) Auth::user()?->can(self::CLIENT_PANEL_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede ver la pestaña Apariencia y cambiar el color?
     */
    protected function canManageAppearance(): bool
    {
        return (bool) Auth::user()?->can(self::APPEARANCE_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede cambiar el estilo de los selectores de origen y destino?
     */
    protected function canManageSaleSelectors(): bool
    {
        return (bool) Auth::user()?->can(self::SALE_SELECTORS_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede prender o apagar las observaciones de la venta?
     */
    protected function canManageSaleObservations(): bool
    {
        return (bool) Auth::user()?->can(self::SALE_OBSERVATIONS_PERMISSION);
    }

    /**
     * Períodos de la grilla con fecha `Y-m-d` y montos enteros, ordenados por
     * "Desde". Las filas sin fecha se descartan.
     *
     * @param  array<array-key, mixed>  $periods
     * @return list<array{desde: string, boleto: int, seguro: int}>
     */
    protected static function normalizedPeriods(array $periods): array
    {
        $catalogIds = self::seatClassCatalog()->keys()->all();

        return collect($periods)
            ->filter(fn (mixed $period): bool => is_array($period) && filled($period['desde'] ?? null))
            ->map(function (array $period) use ($catalogIds): array {
                $normalized = [
                    'desde' => Carbon::parse($period['desde'])->format('Y-m-d'),
                    'boleto' => (int) ($period['boleto'] ?? 0),
                    'seguro' => (int) ($period['seguro'] ?? 0),
                ];

                // Solo las clases que siguen en el catálogo y tienen precio:
                // así el precio de una clase borrada deja de guardarse, y un
                // período sin clases queda guardado igual que antes.
                $classes = collect(is_array($period['clases'] ?? null) ? $period['clases'] : [])
                    ->filter(fn (mixed $price, mixed $id): bool => in_array((int) $id, $catalogIds, true) && is_numeric($price))
                    ->mapWithKeys(fn (mixed $price, mixed $id): array => [(int) $id => (int) $price])
                    ->sortKeys()
                    ->all();

                if ($classes !== []) {
                    $normalized['clases'] = $classes;
                }

                return $normalized;
            })
            ->sortBy('desde')
            ->values()
            ->all();
    }

    /**
     * Catálogo de clases de asiento, para las columnas de la grilla.
     *
     * @return Collection<int, SeatClass>
     */
    protected static function seatClassCatalog(): Collection
    {
        return once(fn (): Collection => SeatClass::query()->orderBy('name')->get()->keyBy('id'));
    }

    /**
     * Ids de las clases asignadas a algún asiento activo: son las que tienen
     * que tener precio en el período vigente y en los futuros.
     *
     * @return list<int>
     */
    protected static function seatClassIdsInUse(): array
    {
        return once(fn (): array => Seat::query()
            ->where('is_active', true)
            ->whereNotNull('seat_class_id')
            ->distinct()
            ->pluck('seat_class_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Campos de precio de cada clase del catálogo en una fila de la grilla.
     * Son opcionales, salvo para una clase asignada a asientos en el período
     * vigente o en uno futuro (la misma regla que el diseñador de asientos).
     *
     * @return list<TextInput>
     */
    protected function seatClassPriceInputs(): array
    {
        return self::seatClassCatalog()
            ->map(fn (SeatClass $class): TextInput => $this->fixedPriceAmountInput(
                "clases.{$class->id}",
                $class->name,
                "el precio de {$class->name}",
                1,
                required: fn (Get $get): bool => in_array($class->id, self::seatClassIdsInUse(), true)
                    && FixedTicketPrice::periodRequiresClassPrices(
                        self::periodFrom($get('desde')),
                        array_map(
                            fn (mixed $period): ?string => self::periodFrom(is_array($period) ? ($period['desde'] ?? null) : null),
                            array_values((array) $get('../../precio_fijo_periodos')),
                        ),
                    ),
                requiredMessage: "{$class->name} está asignada a asientos: cargá su precio.",
            ))
            ->values()
            ->all();
    }

    /** "Desde" de una fila como `Y-m-d`, o null si todavía no tiene fecha. */
    protected static function periodFrom(mixed $value): ?string
    {
        return filled($value) ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    /**
     * ¿Algún período de la grilla empieza hoy o antes?
     *
     * @param  array<array-key, mixed>  $periods
     */
    protected static function periodsCoverToday(array $periods): bool
    {
        $today = today()->format('Y-m-d');

        return collect(self::normalizedPeriods($periods))
            ->contains(fn (array $period): bool => $period['desde'] <= $today);
    }

    /**
     * Encabezado de una fila de la grilla: "Hasta dd/mm/aaaa" (el día anterior
     * al período siguiente) o "en adelante", y "Vigente" si rige hoy. Se
     * calcula sobre lo cargado en el formulario, aunque todavía no se guardó.
     *
     * @param  array<array-key, mixed>  $items
     */
    protected function fixedPricePeriodLabel(array $items, string $key): string
    {
        $from = $items[$key]['desde'] ?? null;

        if (blank($from)) {
            return 'Período nuevo';
        }

        $from = Carbon::parse($from)->format('Y-m-d');
        $starts = collect($items)
            ->map(fn (mixed $item): ?string => is_array($item) && filled($item['desde'] ?? null) ? Carbon::parse($item['desde'])->format('Y-m-d') : null)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $next = $starts->first(fn (string $start): bool => $start > $from);
        $current = $starts->last(fn (string $start): bool => $start <= today()->format('Y-m-d'));

        $label = 'Desde '.Carbon::parse($from)->format('d/m/Y').' · '.($next === null
            ? 'en adelante'
            : 'Hasta '.Carbon::parse($next)->subDay()->format('d/m/Y'));

        return $from === $current ? "{$label} · Vigente" : $label;
    }

    /**
     * Texto de la confirmación al borrar un período de la grilla, con el rango
     * que muestra la grilla aunque no esté guardada. Si hay boletos vendidos
     * antes de que el boleto guardara su seguro que dependen de ese período y
     * todavía no viajaron, avisa cuántos son.
     *
     * @param  array<array-key, mixed>  $items
     */
    protected static function fixedPricePeriodDeleteDescription(array $items, string $key): string
    {
        $from = $items[$key]['desde'] ?? null;

        if (blank($from)) {
            return 'Vas a borrar este período. El cambio se aplica al guardar.';
        }

        $from = Carbon::parse($from)->format('Y-m-d');
        $starts = collect($items)
            ->map(fn (mixed $item): ?string => is_array($item) && filled($item['desde'] ?? null) ? Carbon::parse($item['desde'])->format('Y-m-d') : null)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $simple = 'Vas a borrar el período desde el '.Carbon::parse($from)->format('d/m/Y').'. El cambio se aplica al guardar.';

        // El período más antiguo también cubre las ventas anteriores a él.
        $count = FixedTicketPrice::legacyTicketsDependingOn(
            $from === $starts->first() ? null : $from,
            $starts->first(fn (string $start): bool => $start > $from),
        );

        if ($count === 0) {
            return $simple;
        }

        $tickets = $count === 1
            ? '1 boleto vendido en este período todavía no viajó y toma de acá el seguro para menores'
            : "{$count} boletos vendidos en este período todavía no viajaron y toman de acá el seguro para menores";

        return "{$simple} {$tickets}: si lo borrás, al agregarles o quitarles un menor van a usar el seguro de otro período.";
    }

    /**
     * ¿Quien usa la página puede prender o apagar el precio fijo y cambiar sus montos?
     */
    protected function canManageFixedPrice(): bool
    {
        return (bool) Auth::user()?->can(self::FIXED_PRICE_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede cambiar el máximo de pasajeros por venta?
     */
    protected function canManagePassengerLimit(): bool
    {
        return (bool) Auth::user()?->can(self::PASSENGER_LIMIT_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede cambiar cómo se entregan los boletos al finalizar la venta?
     */
    protected function canManageTicketEmission(): bool
    {
        return (bool) Auth::user()?->can(self::TICKET_EMISSION_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede ver la pestaña Calendario y cambiar los días de servicio?
     */
    protected function canManageCalendar(): bool
    {
        return (bool) Auth::user()?->can(self::CALENDAR_PERMISSION);
    }

    /**
     * ¿Quien usa la página puede ver la pestaña Seguridad y cambiar la confirmación de contraseña?
     */
    protected function canManageSecurity(): bool
    {
        return (bool) Auth::user()?->can(self::SECURITY_PERMISSION);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('parametros')
                    ->persistTabInQueryString('pestana')
                    ->columnSpanFull()
                    ->tabs([
                        $this->tab('Venta', Heroicon::OutlinedShoppingCart, $this->saleComponents()),
                        $this->tab('Boleto', Heroicon::OutlinedTicket, $this->ticketComponents()),
                        $this->tab('Calendario', Heroicon::OutlinedCalendarDays, $this->calendarComponents())
                            ->visible(fn (): bool => $this->canManageCalendar()),
                        $this->tab('Seguridad', Heroicon::OutlinedLockClosed, $this->securityComponents())
                            ->visible(fn (): bool => $this->canManageSecurity()),
                        $this->tab('Clientes', Heroicon::OutlinedUsers, $this->clientComponents())
                            ->visible(fn (): bool => $this->canManageClientPanel()),
                        $this->tab('Apariencia', Heroicon::OutlinedSwatch, $this->appearanceComponents())
                            ->visible(fn (): bool => $this->canManageAppearance()),
                    ]),
            ]);
    }

    /**
     * Pestaña con badge rojo que cuenta los campos con error de la pestaña.
     *
     * @param  array<Component|\Filament\Forms\Components\Field>  $components
     */
    protected function tab(string $label, Heroicon $icon, array $components): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->badge(fn (): ?int => $this->countTabErrors($label) ?: null)
            ->badgeColor('danger')
            ->schema($components);
    }

    /**
     * @return array<Component>
     */
    protected function saleComponents(): array
    {
        return [
            Section::make('Venta con acompañante')
                ->columnSpanFull()
                ->schema([
                    Toggle::make('permitir_acompanantes')
                        ->label('Vender boletos con acompañante')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Solo muestra u oculta los campos de menor y mascotas al vender. No cambia las reglas de venta.')
                        ->default(true),
                ]),

            Section::make('Venta fuera de término')
                ->description('Plazo para vender un pasaje de un colectivo que ya salió.')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('venta_limite_horas')
                        ->label('Horas de venta después de la salida')
                        ->helperText('0 = sin límite.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Cuenta desde la salida en la parada donde sube el pasajero. Ej.: con 5 horas, un viaje que salió a las 08:00 se vende hasta las 13:00. Quien tenga el permiso «Vender después del límite de salida» puede vender igual.')
                        ->integer()
                        ->minValue(0)
                        ->maxValue(720)
                        ->required()
                        ->default(Setting::VENTA_LIMITE_HORAS_DEFAULT)
                        ->suffix('horas')
                        ->validationMessages([
                            'required' => 'Ingresá la cantidad de horas.',
                            'numeric' => 'La cantidad de horas tiene que ser un número.',
                            'integer' => 'La cantidad de horas tiene que ser un número entero.',
                            'min' => 'La cantidad de horas no puede ser negativa.',
                            'max' => 'La cantidad de horas no puede ser mayor a :max.',
                        ]),
                ]),

            Section::make('Pasajeros por venta')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->canManagePassengerLimit())
                ->schema([
                    TextInput::make('limite_pasajeros_venta')
                        ->label('Máximo de pasajeros por venta')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Es la cantidad máxima que ofrece "Cantidad de pasajeros" al vender. Las ventas ya hechas no cambian.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(Setting::LIMITE_PASAJEROS_VENTA_MAX)
                        ->required()
                        ->default(Setting::LIMITE_PASAJEROS_VENTA_DEFAULT)
                        ->suffix('pasajeros')
                        ->validationMessages([
                            'required' => 'Ingresá la cantidad de pasajeros.',
                            'numeric' => 'La cantidad de pasajeros tiene que ser un número.',
                            'integer' => 'La cantidad de pasajeros tiene que ser un número entero.',
                            'min' => 'La cantidad de pasajeros tiene que ser de al menos :min.',
                            'max' => 'La cantidad de pasajeros no puede ser mayor a :max.',
                        ]),
                ]),

            Section::make('Selectores de origen y destino')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->canManageSaleSelectors())
                ->schema([
                    Toggle::make('selectores_detallados')
                        ->label('Selectores de origen y destino detallados')
                        ->helperText('Apagado, origen y destino se eligen de una lista simple.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Prendido, cada parada se muestra numerada según el recorrido, los destinos se agrupan por sentido ("Hacia Salta") y la lista tiene buscador cuando hay más de 10 paradas. No cambia qué paradas se pueden vender.')
                        ->default(false),
                ]),

            Section::make('Observaciones')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->canManageSaleObservations())
                ->schema([
                    Toggle::make('observaciones_activas')
                        ->label('Observaciones en la venta')
                        ->helperText('Apagado, no se cargan ni se muestran observaciones; las ya cargadas se conservan.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Prendido, la venta y "Editar boleto" ofrecen una nota interna de hasta 280 caracteres. Se ve en la lista de pasajeros del viaje (modal, PDF y Excel), en el detalle del boleto y en la auditoría; nunca en el boleto del pasajero. En el modal y el PDF del viaje reemplaza a la columna Teléfono.')
                        ->default(false),
                ]),

            Section::make('Precio de los boletos')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->canManageFixedPrice())
                ->schema([
                    Toggle::make('precio_fijo_activo')
                        ->label('Precio fijo activo')
                        ->helperText('Prendido, el precio se calcula solo.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Cada boleto (ida o vuelta) vale el precio de la clase de su asiento más el seguro si viaja con un menor. Los asientos sin clase son "Normal" y valen el precio del boleto. Los boletos ya vendidos no cambian. Apagado, el precio se carga a mano como siempre.')
                        ->live()
                        ->default(false),

                    Repeater::make('precio_fijo_periodos')
                        ->label('Períodos de precio')
                        ->helperText('Cada período rige desde su fecha hasta el día anterior al siguiente. El precio lo decide el día de la venta, no el del viaje.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Ej.: un período desde el 20/11 a $70.000 y otro desde el 02/12 a $160.000: el sistema cambia solo el 02/12. Los boletos guardan el seguro con que se vendieron. Los más viejos lo toman de esta grilla al editar el menor: por eso, al borrar un período, se avisa si alguno depende de él.')
                        ->addActionLabel('Agregar período')
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->columns(['default' => 1, 'sm' => 3])
                        ->itemLabel(fn (Repeater $component, string $key): string => $this->fixedPricePeriodLabel($component->getRawState() ?? [], $key))
                        // Borrar un período cambia el seguro que toman los boletos
                        // vendidos antes de que el boleto guardara el suyo: siempre
                        // se confirma, y se avisa cuántos dependen de él.
                        ->deleteAction(fn (Action $action): Action => $action
                            ->requiresConfirmation()
                            ->modalHeading('Borrar período')
                            ->modalDescription(fn (array $arguments, Repeater $component): string => self::fixedPricePeriodDeleteDescription(
                                $component->getRawState() ?? [],
                                (string) ($arguments['item'] ?? ''),
                            ))
                            ->modalSubmitActionLabel('Borrar'))
                        ->visible(fn (Get $get): bool => (bool) $get('precio_fijo_activo'))
                        ->required(fn (Get $get): bool => (bool) $get('precio_fijo_activo'))
                        ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (! self::periodsCoverToday(is_array($value) ? $value : [])) {
                                $fail(self::FIXED_PRICE_NO_CURRENT_PERIOD_MESSAGE);
                            }
                        })
                        ->validationMessages([
                            'required' => self::FIXED_PRICE_NO_CURRENT_PERIOD_MESSAGE,
                        ])
                        ->schema([
                            DatePicker::make('desde')
                                ->label('Desde')
                                ->displayFormat('d/m/Y')
                                ->live()
                                ->required()
                                ->distinct()
                                ->validationMessages([
                                    'required' => 'Ingresá la fecha desde la que rige el período.',
                                    'distinct' => 'Hay más de un período que empieza el mismo día.',
                                ]),

                            $this->fixedPriceAmountInput('boleto', 'Precio del boleto', 'el precio del boleto', 1),

                            ...$this->seatClassPriceInputs(),

                            $this->fixedPriceAmountInput('seguro', 'Seguro para menores', 'el seguro para menores', 0)
                                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Se suma por cada tramo en que el pasajero viaja con un menor. 0 = no se cobra seguro.'),
                        ]),
                ]),
        ];
    }

    /**
     * Monto de un período de precio, en pesos enteros. La grilla entera se
     * oculta con el precio fijo apagado: así no se valida ni se pisa al guardar.
     */
    protected function fixedPriceAmountInput(string $name, string $label, string $article, int $min, bool|Closure $required = true, ?string $requiredMessage = null): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('$')
            ->integer()
            ->minValue($min)
            ->maxValue(self::FIXED_PRICE_MAX)
            ->required($required)
            ->validationMessages([
                'required' => $requiredMessage ?? "Ingresá {$article}.",
                'numeric' => 'El monto tiene que ser un número.',
                'integer' => 'El monto tiene que ser un número entero, sin centavos.',
                'min' => $min === 0 ? 'El monto no puede ser negativo.' : 'El monto tiene que ser de al menos $:min.',
                'max' => 'El monto no puede ser mayor a $999.999.',
            ]);
    }

    /**
     * @return array<Component>
     */
    protected function ticketComponents(): array
    {
        return [
            Section::make('Emisión al finalizar la venta')
                ->columnSpanFull()
                ->visible(fn (): bool => $this->canManageTicketEmission())
                ->schema([
                    Toggle::make('descarga_automatica_pdf')
                        ->label('Descargar PDF automáticamente al vender')
                        ->helperText('Desactivado: se abre la vista previa del boleto con un link para compartir.')
                        ->live()
                        ->default(true),

                    TextInput::make('whatsapp_mensaje')
                        ->label('Texto del mensaje de WhatsApp')
                        ->placeholder(Setting::WHATSAPP_MENSAJE_DEFAULT)
                        ->helperText('Usá {link} donde va la URL del boleto.')
                        ->maxLength(self::WHATSAPP_MENSAJE_MAX)
                        ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && ! str_contains((string) $value, '{link}')) {
                                $fail('El mensaje tiene que incluir {link} para que lleve la URL del boleto.');
                            }
                        })
                        ->validationMessages([
                            'max' => 'El mensaje no puede tener más de :max caracteres.',
                        ])
                        ->visible(fn (Get $get): bool => ! (bool) $get('descarga_automatica_pdf')),
                ]),

            Section::make('Líneas de contacto')
                ->description('Aparecen en todos los boletos, en este orden.')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('contact_lines')
                        ->hiddenLabel()
                        ->addActionLabel('Agregar línea')
                        ->defaultItems(0)
                        ->maxItems(Setting::CONTACT_LINES_MAX)
                        ->columns(2)
                        ->validationMessages([
                            'max' => 'Podés cargar como máximo :max líneas.',
                        ])
                        ->schema([
                            TextInput::make('name')
                                ->label('Nombre (opcional)')
                                ->placeholder('Ej.: Orán')
                                ->maxLength(30)
                                ->validationMessages([
                                    'max' => 'El nombre no puede tener más de :max caracteres.',
                                ]),

                            TextInput::make('phone')
                                ->label('Teléfono')
                                ->placeholder('Ej.: 3878-804506')
                                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Cargalo como se marca desde un celular. Para clientes de otras provincias, con +54 9. En el boleto se puede tocar para llamar.')
                                ->tel()
                                ->required()
                                ->maxLength(20)
                                ->regex('/^\+?[\d\s\-()]{6,20}$/')
                                ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                    if (strlen(preg_replace('/\D+/', '', (string) $value) ?? '') < 6) {
                                        $fail(self::PHONE_INVALID_MESSAGE);
                                    }
                                })
                                ->validationMessages([
                                    'required' => 'Ingresá el teléfono.',
                                    'max' => 'El teléfono no puede tener más de :max caracteres.',
                                    'regex' => self::PHONE_INVALID_MESSAGE,
                                ]),
                        ]),
                ]),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function calendarComponents(): array
    {
        return [
            Section::make('Días con servicio de cada ruta')
                ->description('En días sin servicio no se vende ni se crean viajes, y los boletos ya vendidos no cambian.')
                ->afterHeader([
                    Icon::make(Heroicon::OutlinedInformationCircle)
                        ->color('primary')
                        ->tooltip('Quien tenga el permiso «Vender en días sin servicio» puede operar igual. El panel de clientes nunca permite elegir esas fechas.'),
                ])
                ->columnSpanFull()
                // Dos rutas por fila en escritorio: cada refuerzo queda al lado de su ruta.
                ->columns(['default' => 1, 'lg' => 2])
                ->schema(self::routeWeekdaysFields()),

            Section::make('Excepciones por fecha')
                ->description('Mandan sobre los días de cada ruta y, sin rutas elegidas, aplican a todas.')
                ->afterHeader([
                    Icon::make(Heroicon::OutlinedInformationCircle)
                        ->color('primary')
                        ->tooltip('Ej.: «Con servicio» para el día que sale un refuerzo, «Sin servicio» para un feriado.'),
                ])
                ->columnSpanFull()
                ->schema([
                    Repeater::make('service_exceptions')
                        ->label('Excepciones por fecha')
                        ->hiddenLabel()
                        ->addActionLabel('Agregar excepción')
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->collapsible()
                        // Las guardadas se pliegan para recorrer la lista por su
                        // resumen; las nuevas quedan abiertas para completarlas.
                        ->collapsed(fn (Schema $item): bool => filled($item->getStateSnapshot()['date'] ?? null))
                        ->itemLabel(fn (array $state): string => self::exceptionSummary($state))
                        // En el celular el resumen cortado no mostraba el tipo ni las rutas.
                        ->truncateItemLabel(false)
                        ->deleteAction(fn (Action $action): Action => $action
                            ->requiresConfirmation()
                            ->modalHeading('Borrar excepción')
                            ->modalDescription('Se quita de la lista. No se aplica hasta que guardes los cambios.')
                            ->modalSubmitActionLabel('Borrar'))
                        ->columns(4)
                        ->schema([
                            DatePicker::make('date')
                                ->label('Fecha')
                                ->displayFormat('d/m/Y')
                                ->minDate(fn (): string => today()->format('Y-m-d'))
                                ->required()
                                ->live()
                                // Una fecha admite varias excepciones, pero una para todas
                                // las rutas no puede convivir con otras: no se vería cuál manda.
                                ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $sameDate = self::exceptionsOnSameDate($attribute, $get('data.service_exceptions', isAbsolute: true) ?? []);

                                    if (count($sameDate) > 1 && collect($sameDate)->contains(fn (array $exception): bool => blank($exception['route_ids'] ?? null))) {
                                        $fail('Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas.');
                                    }
                                })
                                ->validationMessages([
                                    'required' => 'Ingresá la fecha.',
                                    'after_or_equal' => 'La fecha no puede ser anterior a hoy.',
                                ]),

                            // Sin valor elegido: "Sin servicio" para todas las rutas
                            // por descuido bloqueaba toda la venta del día.
                            Select::make('has_service')
                                ->label('¿Hay servicio?')
                                ->options([
                                    '1' => 'Con servicio',
                                    '0' => 'Sin servicio',
                                ])
                                ->placeholder('Elegí')
                                ->required()
                                ->live()
                                ->validationMessages([
                                    'required' => 'Elegí si hay servicio.',
                                ]),

                            // Bloquear o habilitar un solo sentido (por ejemplo, la
                            // ida) sin tocar el resto de las rutas ese día.
                            Select::make('route_ids')
                                ->label('Rutas')
                                ->multiple()
                                ->options(fn (): array => self::exceptionRouteOptions())
                                ->placeholder('Todas las rutas')
                                ->live()
                                ->helperText(fn (Get $get): ?string => self::allRoutesWarning($get('has_service'), $get('route_ids')))
                                // A cada ruta la alcanza como máximo una excepción por fecha.
                                ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $message = self::repeatedRoutesMessage($attribute, $value, $get('data.service_exceptions', isAbsolute: true) ?? []);

                                    if ($message !== null) {
                                        $fail($message);
                                    }
                                })
                                ->validationMessages([
                                    'in' => 'Elegí rutas de la lista.',
                                ]),

                            TextInput::make('reason')
                                ->label('Motivo')
                                ->placeholder('Ej.: Navidad')
                                ->maxLength(100)
                                ->validationMessages([
                                    'max' => 'El motivo no puede tener más de :max caracteres.',
                                ]),
                        ]),
                ]),
        ];
    }

    /**
     * Excepciones del formulario con la misma fecha que la del campo validado
     * (`data.service_exceptions.{clave}.campo`), incluida ella. Sin fecha,
     * ninguna.
     *
     * @param  array<string, mixed>  $exceptions
     * @return array<string, array<string, mixed>>
     */
    protected static function exceptionsOnSameDate(string $attribute, array $exceptions): array
    {
        $key = explode('.', $attribute)[2] ?? null;
        $date = $exceptions[$key]['date'] ?? null;

        if (blank($date)) {
            return [];
        }

        $day = Carbon::parse($date)->format('Y-m-d');

        return array_filter($exceptions, fn (mixed $exception): bool => is_array($exception)
            && filled($exception['date'] ?? null)
            && Carbon::parse($exception['date'])->format('Y-m-d') === $day);
    }

    /**
     * "Orán - Salta ya está en otra excepción del 22/12/2026." si alguna de
     * las rutas elegidas figura en otra excepción de la misma fecha, o null.
     *
     * @param  array<string, mixed>  $exceptions
     */
    protected static function repeatedRoutesMessage(string $attribute, mixed $routeIds, array $exceptions): ?string
    {
        $key = explode('.', $attribute)[2] ?? null;
        $others = self::exceptionsOnSameDate($attribute, $exceptions);
        unset($others[$key]);

        $repeated = array_values(array_intersect(
            array_map('intval', (array) $routeIds),
            collect($others)->flatMap(fn (array $exception): array => array_map('intval', (array) ($exception['route_ids'] ?? [])))->all(),
        ));

        if ($repeated === []) {
            return null;
        }

        $routes = self::exceptionRouteOptions();
        $names = collect(array_unique($repeated))
            ->map(fn (int $routeId): string => $routes[$routeId] ?? "Ruta {$routeId}")
            ->join(', ', ' y ');

        return sprintf(
            '%s %s en otra excepción del %s.',
            $names,
            count(array_unique($repeated)) > 1 ? 'ya están' : 'ya está',
            Carbon::parse($exceptions[$key]['date'])->format('d/m/Y'),
        );
    }

    /**
     * Aviso cuando una excepción no tiene rutas elegidas: alcanza a todas,
     * incluidas las que no tienen días (como un refuerzo).
     */
    protected static function allRoutesWarning(mixed $hasService, mixed $routeIds): ?string
    {
        if (filled($routeIds)) {
            return null;
        }

        return match ((string) $hasService) {
            '0' => 'Se bloquean todas las rutas ese día.',
            '1' => 'Se habilitan todas las rutas ese día, también las que no tienen días.',
            default => null,
        };
    }

    /**
     * Qué fechas sale la ruta según lo que está en pantalla, sin guardar.
     * Con días: las próximas salidas, ya con las excepciones aplicadas. Sin
     * días: las fechas que habilita una excepción, o que no sale nunca.
     *
     * @param  array<array-key, mixed>  $exceptions
     */
    protected static function routeServiceHelper(int $routeId, mixed $weekdays, array $exceptions): string
    {
        $today = today()->format('Y-m-d');
        $exceptionsByDate = self::routeExceptionsByDate($routeId, $exceptions);

        if (blank($weekdays)) {
            $dates = collect($exceptionsByDate)
                ->filter(fn (bool $hasService, string $date): bool => $hasService && $date >= $today)
                ->keys()
                ->sort()
                ->map(fn (string $date): string => Carbon::parse($date)->format('d/m'))
                ->values();

            return $dates->isEmpty()
                ? 'Sin días ni excepciones con servicio: no sale.'
                : 'Sale solo por excepción: '.$dates->join(', ', ' y ').'.';
        }

        $weekdays = array_map('intval', (array) $weekdays);
        $upcoming = [];

        // Un año alcanza para encontrar las próximas salidas de cualquier combinación de días.
        for ($date = today(); count($upcoming) < self::UPCOMING_DEPARTURES && $date->lte(today()->addYear()); $date = $date->addDay()) {
            $hasService = $exceptionsByDate[$date->format('Y-m-d')] ?? in_array($date->dayOfWeekIso, $weekdays, true);

            if ($hasService) {
                $upcoming[] = self::WEEKDAY_SHORT_NAMES[$date->dayOfWeekIso].' '.$date->format('d/m');
            }
        }

        return $upcoming === []
            ? 'Las excepciones bloquean todas sus salidas del próximo año.'
            : 'Próximas salidas: '.collect($upcoming)->join(', ', ' y ').'.';
    }

    /**
     * Excepciones completas que alcanzan a la ruta, por fecha: true si
     * habilitan el día y false si lo bloquean.
     *
     * @param  array<array-key, mixed>  $exceptions
     * @return array<string, bool>
     */
    protected static function routeExceptionsByDate(int $routeId, array $exceptions): array
    {
        return collect($exceptions)
            ->filter(fn (mixed $exception): bool => is_array($exception)
                && filled($exception['date'] ?? null)
                && in_array((string) ($exception['has_service'] ?? ''), ['0', '1'], true)
                && (blank($exception['route_ids'] ?? null) || in_array((string) $routeId, array_map('strval', (array) $exception['route_ids']), true)))
            ->mapWithKeys(fn (array $exception): array => [(string) $exception['date'] => (string) $exception['has_service'] === '1'])
            ->all();
    }

    /**
     * Rutas que se pueden elegir en una excepción y que se listan en los días
     * por ruta: las no eliminadas, por nombre, con las inactivas marcadas. Se
     * consulta una vez por pedido: los resúmenes de cada excepción la usan.
     *
     * @return array<int, string>
     */
    protected static function exceptionRouteOptions(): array
    {
        return once(fn (): array => Route::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->mapWithKeys(fn (Route $route): array => [
                $route->id => $route->is_active ? $route->name : "{$route->name} (inactiva)",
            ])
            ->all());
    }

    /**
     * Un campo de días por ruta, para todas las rutas listadas. La clave
     * lleva un prefijo para que el estado no se confunda con una lista.
     *
     * @return array<Component>
     */
    protected static function routeWeekdaysFields(): array
    {
        $routes = self::exceptionRouteOptions();

        if ($routes === []) {
            return [
                Text::make('Todavía no hay rutas.')
                    ->columnSpanFull(),
            ];
        }

        $fields = [];

        foreach ($routes as $routeId => $label) {
            // Botones cortos en una fila: con casillas, en el celular cada
            // ruta ocupaba siete renglones.
            $fields[] = ToggleButtons::make(self::routeWeekdaysKey($routeId))
                ->label($label)
                ->options(self::WEEKDAY_SHORT_OPTIONS)
                ->multiple()
                ->grouped()
                // Botones de igual ancho que entran en una fila en el celular.
                ->extraAttributes(['class' => 'w-full max-w-sm [&_.fi-btn]:flex-1 [&_.fi-btn]:px-0'])
                ->live()
                ->helperText(fn (Get $get, mixed $state): string => self::routeServiceHelper($routeId, $state, $get('data.service_exceptions', isAbsolute: true) ?? []));
        }

        return $fields;
    }

    /**
     * Días de cada ruta listada para el formulario: los guardados o, si la
     * ruta nunca se configuró, los días por defecto.
     *
     * @return array<string, list<string>>
     */
    protected static function routeWeekdaysFormData(): array
    {
        $saved = Setting::routeWeekdays();
        $defaults = Setting::serviceWeekdays();
        $data = [];

        foreach (array_keys(self::exceptionRouteOptions()) as $routeId) {
            $data[self::routeWeekdaysKey($routeId, prefixed: false)] = array_map('strval', $saved[$routeId] ?? $defaults);
        }

        return $data;
    }

    protected static function routeWeekdaysKey(int $routeId, bool $prefixed = true): string
    {
        return ($prefixed ? 'route_weekdays.' : '')."route_{$routeId}";
    }

    /**
     * "Lun 21/12/2026 · Con servicio · Salta - Oran y Oran - Salta (Refuerzo) · Fiestas":
     * el tipo y el motivo se omiten mientras estén vacíos.
     *
     * @param  array<string, mixed>  $state
     */
    protected static function exceptionSummary(array $state): string
    {
        if (blank($state['date'] ?? null)) {
            return 'Nueva excepción';
        }

        $date = Carbon::parse($state['date']);
        $routes = self::exceptionRouteOptions();
        $routeNames = collect($state['route_ids'] ?? [])
            ->map(fn (mixed $routeId): ?string => $routes[(int) $routeId] ?? null)
            ->filter()
            ->join(', ', ' y ');

        return collect([
            self::WEEKDAY_SHORT_NAMES[$date->dayOfWeekIso].' '.$date->format('d/m/Y'),
            match ((string) ($state['has_service'] ?? '')) {
                '1' => 'Con servicio',
                '0' => 'Sin servicio',
                default => null,
            },
            $routeNames !== '' ? $routeNames : 'Todas las rutas',
            filled($state['reason'] ?? null) ? trim((string) $state['reason']) : null,
        ])->filter()->implode(' · ');
    }

    /**
     * @return array<Component>
     */
    protected function securityComponents(): array
    {
        return [
            Section::make('Confirmación de contraseña')
                ->description('Se pide la contraseña de quien hace la acción. Si no coincide, la acción no se ejecuta.')
                ->columnSpanFull()
                ->schema([
                    Toggle::make('require_password_ticket_delete')
                        ->label('Al borrar boletos')
                        ->default(false),

                    Toggle::make('require_password_ticket_reschedule')
                        ->label('Al reprogramar boletos')
                        ->default(false),

                    Toggle::make('require_password_ticket_edit')
                        ->label('Al editar boletos')
                        ->default(false),
                ]),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function clientComponents(): array
    {
        return [
            Section::make('Panel de clientes')
                ->columnSpanFull()
                ->schema([
                    Toggle::make('panel_clientes_activo')
                        ->label('Panel de clientes activo')
                        ->helperText('Desactivado, los pasajeros no pueden entrar a ver sus boletos ni elegir la fecha de un boleto sin fecha.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Activado, el ingreso del panel de administración muestra el acceso para pasajeros y el logo del link del boleto lleva al ingreso de clientes.')
                        ->default(false)
                        ->live(),

                    TextInput::make('client_advance_notice_hours')
                        ->label('Anticipación mínima para elegir fecha')
                        ->helperText('Los pasajeros solo pueden elegir horarios que salgan con al menos estas horas de anticipación. 0 = sin mínimo.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Cuenta desde la salida del origen del servicio. Solo afecta al panel de clientes y es el número que dice el aviso del PDF de los boletos sin fecha.')
                        ->visible(fn (Get $get): bool => (bool) $get('panel_clientes_activo'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(Setting::CLIENT_ADVANCE_NOTICE_HOURS_MAX)
                        ->required()
                        ->default(Setting::CLIENT_ADVANCE_NOTICE_HOURS_DEFAULT)
                        ->suffix('horas')
                        ->validationMessages([
                            'required' => 'Ingresá la cantidad de horas.',
                            'numeric' => 'La cantidad de horas tiene que ser un número.',
                            'integer' => 'La cantidad de horas tiene que ser un número entero.',
                            'min' => 'La cantidad de horas no puede ser negativa.',
                            'max' => 'La cantidad de horas no puede ser mayor a :max.',
                        ]),
                ]),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function appearanceComponents(): array
    {
        return [
            Section::make('Color de la empresa')
                ->columnSpanFull()
                ->schema([
                    ColorPicker::make('primary_color')
                        ->label('Color principal')
                        ->hex()
                        ->live()
                        ->required()
                        ->regex('/^#[0-9a-fA-F]{6}$/')
                        ->default(Setting::PRIMARY_COLOR_DEFAULT)
                        ->helperText('Se aplica en todo el sistema, el link del boleto y los PDF.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Botones y links usan este color exacto; los tonos más claros y más oscuros se generan solos. Sobre un color claro, el texto pasa a oscuro para que se lea.')
                        ->validationMessages([
                            'required' => 'Elegí el color principal.',
                            'regex' => self::PRIMARY_COLOR_INVALID_MESSAGE,
                        ]),

                    // Vista previa con el color elegido (sin guardar): el
                    // sitio sigue con el color guardado hasta "Guardar cambios".
                    View::make('filament.settings.palette-preview')
                        ->viewData(function (Get $get): array {
                            $color = (string) $get('primary_color');
                            $isValid = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1;

                            return [
                                'palette' => $isValid ? BrandPalette::fromHexAsHex($color) : [],
                                'textColor' => $isValid ? BrandPalette::textColorOn($color) : null,
                            ];
                        }),
                ]),
        ];
    }

    /**
     * Cantidad de campos de la pestaña que tienen error de validación.
     */
    protected function countTabErrors(string $tab): int
    {
        return count(array_filter(
            $this->getErrorBag()->keys(),
            fn (string $key): bool => $this->fieldBelongsToTab($key, $tab),
        ));
    }

    /**
     * Pestañas que tienen al menos uno de los campos con error, en orden.
     *
     * @param  list<string>  $errorKeys
     * @return list<string>
     */
    protected function tabsWithErrors(array $errorKeys): array
    {
        return array_values(array_filter(
            array_keys(self::TAB_FIELDS),
            fn (string $tab): bool => collect($errorKeys)->contains(fn (string $key): bool => $this->fieldBelongsToTab($key, $tab)),
        ));
    }

    protected function fieldBelongsToTab(string $errorKey, string $tab): bool
    {
        foreach (self::TAB_FIELDS[$tab] as $field) {
            if ($errorKey === "data.{$field}" || str_starts_with($errorKey, "data.{$field}.")) {
                return true;
            }
        }

        return false;
    }

    /**
     * El guardado es todo o nada: si falla, se avisa que no se guardó ningún
     * cambio y en qué pestañas están los errores (Filament abre solo la del
     * primero, las demás muestran el badge).
     */
    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        $tabs = $this->tabsWithErrors(array_keys($exception->errors()));

        Notification::make()
            ->title('No se guardaron los cambios')
            ->body($tabs === []
                ? 'Revisá los campos marcados.'
                : 'Revisá los campos marcados en '.collect($tabs)->join(', ', ' y ').'.')
            ->danger()
            ->send();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment('left')
                    ->fullWidth(false),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Guardar cambios')
                ->color('primary')
                ->icon('heroicon-m-check')
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // Sin el permiso de calendario las excepciones no se reescriben: no se
        // limpia ninguna vencida y la notificación no debe decir que se quitaron.
        $canManageCalendar = $this->canManageCalendar();
        $today = today()->format('Y-m-d');
        $expiredExceptionsCount = $canManageCalendar ? count(array_filter(
            Setting::serviceExceptions(),
            fn (array $exception): bool => $exception['date'] < $today,
        )) : 0;

        // Sin el permiso, la pestaña está oculta: la confirmación de contraseña
        // queda como estaba aunque el pedido la traiga.
        if ($this->canManageSecurity()) {
            foreach ([
                Setting::REQUIRE_PASSWORD_TICKET_DELETE => 'require_password_ticket_delete',
                Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE => 'require_password_ticket_reschedule',
                Setting::REQUIRE_PASSWORD_TICKET_EDIT => 'require_password_ticket_edit',
            ] as $key => $field) {
                if (array_key_exists($field, $data)) {
                    Setting::set($key, $data[$field] ? '1' : '0');
                }
            }
        }

        Setting::set(
            Setting::VENTA_LIMITE_HORAS,
            (string) max(0, (int) ($data['venta_limite_horas'] ?? Setting::VENTA_LIMITE_HORAS_DEFAULT)),
        );

        // Sin el permiso, la sección está oculta: el límite queda como estaba
        // aunque el pedido lo traiga.
        if ($this->canManagePassengerLimit() && array_key_exists('limite_pasajeros_venta', $data)) {
            Setting::set(
                Setting::LIMITE_PASAJEROS_VENTA,
                (string) (int) $data['limite_pasajeros_venta'],
            );
        }

        Setting::set(
            Setting::PERMITIR_ACOMPANANTES,
            ($data['permitir_acompanantes'] ?? true) ? '1' : '0',
        );

        // Sin el permiso, la sección está oculta: la emisión queda como estaba
        // aunque el pedido la traiga (o no la traiga, que antes la reactivaba).
        if ($this->canManageTicketEmission() && array_key_exists('descarga_automatica_pdf', $data)) {
            Setting::set(
                Setting::DESCARGA_AUTOMATICA_PDF,
                $data['descarga_automatica_pdf'] ? '1' : '0',
            );
        }

        // Oculto (descarga automática activada o sin el permiso), el campo no
        // llega en el estado: se conserva el mensaje guardado. Vacío = texto por defecto.
        if ($this->canManageTicketEmission() && array_key_exists('whatsapp_mensaje', $data)) {
            Setting::set(
                Setting::WHATSAPP_MENSAJE,
                filled($data['whatsapp_mensaje']) ? trim($data['whatsapp_mensaje']) : null,
            );
        }

        $contactLines = collect($data['contact_lines'] ?? [])
            ->map(fn (array $line): array => [
                'name' => filled($line['name'] ?? null) ? trim((string) $line['name']) : null,
                'phone' => trim((string) ($line['phone'] ?? '')),
            ])
            ->filter(fn (array $line): bool => $line['phone'] !== '')
            ->take(Setting::CONTACT_LINES_MAX)
            ->values()
            ->all();
        Setting::set(Setting::CONTACT_LINES, json_encode($contactLines));

        // Sin el permiso, la pestaña está oculta: el calendario queda como
        // estaba aunque el pedido lo traiga.
        // Se guardan los días de todas las rutas listadas: las eliminadas no
        // se listan y desaparecen. Los días por defecto no se tocan.
        if ($canManageCalendar && array_key_exists('route_weekdays', $data)) {
            $routeWeekdays = [];

            foreach (array_keys(self::exceptionRouteOptions()) as $routeId) {
                $routeWeekdays[] = [
                    'route_id' => $routeId,
                    'weekdays' => Setting::normalizeWeekdays(
                        $data['route_weekdays'][self::routeWeekdaysKey($routeId, prefixed: false)] ?? [],
                    ),
                ];
            }

            Setting::set(Setting::ROUTE_WEEKDAYS, json_encode($routeWeekdays));
        }

        if ($canManageCalendar && array_key_exists('service_exceptions', $data)) {
            $exceptions = collect($data['service_exceptions'] ?? [])
                ->filter(fn (array $exception): bool => filled($exception['date'] ?? null))
                ->map(fn (array $exception): array => [
                    'date' => Carbon::parse($exception['date'])->format('Y-m-d'),
                    'has_service' => (bool) (int) ($exception['has_service'] ?? 0),
                    'reason' => filled($exception['reason'] ?? null) ? trim($exception['reason']) : null,
                    'route_ids' => array_values(array_intersect(
                        Setting::normalizeRouteIds($exception['route_ids'] ?? []),
                        array_keys(self::exceptionRouteOptions()),
                    )),
                ])
                ->sortBy('date')
                ->values()
                ->all();
            Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode($exceptions));
        }

        // Sin el permiso, la pestaña está oculta: el color queda como estaba
        // aunque el pedido lo traiga.
        if ($this->canManageAppearance() && array_key_exists('primary_color', $data)) {
            Setting::set(Setting::PRIMARY_COLOR, strtolower((string) $data['primary_color']));
        }

        // Sin el permiso, la pestaña está oculta: el parámetro queda como
        // estaba aunque el pedido lo traiga.
        if ($this->canManageClientPanel() && array_key_exists('panel_clientes_activo', $data)) {
            Setting::set(
                Setting::PANEL_CLIENTES_ACTIVO,
                $data['panel_clientes_activo'] ? '1' : '0',
            );
        }

        // Oculto (panel apagado en el formulario) no llega en el estado: el
        // valor guardado se conserva. Mismo permiso que la pestaña.
        if ($this->canManageClientPanel() && array_key_exists('client_advance_notice_hours', $data)) {
            Setting::set(
                Setting::CLIENT_ADVANCE_NOTICE_HOURS,
                (string) max(0, (int) $data['client_advance_notice_hours']),
            );
        }

        // Sin el permiso, la sección está oculta: el parámetro queda como
        // estaba aunque el pedido lo traiga.
        if ($this->canManageSaleSelectors() && array_key_exists('selectores_detallados', $data)) {
            Setting::set(
                Setting::SELECTORES_DETALLADOS,
                $data['selectores_detallados'] ? '1' : '0',
            );
        }

        if ($this->canManageSaleObservations() && array_key_exists('observaciones_activas', $data)) {
            Setting::set(
                Setting::OBSERVACIONES_VENTA,
                $data['observaciones_activas'] ? '1' : '0',
            );
        }

        // Sin el permiso, la sección está oculta: el precio fijo queda como
        // estaba aunque el pedido lo traiga. Con el interruptor apagado los
        // montos están ocultos, no llegan en el estado y se conservan.
        if ($this->canManageFixedPrice() && array_key_exists('precio_fijo_activo', $data)) {
            Setting::set(
                Setting::PRECIO_FIJO_ACTIVO,
                $data['precio_fijo_activo'] ? '1' : '0',
            );

            // Los períodos pasados no se depuran: la edición del menor de un
            // boleto ya vendido usa el seguro del período de su venta.
            if ($data['precio_fijo_activo'] && array_key_exists('precio_fijo_periodos', $data)) {
                Setting::set(Setting::PRECIO_FIJO_PERIODOS, json_encode(self::normalizedPeriods($data['precio_fijo_periodos'] ?? [])));
            }
        }

        $body = 'Los cambios se aplicaron correctamente.';

        if ($expiredExceptionsCount === 1) {
            $body .= ' Se quitó 1 excepción de una fecha que ya pasó.';
        } elseif ($expiredExceptionsCount > 1) {
            $body .= " Se quitaron {$expiredExceptionsCount} excepciones de fechas que ya pasaron.";
        }

        Notification::make()
            ->title('Configuración guardada')
            ->body($body)
            ->success()
            ->send();

        // Recargar el formulario con lo persistido (normalizado).
        $this->form->fill($this->getFormData());
    }
}
