<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración simple clave/valor del sistema (sin dependencias externas).
 *
 * Uso:
 *   Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE)
 *   Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1')
 *
 * La caché vive por request (array estático) para evitar queries repetidas
 * dentro de la misma request; set() y flushCache() la limpian al escribir.
 */
class Setting extends Model
{
    /**
     * Pedir la contraseña del admin logueado antes de borrar un boleto
     * (DeleteAction / ForceDeleteAction en la vista del boleto).
     */
    public const REQUIRE_PASSWORD_TICKET_DELETE = 'tickets.require_password_delete';

    /**
     * Pedir la contraseña del admin logueado antes de confirmar una
     * reprogramación de boleto.
     */
    public const REQUIRE_PASSWORD_TICKET_RESCHEDULE = 'tickets.require_password_reschedule';

    /**
     * Pedir la contraseña del admin logueado antes de guardar una edición
     * de datos de boleto (permiso tickets.edit).
     */
    public const REQUIRE_PASSWORD_TICKET_EDIT = 'tickets.require_password_edit';

    /**
     * Horas de gracia para vender un boleto cuyo colectivo YA SALIÓ.
     * Pasado ese plazo sólo puede vender quien tenga el permiso
     * `tickets.vender_pasado_limite`. 0 = sin límite.
     */
    public const VENTA_LIMITE_HORAS = 'tickets.venta_limite_horas';

    public const VENTA_LIMITE_HORAS_DEFAULT = 5;

    /**
     * Permitir vender boletos con acompañante (menor y/o mascota). Es un
     * parámetro visual: si está desactivado, el paso Pasajeros no muestra
     * los switches "¿Viaja con un menor?" / "¿Viaja con mascotas?".
     */
    public const PERMITIR_ACOMPANANTES = 'tickets.permitir_acompanantes';

    /**
     * Emisión de boletos al finalizar la venta. Activado (default): la venta
     * descarga el PDF automáticamente como siempre. Desactivado: NO hay
     * auto-descarga; la venta abre/presenta la página de previsualización del
     * PDF con link compartible (botón WhatsApp y descarga).
     */
    public const DESCARGA_AUTOMATICA_PDF = 'tickets.descarga_automatica_pdf';

    /**
     * Texto del mensaje de WhatsApp al compartir el link del boleto.
     * Placeholders disponibles: {link} (y cae bien el nombre de la venta).
     */
    public const WHATSAPP_MENSAJE = 'tickets.whatsapp_mensaje';

    public const WHATSAPP_MENSAJE_DEFAULT = 'Podés acceder a tu(s) boleto(s) desde aquí: {link}';

    /**
     * Días de la semana por defecto (JSON con enteros ISO 1 = lunes … 7 =
     * domingo): los usan las rutas sin días configurados. Ya no se editan
     * desde Parámetros; quedan los últimos guardados como días generales.
     */
    public const SERVICE_WEEKDAYS = 'service_days.weekdays';

    /** @var list<int> */
    public const SERVICE_WEEKDAYS_DEFAULT = [1, 2, 3, 4, 5, 6];

    /**
     * Días de la semana con servicio de cada ruta (JSON con una lista de
     * {route_id: int, weekdays: list<int>}). Una ruta que no figura usa los
     * días por defecto; una con `weekdays` vacío solo sale en las fechas que
     * habilita una excepción.
     */
    public const ROUTE_WEEKDAYS = 'service_days.route_weekdays';

    /**
     * Excepciones por fecha a los días de servicio (JSON con una lista de
     * {date: Y-m-d, has_service: bool, reason: ?string}).
     */
    public const SERVICE_EXCEPTIONS = 'service_days.exceptions';

    /** @var list<array{date: string, has_service: bool, reason: ?string, route_ids: list<int>}> */
    public const SERVICE_EXCEPTIONS_DEFAULT = [
        ['date' => '2026-09-13', 'has_service' => true, 'reason' => null, 'route_ids' => []],
    ];

    /**
     * Líneas de contacto que se muestran en el PDF del boleto (JSON con una
     * lista de {name: ?string, phone: string}).
     */
    public const CONTACT_LINES = 'tickets.contact_lines';

