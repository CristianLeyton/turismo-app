<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Exceptions\DuplicatePassengerOnTripException;
use App\Filament\Resources\Tickets\Pages\EditTicket\EditTicketForm;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Passenger;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\Trip;
use App\Support\DuplicateTicketNotification;
use App\Support\FixedTicketPrice;
use App\Support\TripPassengerConflicts;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Edición de datos de un boleto (correción de errroes de venta).
 *
 * - Permiso: `tickets.edit` (TicketPolicy::edit + canAccess). Nadie lo trae
 *   por defecto; se otorga a un rol desde la matriz y recién ahí aparece la
 *   acción y la ruta funciona.
 * - Alcance: SOLO datos del pasajero (nombre, apellido, DNI, teléfono), el
 *   acompañante (menor/mascota) y los datos económicos del boleto (precio y
 *   método de pago). NO toca viaje, asiento, fecha ni horario: eso es
 *   reprogramación (RescheduleTicket + tickets.reschedule).
 * - Auditoría: una fila por campo cambiado en `ticket_edits` con valor
 *   viejo, valor nuevo, motivo (opcional) y usuario.
 * - Confirmación: el modal de "Guardar cambios" muestra el resumen y, si
 *   Configuración lo exige, pide la contraseña ahí mismo. Si la edición no
 *   se guarda (contraseña, baneado, sin cambios o error), el modal se cierra
 *   y se emite una notificación con el motivo.
 */