    /**
     * Cantidad máxima de líneas de contacto. Es el único lugar que la define:
     * la página de parámetros y la lectura la respetan.
     */
    public const CONTACT_LINES_MAX = 3;

    /**
     * Panel de clientes (/clientes) disponible. Desactivado (default): el
     * panel y sus rutas responden 404, el login de administración no muestra
     * el aviso para pasajeros y el logo del boleto público va al inicio.
     */
    public const PANEL_CLIENTES_ACTIVO = 'clients.panel_activo';

    /**
     * Horas de anticipación mínima con las que un cliente puede elegir el
     * horario de un boleto sin fecha desde su panel. También es el número
     * que dice el aviso del PDF de un boleto sin fecha. 0 = sin mínimo.
     */
    public const CLIENT_ADVANCE_NOTICE_HOURS = 'clients.anticipacion_horas';

    public const CLIENT_ADVANCE_NOTICE_HOURS_DEFAULT = 24;

    public const CLIENT_ADVANCE_NOTICE_HOURS_MAX = 720;

    /**
     * Estilo de los selectores Origen y Destino de la venta. Apagado
     * (default): selects nativos con lista plana. Prendido: select con
     * buscador, paradas numeradas y destinos agrupados por sentido.
     */
    public const SELECTORES_DETALLADOS = 'sales.selectores_detallados';

    /**
     * Observaciones internas de la venta. Apagado (default): no se cargan ni
     * se muestran en ninguna pantalla ni archivo; las guardadas se conservan.
     */
    public const OBSERVACIONES_VENTA = 'sales.observaciones';

    /**
     * Precio fijo de los boletos. Apagado (default): el vendedor carga el
     * precio a mano. Prendido: el precio sale del período de precio vigente
     * (ver App\Support\FixedTicketPrice) y nadie lo puede editar.
     */
    public const PRECIO_FIJO_ACTIVO = 'sales.precio_fijo_activo';

    /**
     * Períodos de precio del boleto (JSON con una lista de
     * {desde: Y-m-d, boleto: int, seguro: int}, en pesos enteros por tramo).
     * Rige el período más reciente cuyo "desde" es la fecha de venta o anterior.
     */
    public const PRECIO_FIJO_PERIODOS = 'sales.precio_fijo_periodos';

    /**
     * Máximo de pasajeros por venta. Sin configurar, 4 (el límite histórico
     * que estaba fijo en el selector "Cantidad de pasajeros").
     */
    public const LIMITE_PASAJEROS_VENTA = 'sales.limite_pasajeros';

    public const LIMITE_PASAJEROS_VENTA_DEFAULT = 4;

    public const LIMITE_PASAJEROS_VENTA_MAX = 8;

    /**
     * Color principal de la empresa (hex `#RRGGBB`). De él sale la paleta
     * `primary` de los paneles, la página pública del boleto y los PDFs
     * (ver App\Support\BrandPalette).
     */
    public const PRIMARY_COLOR = 'appearance.primary_color';

    /** Fucsia histórico del sistema: sin configurar, todo se ve como antes. */
    public const PRIMARY_COLOR_DEFAULT = '#c026d3';

    protected $fillable = ['key', 'value'];

    /**
     * Valor crudo cacheado de una clave (null = la clave no existe en la tabla).
     */
    private static function raw(string $key): ?string
    {
        if (! array_key_exists($key, static::$cache)) {
            $value = static::query()->where('key', $key)->value('value');

            static::$cache[$key] = $value === null ? null : (string) $value;
        }

        return static::$cache[$key];
    }

    /**
     * Valor booleano de una clave ('1'/'true' son true; clave inexistente →
     * devuelve el default).
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $value = static::raw($key);

        if ($value === null) {
            return $default;
        }

        return in_array($value, ['1', 'true'], true);
    }

    /**
     * Valor entero de una clave (clave inexistente o no numérica → default).
     */
    public static function getInt(string $key, int $default = 0): int
    {
        $value = static::raw($key);

        return ($value === null || ! is_numeric($value)) ? $default : (int) $value;
    }