class EditTicket extends ResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = TicketResource::class;

    protected static ?string $breadcrumb = 'Editar boleto';

    protected ?string $heading = 'Editar boleto';

    protected static ?string $title = 'Editar boleto';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /**
     * Pasaje del boleto memorizado durante el pedido. Es protected para que
     * Livewire no lo persista: se vuelve a consultar en cada pedido.
     *
     * @var Collection<int, Ticket>|null
     */
    protected ?Collection $passageMemo = null;

    public static function canAccess(array $parameters = []): bool
    {
        return Auth::check() && (bool) Auth::user()?->can('tickets.edit');
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->authorizeAccess();

        $this->form->fill($this->formDataFor($this->getRecord()));
    }

    public function getTitle(): string
    {
        return 'Editar boleto';
    }

    /**
     * Estado inicial del form desde el boleto (y su pasajero / acompañante).
     *
     * @return array<string, mixed>
     */
    protected function formDataFor(Ticket $ticket): array
    {
        $passenger = $ticket->passenger;
        $child = $passenger?->children->first();

        return [
            'last_name' => $passenger?->last_name,
            'first_name' => $passenger?->first_name,
            'dni' => $passenger?->dni,
            'phone_number' => $passenger?->phone_number,
            'travels_with_child' => (bool) $child,
            'child_data' => $child ? [
                'last_name' => $child->last_name,
                'first_name' => $child->first_name,
                'dni' => $child->dni,
            ] : null,
            'travels_with_pets' => (bool) $ticket->travels_with_pets,
            'pet_data' => $ticket->travels_with_pets ? [
                'pet_names' => $ticket->pet_names,
                'pet_count' => $ticket->pet_count,
            ] : null,
            // El precio se edita por pasaje: se muestra la suma de sus boletos
            // vigentes y al guardar se reparte entre ellos.
            'price' => self::passagePrice($ticket),
            'payment_method' => $ticket->payment_method,
            'observation' => $ticket->observation,
            'edit_reason' => null,
        ];
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $schema): Schema
    {
        return EditTicketForm::configure($schema);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

    public function getFormContentComponent(): \Filament\Schemas\Components\Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->footer([
                $this->getFormActionsContentComponent(),
            ]);
    }

    public function getFormActions(): array
    {
        return [
            Action::make('save_edit')
                ->label('Guardar cambios')
                ->color('success')
                ->icon('heroicon-m-check-circle')
                ->requiresConfirmation()
                ->modalHeading('Guardar cambios del boleto')
                ->modalDescription(fn () => $this->confirmationSummary())
                ->modalSubmitActionLabel('Confirmar y guardar')
                ->form(fn (): array => $this->confirmationFormComponents())
                ->action(function (array $data, Action $action): void {
                    $this->saveFromConfirmation($data['confirm_password'] ?? null, $action);
                }),

            Action::make('cancel_edit')
                ->label('Cancelar')
                ->color('gray')
                ->url(fn () => TicketResource::getUrl('view', ['record' => $this->getRecord()->getKey()])),
        ];
    }

    /**
     * Campos del modal de confirmación: solo la contraseña, y solo cuando
     * Configuración exige proteger la edición de boletos. Se valida en el
     * propio modal (required) antes de ejecutar la acción.
     *
     * @return array<int, TextInput>
     */
    public function confirmationFormComponents(): array
    {
        if (! Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT)) {
            return [];
        }

        return [
            TextInput::make('confirm_password')
                ->label('Tu contraseña')
                ->password()
                ->revealable()
                ->required()
                ->autofocus()
                ->helperText('Confirmá tu clave para guardar los cambios.')
                ->validationMessages([
                    'required' => 'Ingresá tu contraseña para confirmar los cambios.',
                ]),
        ];
    }

    /**
     * Ejecuta el guardado desde el modal: si no se guardó nada, cierra el
     * modal (la notificación con el motivo ya quedó enviada).
     */
    public function saveFromConfirmation(?string $password = null, ?Action $action = null): void
    {
        if (! $this->save($password)) {
            $action?->cancel();
        }
    }

    public function getFormActionsContentComponent(): \Filament\Schemas\Components\Component
    {
        return Actions::make($this->getFormActions())
            ->alignment('left')
            ->fullWidth(false);
    }

    /**
     * Resumen de cambios para el modal de confirmación: lista los campos que
     * difieren entre el estado del form y el boleto actual.
     */
    protected function confirmationSummary(): string
    {
        try {
            $data = $this->form->getRawState();
        } catch (\Throwable) {
            return 'Se guardarán los cambios del formulario.';
        }

        $ticket = $this->getRecord();
        $labels = [];
        $labels['first_name'] = 'Nombre';
        $labels['last_name'] = 'Apellido';
        $labels['dni'] = 'DNI';
        $labels['phone_number'] = 'Teléfono';

        $details = [];

        // Pasajero
        foreach (['first_name', 'last_name', 'dni', 'phone_number'] as $field) {
            $old = (string) ($ticket->passenger?->{$field} ?? '');
            $new = (string) ($data[$field] ?? $old);
            if ($old !== $new) {
                $details[] = "{$labels[$field]}: \"$old\" → \"$new\"";
            }
        }

        // Menor
        $child = $ticket->passenger?->children->first();
        $childWas = (bool) $child;
        $childWill = (bool) ($data['travels_with_child'] ?? false);
        if ($childWas !== $childWill) {
            $details[] = 'Viaja con menor: '.($childWill ? 'Sí' : 'No');
        } elseif ($childWill) {
            $childNameOld = trim("{$child->last_name} {$child->first_name}");
            $childNameNew = trim(($data['child_data']['last_name'] ?? '').' '.($data['child_data']['first_name'] ?? ''));
            if ($childNameOld !== $childNameNew) {
                $details[] = "Menor: \"$childNameOld\" → \"$childNameNew\"";
            }
            $cdnOld = (string) ($child->dni ?? '');
            $cdnNew = (string) ($data['child_data']['dni'] ?? '');
            if ($cdnOld !== $cdnNew) {
                $details[] = "DNI del menor: \"$cdnOld\" → \"$cdnNew\"";
            }
        }

        // Mascota
        $petWas = (bool) $ticket->travels_with_pets;
        $petWill = (bool) ($data['travels_with_pets'] ?? false);
        if ($petWas !== $petWill) {
            $details[] = 'Viaja con mascota: '.($petWill ? 'Sí' : 'No');
        } elseif ($petWill) {
            $pnOld = (string) ($ticket->pet_names ?? '');
            $pnNew = trim((string) ($data['pet_data']['pet_names'] ?? ''));
            if ($pnOld !== $pnNew) {
                $details[] = "Mascotas: \"$pnOld\" → \"$pnNew\"";
            }
        }

        $economic = $this->passageEconomicChanges($ticket, $data);

        // Precio fijo: el seguro del menor ajusta el precio de este boleto,
        // salvo que el precio se cambie a mano en esta edición (gana el cargado).
        $adjustment = $economic['price_changed']
            ? null
            : $this->fixedPriceAdjustment($ticket, (bool) ($data['travels_with_child'] ?? false));
        if (is_array($adjustment)) {
            $suffix = $adjustment['ticket']->is($ticket) ? '' : ' del boleto '.self::legName($adjustment['ticket']).' N° '.$adjustment['ticket']->id;
            $details[] = "Precio{$suffix}: $".number_format($adjustment['old'], 0, ',', '.').' → $'.number_format($adjustment['new'], 0, ',', '.');
        }

        // Precio y método de pago del pasaje: una línea por boleto que cambia.
        foreach ($economic['tickets'] as $change) {
            $suffix = $change['ticket']->is($ticket) ? '' : ' del boleto '.self::legName($change['ticket']).' N° '.$change['ticket']->id;

            if (isset($change['price'])) {
                [$old, $new] = $change['price'];
                $details[] = "Precio{$suffix}: $".number_format($old, 0, ',', '.').' → $'.number_format($new, 0, ',', '.');
            }

            if (isset($change['payment_method'])) {
                [$old, $new] = $change['payment_method'];
                $details[] = "Método de pago{$suffix}: \"".\App\Models\PaymentMethod::label($old).'" → "'.\App\Models\PaymentMethod::label($new).'"';
            }
        }

        $obsOld = $ticket->observation;
        $obsNew = Ticket::normalizeObservation($data['observation'] ?? null);
        if (Setting::observacionesActivas() && $obsOld !== $obsNew) {
            $details[] = 'Observación: "'.($obsOld ?? '').'" → "'.($obsNew ?? '').'"';
        }

        if ($details === []) {
            return 'Sin cambios para guardar.';
        }

        return "Vas a guardar estos cambios:\n• ".implode("\n• ", $details);
    }

    /**
     * Ajuste del seguro del menor con el precio fijo prendido: un seguro por
     * tramo, sumado o restado en el propio boleto editado (cada boleto tiene
     * su precio; el otro tramo no cambia). Se compara con la marca del boleto,
     * que es la que dice si ese tramo viaja con menor. El monto depende de
     * cómo se vendió el pasaje: el seguro registrado, ninguno si fue a mano,
     * o el de la grilla si se vendió antes de registrar el modo.
     *
     * Devuelve null si no hay nada que ajustar.
     *
     * @return array{ticket: Ticket, old: float, new: float}|null
     */
    protected function fixedPriceAdjustment(Ticket $ticket, bool $childFlagNew): ?array
    {
        if (! FixedTicketPrice::isActive()) {
            return null;
        }

        $childFlagOld = (bool) $ticket->travels_with_child;

        if ($childFlagOld === $childFlagNew) {
            return null;
        }

        // Vendido a mano, el precio lo maneja una persona. Sin modo (vendido
        // antes de registrarlo), el seguro sale del período vigente cuando se
        // vendió. En un pasaje viejo sin repartir, la vuelta toma el modo y el
        // seguro de su ida.
        $source = $ticket->pricingSource();

        $delta = match ($source?->price_mode) {
            Ticket::PRICE_MODE_MANUAL => 0,
            Ticket::PRICE_MODE_FIXED => ($childFlagNew ? 1 : -1) * (int) $source->child_insurance,
            default => FixedTicketPrice::insuranceDelta(
                $childFlagOld,
                $childFlagNew,
                $ticket->sale?->created_at ?? $ticket->created_at,
            ),
        };

        if ($delta === 0) {
            return null;
        }

        $target = self::insuranceTarget($ticket, $delta);
        $old = (float) $target->price;

        return [
            'ticket' => $target,
            'old' => $old,
            'new' => max(0, $old + $delta),
        ];
    }

    /**
     * Boleto que absorbe el seguro del menor: el propio boleto editado, salvo
     * que al quitar el menor su precio no alcance para descontarlo. Pasa con
     * la vuelta de un pasaje viejo sin repartir (vuelta en $0 y el seguro
     * cobrado dentro de la ida): ahí se descuenta de la ida, porque si no el
     * precio no bajaría y el pasaje quedaría cobrando un seguro que ya no va.
     */
    private static function insuranceTarget(Ticket $ticket, int $delta): Ticket
    {
        if ((float) $ticket->price + $delta >= 0) {
            return $ticket;
        }

        $other = $ticket->passageTickets()->first(fn (Ticket $leg): bool => ! $leg->is($ticket));

        return $other !== null && (float) $other->price + $delta >= 0 ? $other : $ticket;
    }

    /**
     * Boletos vigentes del pasaje del boleto editado, para el formulario.
     * Con el precio en vivo, cada re-render pide la etiqueta, el reparto y los
     * avisos: así se consulta una sola vez por pedido.
     *
     * @return Collection<int, Ticket>
     */
    public function passage(): Collection
    {
        $record = $this->getRecord();

        return $this->passageMemo ??= $record instanceof Ticket
            ? $record->passageTickets()->values()
            : new Collection;
    }

    /** Precio del pasaje del boleto: la suma de sus boletos vigentes. */
    public static function passagePrice(Ticket $ticket): float
    {
        return (float) $ticket->passageTickets()->sum(fn (Ticket $leg): float => (float) $leg->price);
    }

    /** "de ida" o "de vuelta", para nombrar un boleto del pasaje. */
    private static function legName(Ticket $ticket): string
    {
        return $ticket->isReturnLeg() ? 'de vuelta' : 'de ida';
    }

    /**
     * Cambios de precio y método de pago que la edición aplica a cada boleto
     * vigente del pasaje. El precio cargado es el del pasaje: si cambió, se
     * reparte entre sus boletos con la regla única y el pasaje pasa a "manual".
     * Un método de pago nuevo se aplica a todos los boletos que no lo tengan.
     *
     * @param  array<string, mixed>  $data
     * @return array{price_changed: bool, tickets: list<array{ticket: Ticket, price?: array{0: float, 1: float}, payment_method?: array{0: ?string, 1: string}}>}
     */
    protected function passageEconomicChanges(Ticket $ticket, array $data): array
    {
        $passage = $ticket->passageTickets()->values();

        // Con precio fijo el precio no se edita a mano, aunque el pedido lo traiga.
        $passagePriceNew = self::isPriceLockedByFixedPrice($ticket) || ! is_numeric($data['price'] ?? null)
            ? null
            : (float) $data['price'];

        $priceChanged = $passagePriceNew !== null
            && (int) round($passagePriceNew * 100) !== (int) round(self::passagePrice($ticket) * 100);

        $legPrices = $priceChanged ? FixedTicketPrice::split($passagePriceNew, $passage->count()) : [];

        $paymentNew = filled($data['payment_method'] ?? null) ? (string) $data['payment_method'] : null;
        $paymentChosen = $paymentNew !== null && (string) $ticket->payment_method !== $paymentNew;
        $mixedMethods = $passage->map(fn (Ticket $leg): string => (string) $leg->payment_method)->unique()->count() > 1;

        // Un precio nuevo se reparte entre los tramos: si tenían métodos
        // distintos (pasajes viejos), parte del dinero cambiaría de método en
        // Ventas. Todo el pasaje queda con un solo método: el elegido o, si no
        // se tocó, el del tramo que tenía el dinero.
        $paymentTarget = match (true) {
            $paymentChosen => $paymentNew,
            $priceChanged && $mixedMethods => $passage->sortByDesc(fn (Ticket $leg): float => (float) $leg->price)->first()->payment_method,
            default => null,
        };

        $tickets = [];

        foreach ($passage as $index => $leg) {
            $change = ['ticket' => $leg];

            if ($priceChanged && (int) round((float) $leg->price * 100) !== (int) round($legPrices[$index] * 100)) {
                $change['price'] = [(float) $leg->price, $legPrices[$index]];
            }

            if (filled($paymentTarget) && (string) $leg->payment_method !== (string) $paymentTarget) {
                $change['payment_method'] = [$leg->payment_method, (string) $paymentTarget];
            }

            if (count($change) > 1) {
                $tickets[] = $change;
            }
        }

        return ['price_changed' => $priceChanged, 'tickets' => $tickets];
    }

    /**
     * ¿El precio fijo impide cambiar a mano el precio de este boleto? Sí,
     * salvo que el pasaje se haya vendido a mano (ese precio lo puso una
     * persona y lo sigue manejando una persona) o que quien edita tenga
     * `tickets.edit_fixed_price`. El formulario, el resumen y el guardado
     * consultan este mismo método, así que el servidor también descarta el
     * precio que mande quien no tiene el permiso.
     */
    public static function isPriceLockedByFixedPrice(Ticket $ticket): bool
    {
        return FixedTicketPrice::isActive()
            && ! $ticket->isPricedManually()
            && ! Auth::user()?->can('tickets.edit_fixed_price');
    }

    /**
     * ¿El precio de este boleto está destrabado solo por el permiso
     * `tickets.edit_fixed_price`? Es el caso en que el campo avisa que, si se
     * cambia, el pasaje pasa a precio manual.
     */
    public static function isFixedPriceUnlockedByPermission(Ticket $ticket): bool
    {
        return FixedTicketPrice::isActive()
            && ! $ticket->isPricedManually()
            && (bool) Auth::user()?->can('tickets.edit_fixed_price');
    }

    /**
     * Guarda la edición.
     *
     * Devuelve false cuando NO se guardó nada: en ese caso ya se envió una
     * notificación explicando el problema (y quien llama cierra el modal).
     */
    public function save(?string $password = null): bool
    {
        $this->authorizeAccess();

        try {
            return $this->performSave($password);
        } catch (ValidationException $exception) {
            // Los errores de validación se pintan en cada campo y, como el
            // modal se cierra, además se resumen en la notificación.
            foreach ($exception->errors() as $field => $messages) {
                foreach ((array) $messages as $message) {
                    $this->addError($field, (string) $message);
                }
            }

            $this->notifyProblem(
                'No se pudo guardar la edición',
                'Revisá los datos marcados en rojo. '.collect($exception->errors())->flatten()->take(3)->implode(' '),
            );

            return false;
        } catch (\Throwable $problem) {
            report($problem);

            $detail = trim((string) $problem->getMessage());

            $this->notifyProblem(
                'No se pudo guardar la edición',
                $detail !== '' ? mb_substr($detail, 0, 300) : 'Ocurrió un error inesperado al guardar los cambios.',
            );

            return false;
        }
    }

    /**
     * Guardado propiamente dicho (sin manejo de errores: eso es de save()).
     */
    protected function performSave(?string $password): bool
    {
        /** @var Ticket $ticket */
        $ticket = $this->getRecord();
        $data = $this->form->getState();

        // Protección con contraseña (opt-in vía Configuración). El campo vive
        // en el modal de confirmación; acá se revalida server-side para que un
        // llamado directo a save() no pueda saltearla.
        if (Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT)
            && ! Hash::check((string) $password, (string) (Auth::user()?->password ?? ''))) {
            $this->notifyProblem(
                'Contraseña incorrecta',
                'La contraseña no coincide con tu usuario. No se guardó ningún cambio.',
            );

            return false;
        }

        $reason = trim((string) ($data['edit_reason'] ?? '')) ?: null;
        $passenger = $ticket->passenger;
        $child = $passenger?->children->first();

        // 0. Defensa server-side: el pasajero (titular y menor) no puede ser
        // un cliente baneado (can_buy = false). Espeja la regla del form DNI.
        $dnis = collect([$data['dni'] ?? null, $data['child_data']['dni'] ?? null])
            ->filter(fn ($dni) => filled($dni))
            ->unique()
            ->values();

        if ($dnis->isNotEmpty()) {
            $banned = \App\Models\Clients::query()
                ->whereIn('dni', $dnis->all())
                ->where('can_buy', false)
                ->get();

            if ($banned->isNotEmpty()) {
                $details = $banned
                    ->map(fn ($c) => "{$c->nombre} {$c->apellido} (DNI {$c->dni})".(filled($c->comments) ? " - Motivo: {$c->comments}" : ''))
                    ->implode('; ');

                $this->notifyProblem(
                    'No se puede guardar la edición',
                    'Hay pasajeros con prohibición de compra: '.$details,
                    icon: 'heroicon-m-shield-exclamation',
                );

                return false;
            }
        }

        $changes = [];

        // ---- 1. Datos del pasajero ----
        $passengerChanges = [];
        foreach (['first_name', 'last_name', 'dni', 'phone_number'] as $field) {
            $old = (string) ($passenger?->{$field} ?? '');
            $new = (string) ($data[$field] ?? $old);
            if ($old !== $new) {
                $passengerChanges[$field] = $new;
                $changes[] = [$field, $old, $new];
            }
        }

        // ---- 2. Menor acompañante ----
        $childData = $data['child_data'] ?? [];
        $childFlagOld = (bool) $child;
        $childFlagNew = (bool) ($data['travels_with_child'] ?? false);

        if ($childFlagNew) {
            $childNameOld = $child ? trim("{$child->last_name} {$child->first_name}") : null;
            $childNameNew = trim(
                ($childData['last_name'] ?? '').' '.($childData['first_name'] ?? '')
            );

            if ($childNameNew !== '' && ($child === null || $childNameOld !== $childNameNew)) {
                $changes[] = ['child_name', $childNameOld, $childNameNew];
            }

            $childDniOld = $child?->dni;
            $childDniNew = filled($childData['dni'] ?? null) ? (string) $childData['dni'] : null;

            if ($childDniNew !== null && (string) ($childDniOld ?? '') !== $childDniNew) {
                $changes[] = ['child_dni', $childDniOld, $childDniNew];
            }
        }

        if ($childFlagOld !== $childFlagNew) {
            $changes[] = ['travels_with_child', $childFlagOld ? 'Sí' : 'No', $childFlagNew ? 'Sí' : 'No'];
        }

        // ---- 3. Mascota ----
        $petData = $data['pet_data'] ?? [];
        $petFlagOld = (bool) $ticket->travels_with_pets;
        $petFlagNew = (bool) ($data['travels_with_pets'] ?? false);

        if ($petFlagNew) {
            $petNamesOld = (string) ($ticket->pet_names ?? '');
            $petNamesNew = trim((string) ($petData['pet_names'] ?? ''));

            if ($petNamesNew !== $petNamesOld) {
                $changes[] = ['pet_names', $petNamesOld, $petNamesNew];
            }

            $petCountOld = $ticket->pet_count;
            $petCountNew = filled($petData['pet_count'] ?? null) ? (int) $petData['pet_count'] : null;

            if ((string) ($petCountOld ?? '') !== (string) ($petCountNew ?? '')) {
                $changes[] = ['pet_count', $petCountOld, $petCountNew];
            }
        }

        if ($petFlagOld !== $petFlagNew) {
            $changes[] = ['travels_with_pets', $petFlagOld ? 'Sí' : 'No', $petFlagNew ? 'Sí' : 'No'];
        }

        // ---- 4. Datos económicos del pasaje ----
        // Los cambios de este boleto van en $changes (mismo orden de siempre
        // en el historial); los de su otro tramo se guardan aparte, cada uno
        // en el historial de su boleto.
        $economic = $this->passageEconomicChanges($ticket, $data);
        $ownEconomic = collect($economic['tickets'])->first(fn (array $change): bool => $change['ticket']->is($ticket)) ?? [];
        $siblingEconomic = array_values(array_filter($economic['tickets'], fn (array $change): bool => ! $change['ticket']->is($ticket)));

        if (isset($ownEconomic['price'])) {
            $changes[] = ['price', $ticket->price, self::plainAmount($ownEconomic['price'][1])];
        }

        if (isset($ownEconomic['payment_method'])) {
            $changes[] = ['payment_method', $ticket->payment_method, $ownEconomic['payment_method'][1]];
        }

        // ---- 5. Observación interna (solo de este boleto) ----
        // Con el parámetro apagado el campo no se muestra: la observación
        // guardada queda como estaba y no se registra en el historial.
        $observationOld = $ticket->observation;
        $observationNew = Setting::observacionesActivas()
            ? Ticket::normalizeObservation($data['observation'] ?? null)
            : $observationOld;

        if (mb_strlen((string) $observationNew) > Ticket::MAX_OBSERVATION_LENGTH) {
            $this->notifyProblem(
                'No se puede guardar la edición',
                'La observación no puede superar los '.Ticket::MAX_OBSERVATION_LENGTH.' caracteres. Acortala y volvé a intentar.',
            );

            return false;
        }

        if ($observationOld !== $observationNew) {
            $changes[] = ['observation', $observationOld, $observationNew];
        }

        // Con el precio cambiado a mano no se suma ni se resta el seguro: el
        // pasaje pasa a "manual" y el monto cargado es el que vale.
        $priceAdjustment = $economic['price_changed']
            ? null
            : $this->fixedPriceAdjustment($ticket, $childFlagNew);

        // Con el precio fijo apagado, cambiar el menor no suma ni resta el
        // seguro: el precio ya no sigue la grilla y el pasaje pasa a "manual".
        // Si no, al volver a prender el precio fijo se ajustaría un seguro que
        // nunca se cobró. Se compara la marca del boleto, como en el ajuste.
        $childChangedWithoutFixedPrice = ! FixedTicketPrice::isActive()
            && (bool) $ticket->travels_with_child !== $childFlagNew
            && $ticket->pricingSource()?->price_mode !== Ticket::PRICE_MODE_MANUAL;

        if ($changes === [] && $siblingEconomic === []) {
            Notification::make()
                ->title('No hay cambios para guardar')
                ->body('Modificá al menos un campo o cancelá la edición.')
                ->warning()
                ->send();

            return false;
        }

        // Una persona por viaje: solo si cambia el DNI del titular o del menor,
        // o si se agrega un menor. Editar otros datos de un boleto que ya
        // estaba duplicado sigue funcionando.
        $newDnis = collect([
            array_key_exists('dni', $passengerChanges) ? $passengerChanges['dni'] : null,
            $childFlagNew && filled($childData['dni'] ?? null) && (! $child || (string) $child->dni !== (string) $childData['dni'])
                ? (string) $childData['dni']
                : null,
        ])->filter(fn ($dni) => filled($dni))->values()->all();

        try {
            DB::transaction(function () use ($ticket, $passenger, $changes, $passengerChanges, $child, $childFlagNew, $childData, $petFlagNew, $petData, $ownEconomic, $siblingEconomic, $economic, $data, $reason, $newDnis, $priceAdjustment, $childChangedWithoutFixedPrice) {
                if ($newDnis !== [] && $passenger) {
                    $this->assertNewDnisNotOnPassengerTrips($passenger, $newDnis);
                }

                $this->applyChanges($ticket, $passenger, $changes, $passengerChanges, $child, $childFlagNew, $childData, $petFlagNew, $petData, $ownEconomic, $data, $reason);
                $this->applySiblingChanges($siblingEconomic, $reason);

                // Un precio puesto a mano, o el menor cambiado con el precio fijo
                // apagado, deja todo el pasaje en "manual": ya no lo calcula el
                // precio fijo aunque se vuelva a prender.
                if ($economic['price_changed'] || $childChangedWithoutFixedPrice) {
                    Ticket::query()
                        ->whereKey($ticket->passageTickets()->modelKeys())
                        ->update(['price_mode' => Ticket::PRICE_MODE_MANUAL]);
                }

                if (is_array($priceAdjustment)) {
                    $this->applyFixedPriceAdjustment($priceAdjustment, $reason);
                }

                // El total de la venta es la suma de sus boletos: se recalcula
                // si la edición cambió algún precio (a mano o por el seguro).
                if (is_array($priceAdjustment) || $economic['price_changed']) {
                    $ticket->sale?->recalculateTotal();
                }
            });
        } catch (DuplicatePassengerOnTripException $e) {
            DuplicateTicketNotification::send($e->conflicts(), 'Volver');

            return false;
        }

        $alsoChanged = collect($siblingEconomic)
            ->pluck('ticket')
            ->when(is_array($priceAdjustment) && ! $priceAdjustment['ticket']->is($ticket), fn ($others) => $others->push($priceAdjustment['ticket']))
            ->unique(fn (Ticket $other): int => $other->id)
            ->map(fn (Ticket $other): string => 'el boleto '.self::legName($other).' N° '.$other->id)
            ->implode(' y ');

        Notification::make()
            ->title('Boleto actualizado')
            ->body($alsoChanged === ''
                ? 'Los cambios quedaron registrados en el historial del boleto.'
                : "Los cambios quedaron registrados en el historial del boleto. También se actualizó {$alsoChanged}.")
            ->success()
            ->send();

        $this->redirect(TicketResource::getUrl('view', ['record' => $ticket->getKey()]));

        return true;
    }

    /**
     * Ningún DNI nuevo del pasajero (titular o menor) puede tener otro boleto
     * activo en los viajes de los boletos de ese pasajero (ida y vuelta).
     * Bloquea esos viajes para que el control sea definitivo.
     *
     * @param  list<string>  $newDnis
     *
     * @throws DuplicatePassengerOnTripException
     */
    private function assertNewDnisNotOnPassengerTrips(Passenger $passenger, array $newDnis): void
    {
        $passengerTickets = Ticket::query()
            ->where('passenger_id', $passenger->id)
            ->whereNotNull('trip_id')
            ->get(['id', 'trip_id']);

        $tripIds = $passengerTickets->pluck('trip_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();

        if ($tripIds === []) {
            return;
        }

        Trip::query()->whereIn('id', $tripIds)->orderBy('id')->lockForUpdate()->get();

        $conflicts = TripPassengerConflicts::find($newDnis, $tripIds, $passengerTickets->pluck('id')->all());

        if ($conflicts->isNotEmpty()) {
            throw new DuplicatePassengerOnTripException($conflicts, 'dni');
        }
    }

    /**
     * Guarda los cambios de la edición dentro de la transacción activa.
     *
     * @param  array<int, array{0: string, 1: mixed, 2: mixed}>  $changes
     * @param  array<string, string>  $passengerChanges
     * @param  array<string, mixed>  $childData
     * @param  array<string, mixed>  $petData
     * @param  array{price?: array{0: float, 1: float}, payment_method?: array{0: ?string, 1: string}}  $ownEconomic  Precio y método nuevos de este boleto.
     * @param  array<string, mixed>  $data
     */
    private function applyChanges(Ticket $ticket, ?Passenger $passenger, array $changes, array $passengerChanges, ?Passenger $child, bool $childFlagNew, array $childData, bool $petFlagNew, array $petData, array $ownEconomic, array $data, ?string $reason): void
    {
        // Pasajero titular.
        if ($passengerChanges !== []) {
            $passenger->update($passengerChanges);
        }

        // Menor acompañante: crear / actualizar / eliminar según el flag.
        $childPayload = [
            'first_name' => trim((string) ($childData['first_name'] ?? '')),
            'last_name' => trim((string) ($childData['last_name'] ?? '')),
            'dni' => filled($childData['dni'] ?? null) ? $childData['dni'] : null,
            'parent_passenger_id' => $passenger->id,
            'passenger_type' => 'child',
        ];

        if ($childFlagNew && filled($childPayload['first_name']) && filled($childPayload['last_name'])) {
            if ($child) {
                $child->update($childPayload);
            } else {
                $passenger->children()->create($childPayload);
            }
        } elseif (! $childFlagNew) {
            // Desmarcó el acompañante: se borran los pasajeros hijos.
            $passenger->children()->delete();
        }

        // Boleto.
        $ticket->refresh();
        $ticket->travels_with_child = $childFlagNew;
        $ticket->travels_with_pets = $petFlagNew;
        $ticket->pet_names = $petFlagNew ? trim((string) ($petData['pet_names'] ?? '')) ?: null : null;
        $ticket->pet_count = $petFlagNew ? (filled($petData['pet_count'] ?? null) ? (int) $petData['pet_count'] : null) : null;

        if (isset($ownEconomic['payment_method'])) {
            $ticket->payment_method = $ownEconomic['payment_method'][1];
        }
        if (isset($ownEconomic['price'])) {
            $ticket->price = $ownEconomic['price'][1];
        }
        if (Setting::observacionesActivas()) {
            $ticket->observation = $data['observation'] ?? null;
        }
        $ticket->save();

        // Auditoría: una fila por campo cambiado.
        foreach ($changes as [$field, $old, $new]) {
            TicketEdit::create([
                'ticket_id' => $ticket->id,
                'field' => $field,
                'field_label' => EditTicketForm::fieldLabel($field),
                'old_value' => $old === null ? null : (string) $old,
                'new_value' => $new === null ? null : (string) $new,
                'reason' => $reason,
                'user_id' => Auth::id(),
            ]);
        }
    }

    /**
     * Guarda en el otro tramo del pasaje el precio y el método de pago que le
     * tocaron, cada cambio en el historial de ese boleto.
     *
     * @param  list<array{ticket: Ticket, price?: array{0: float, 1: float}, payment_method?: array{0: ?string, 1: string}}>  $siblingChanges
     */
    private function applySiblingChanges(array $siblingChanges, ?string $reason): void
    {
        foreach ($siblingChanges as $change) {
            $sibling = $change['ticket']->fresh();
            $entries = [];

            if (isset($change['price'])) {
                $entries[] = ['price', $sibling->price, self::plainAmount($change['price'][1])];
                $sibling->price = $change['price'][1];
            }

            if (isset($change['payment_method'])) {
                $entries[] = ['payment_method', $sibling->payment_method, $change['payment_method'][1]];
                $sibling->payment_method = $change['payment_method'][1];
            }

            $sibling->save();

            foreach ($entries as [$field, $old, $new]) {
                TicketEdit::create([
                    'ticket_id' => $sibling->id,
                    'field' => $field,
                    'field_label' => EditTicketForm::fieldLabel($field),
                    'old_value' => $old === null ? null : (string) $old,
                    'new_value' => (string) $new,
                    'reason' => $reason,
                    'user_id' => Auth::id(),
                ]);
            }
        }
    }

    /**
     * Monto como lo guardaba el historial hasta ahora: sin ".0" si es entero
     * ("12500"), con centavos si los tiene ("7500.5").
     */
    private static function plainAmount(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0 ? (string) (int) $amount : (string) $amount;
    }

    /**
     * Carga el ajuste del seguro en el boleto editado y lo deja en su historial.
     *
     * @param  array{ticket: Ticket, old: float, new: float}  $adjustment
     */
    private function applyFixedPriceAdjustment(array $adjustment, ?string $reason): void
    {
        $target = $adjustment['ticket']->fresh();
        $target->price = $adjustment['new'];
        $target->save();

        TicketEdit::create([
            'ticket_id' => $target->id,
            'field' => 'price',
            'field_label' => EditTicketForm::fieldLabel('price'),
            'old_value' => (string) $adjustment['old'],
            'new_value' => (string) $adjustment['new'],
            'reason' => $reason,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * Notificación de error/persistente para los casos en que la edición no
     * se guarda. El body siempre explica el problema concreto.
     */
    protected function notifyProblem(string $title, string $body, string $icon = 'heroicon-m-exclamation-triangle'): void
    {
        Notification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->danger()
            ->persistent()
            ->send();
    }
}