    /**
     * Horas configuradas para vender después de la salida del colectivo.
     * Nunca negativas; 0 significa "sin límite".
     */
    public static function ventaLimiteHoras(): int
    {
        return max(0, self::getInt(self::VENTA_LIMITE_HORAS, self::VENTA_LIMITE_HORAS_DEFAULT));
    }

    /**
     * Máximo de pasajeros por venta, acotado a [1, 8]: un valor cargado a
     * mano en la base no puede dejar la venta sin opciones ni habilitar
     * ventas más grandes que el tope.
     */
    public static function limitePasajerosVenta(): int
    {
        return min(
            self::LIMITE_PASAJEROS_VENTA_MAX,
            max(1, self::getInt(self::LIMITE_PASAJEROS_VENTA, self::LIMITE_PASAJEROS_VENTA_DEFAULT)),
        );
    }

    /**
     * ¿Se puede vender con acompañante (menor/mascota)? Activado por defecto
     * para conservar el comportamiento actual cuando la clave no existe.
     */
    public static function permiteAcompanantes(): bool
    {
        return self::getBool(self::PERMITIR_ACOMPANANTES, true);
    }

    /**
     * ¿La venta descarga el PDF automáticamente al finalizar? Activado por
     * defecto: si la clave no existe, sigue el comportamiento histórico.
     * Desactivado = emisión por link (preview compartible, sin auto-descarga).
     */
    public static function descargaAutomaticaPdf(): bool
    {
        return self::getBool(self::DESCARGA_AUTOMATICA_PDF, true);
    }

    /**
     * Horas de anticipación mínima para que un cliente elija fecha. Un valor
     * guardado que no es un entero entre 0 y el máximo (datos corruptos)
     * vuelve al valor por defecto.
     */
    public static function clientAdvanceNoticeHours(): int
    {
        $value = self::raw(self::CLIENT_ADVANCE_NOTICE_HOURS);

        if ($value === null || ! ctype_digit(trim($value))) {
            return self::CLIENT_ADVANCE_NOTICE_HOURS_DEFAULT;
        }

        $hours = (int) $value;

        return $hours <= self::CLIENT_ADVANCE_NOTICE_HOURS_MAX
            ? $hours
            : self::CLIENT_ADVANCE_NOTICE_HOURS_DEFAULT;
    }

    /**
     * ¿El panel de clientes está disponible? Desactivado por defecto: mientras
     * nadie lo active, /clientes no existe para el público.
     */
    public static function panelClientesActivo(): bool
    {
        return self::getBool(self::PANEL_CLIENTES_ACTIVO, false);
    }

    /**
     * ¿La venta muestra los selectores de origen y destino detallados?
     * Apagado por defecto: sin configurar, se ven los selects simples.
     */
    public static function selectoresDetallados(): bool
    {
        return self::getBool(self::SELECTORES_DETALLADOS, false);
    }

    /**
     * ¿Está activa la observación interna de la venta y de los boletos?
     * Apagada por defecto.
     */
    public static function observacionesActivas(): bool
    {
        return self::getBool(self::OBSERVACIONES_VENTA, false);
    }

    /**
     * ¿El precio de los boletos se calcula por parámetro? Apagado por defecto.
     */
    public static function precioFijoActivo(): bool
    {
        return self::getBool(self::PRECIO_FIJO_ACTIVO, false);
    }

    /**
     * Períodos de precio guardados, ordenados por "desde". Sin configurar,
     * lista vacía. Se descartan las filas sin fecha válida o con montos que
     * no sean números enteros no negativos.
     *
     * `clases` es opcional (los períodos guardados antes de las clases no la
     * tienen): precio completo por id de clase de asiento. Se descartan los
     * ids que ya no están en el catálogo y los montos que no sean enteros
     * de al menos 1, así que una clase sin precio válido queda sin precio.
     *
     * @return list<array{desde: string, boleto: int, seguro: int, clases: array<int, int>}>
     */
    public static function precioFijoPeriodos(): array
    {
        $periods = [];
        $catalogIds = null;

        foreach (self::decodeJson(self::PRECIO_FIJO_PERIODOS) ?? [] as $period) {
            if (! is_array($period)) {
                continue;
            }

            $from = $period['desde'] ?? null;
            $base = $period['boleto'] ?? null;
            $insurance = $period['seguro'] ?? null;

            if (! is_string($from) || ! self::isValidDate($from) || ! self::isAmount($base) || ! self::isAmount($insurance)) {
                continue;
            }

            $classes = [];

            if (is_array($period['clases'] ?? null) && $period['clases'] !== []) {
                // Una sola consulta por lectura, y solo si algún período tiene clases.
                $catalogIds ??= SeatClass::query()->pluck('id')->flip()->all();

                foreach ($period['clases'] as $classId => $price) {
                    if (is_numeric($classId) && isset($catalogIds[(int) $classId]) && self::isAmount($price) && (int) $price >= 1) {
                        $classes[(int) $classId] = (int) $price;
                    }
                }

                ksort($classes);
            }

            $periods[] = ['desde' => $from, 'boleto' => (int) $base, 'seguro' => (int) $insurance, 'clases' => $classes];
        }

        usort($periods, fn (array $a, array $b): int => strcmp($a['desde'], $b['desde']));

        return $periods;
    }

    /** ¿Es una fecha `Y-m-d` real (no 2026-02-30)? */
    private static function isValidDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** ¿Es un monto en pesos enteros, no negativo? */
    private static function isAmount(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 0;
    }

    /**
     * Color principal guardado, en minúsculas. Un valor que no sea `#RRGGBB`
     * (nunca guardado, o corrupto) cae al fucsia por defecto para que el
     * sitio nunca se quede sin paleta.
     */
    public static function primaryColor(): string
    {
        $value = self::raw(self::PRIMARY_COLOR);

        if ($value !== null && preg_match('/^#[0-9a-fA-F]{6}$/', trim($value)) === 1) {
            return strtolower(trim($value));
        }

        return self::PRIMARY_COLOR_DEFAULT;
    }

    /**
     * Texto del mensaje de WhatsApp al compartir el link del boleto.
     */
    public static function whatsappMensaje(): string
    {
        $value = self::raw(self::WHATSAPP_MENSAJE);

        return filled($value) ? $value : self::WHATSAPP_MENSAJE_DEFAULT;
    }

    /**
     * Líneas de contacto configuradas, en el orden cargado y como máximo
     * CONTACT_LINES_MAX. `dial` es el destino del enlace tel:: solo los
     * dígitos, con el "+" inicial si lo tiene. Sin configuración, ninguna.
     *
     * @return list<array{name: ?string, phone: string, dial: string}>
     */
    public static function contactLines(): array
    {
        $lines = [];

        foreach (self::decodeJson(self::CONTACT_LINES) ?? [] as $line) {
            $phone = is_array($line) ? trim((string) ($line['phone'] ?? '')) : '';

            if ($phone === '') {
                continue;
            }

            $name = trim((string) ($line['name'] ?? ''));

            $lines[] = [
                'name' => $name !== '' ? $name : null,
                'phone' => $phone,
                'dial' => self::dialablePhone($phone),
            ];

            if (count($lines) === self::CONTACT_LINES_MAX) {
                break;
            }
        }

        return $lines;
    }

    /**
     * Teléfono para un enlace tel:: "+54 9 (3878) 804-506" → "+5493878804506".
     */
    public static function dialablePhone(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return (str_starts_with($phone, '+') ? '+' : '').$digits;
    }

    /**
     * Número para un enlace wa.me: sólo dígitos y con código de país.
     * Con "+" se usan sus dígitos tal cual. Sin "+" se lo trata como celular
     * argentino: se quita el "0" inicial y el "15" que sigue al código de área
     * (el número queda en 10 dígitos) y se antepone "549".
     * "3878-804506" y "+54 9 (3878) 804-506" → "5493878804506".
     */
    public static function whatsappNumber(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($phone, '+')) {
            return $digits;
        }

        $digits = ltrim($digits, '0');

        if (strlen($digits) === 12) {
            foreach ([2, 3, 4] as $areaLength) {
                if (substr($digits, $areaLength, 2) === '15') {
                    $digits = substr($digits, 0, $areaLength).substr($digits, $areaLength + 2);

                    break;
                }
            }
        }

        return '549'.$digits;
    }

    /**
     * Días de la semana por defecto (ISO 1-7): los de las rutas sin días
     * configurados y los de una ruta nueva. Sin configuración guardada,
     * lunes a sábado.
     *
     * @return list<int>
     */
    public static function serviceWeekdays(): array
    {
        $decoded = self::decodeJson(self::SERVICE_WEEKDAYS);

        if ($decoded === null) {
            return self::SERVICE_WEEKDAYS_DEFAULT;
        }

        return self::normalizeWeekdays($decoded);
    }

    /**
     * Días de la semana configurados por ruta, indexados por id de ruta. Las
     * rutas que no figuran usan los días por defecto.
     *
     * @return array<int, list<int>>
     */
    public static function routeWeekdays(): array
    {
        $decoded = self::decodeJson(self::ROUTE_WEEKDAYS) ?? [];
        $routeWeekdays = [];

        foreach ($decoded as $entry) {
            $routeId = is_array($entry) && is_numeric($entry['route_id'] ?? null) ? (int) $entry['route_id'] : 0;

            if ($routeId <= 0 || ! is_array($entry['weekdays'] ?? null)) {
                continue;
            }

            $routeWeekdays[$routeId] = self::normalizeWeekdays($entry['weekdays']);
        }

        ksort($routeWeekdays);

        return $routeWeekdays;
    }

    /**
     * Días ISO válidos (1 a 7), sin repetir y ordenados.
     *
     * @return list<int>
     */
    public static function normalizeWeekdays(mixed $weekdays): array
    {
        if (! is_array($weekdays)) {
            return [];
        }

        $days = array_values(array_unique(array_filter(
            array_map(fn (mixed $day): int => is_numeric($day) ? (int) $day : 0, $weekdays),
            fn (int $day): bool => $day >= 1 && $day <= 7,
        )));
        sort($days);

        return $days;
    }

    /**
     * Excepciones por fecha a los días de servicio. Sin configuración
     * guardada, el domingo 13/09/2026 con servicio. `route_ids` vacío
     * significa que la excepción aplica a todas las rutas (las guardadas
     * antes de que existieran las rutas se leen así).
     *
     * @return list<array{date: string, has_service: bool, reason: ?string, route_ids: list<int>}>
     */
    public static function serviceExceptions(): array
    {
        $decoded = self::decodeJson(self::SERVICE_EXCEPTIONS);

        if ($decoded === null) {
            return self::SERVICE_EXCEPTIONS_DEFAULT;
        }

        $exceptions = [];

        foreach ($decoded as $exception) {
            if (! is_array($exception) || blank($exception['date'] ?? null)) {
                continue;
            }

            $exceptions[] = [
                'date' => (string) $exception['date'],
                'has_service' => (bool) ($exception['has_service'] ?? false),
                'reason' => filled($exception['reason'] ?? null) ? (string) $exception['reason'] : null,
                'route_ids' => self::normalizeRouteIds($exception['route_ids'] ?? []),
            ];
        }

        return $exceptions;
    }

    /**
     * Ids de ruta como enteros positivos, sin repetir y ordenados.
     *
     * @return list<int>
     */
    public static function normalizeRouteIds(mixed $routeIds): array
    {
        if (! is_array($routeIds)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(
            array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $routeIds),
            fn (int $id): bool => $id > 0,
        )));
        sort($ids);

        return $ids;
    }

    /**
     * Lista decodificada de una clave JSON, o null si la clave no existe o no
     * contiene una lista válida.
     *
     * @return array<int, mixed>|null
     */
    private static function decodeJson(string $key): ?array
    {
        $value = static::raw($key);

        if ($value === null) {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Guarda una clave y limpia la caché del request.
     */
    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        unset(static::$cache[$key]);
    }

    /**
     * Limpia la caché por request (útil en tests y tras escrituras externas).
     */
    public static function flushCache(): void
    {
        static::$cache = [];
    }

    /** @var array<string, string|null> */
    protected static array $cache = [];
}
