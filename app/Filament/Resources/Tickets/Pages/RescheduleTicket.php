<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Filament\Resources\Tickets\Schemas\TicketRescheduleForm;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\Trip;
use App\Services\TicketPdfService;
use App\Services\TicketRescheduleService;
use App\Support\TicketDelivery;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class RescheduleTicket extends ResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = TicketResource::class;

    protected static ?string $breadcrumb = 'Reprogramar boleto';

    protected ?string $heading = 'Reprogramar boleto';

    protected static ?string $title = 'Reprogramar boleto';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->authorizeAccess();

        $this->form->fill([
            'mode' => TicketRescheduleForm::MODE_RESCHEDULE,
            'scope' => 'outbound',
        ]);
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::canAccess(['record' => $this->getRecord()]), 403);

        /** @var Ticket $ticket */
        $ticket = $this->getRecord();

        abort_unless($this->targetTicketId() !== null, 404, 'Boleto no encontrado.');
    }

    public static function canAccess(array $parameters = []): bool
    {
        return Auth::check() && (bool) Auth::user()?->can('tickets.reschedule');
    }

    public function getTitle(): string
    {
        return 'Reprogramar boleto';
    }

    /**
     * Ticket a reprogramar: el de la URL (?ticket=N para apuntar al tramo
     * correcto del pasajero) o el record de la ruta.
     */
    public function targetTicketId(): ?int
    {
        $fromQuery = request()->query('ticket');

        $id = filled($fromQuery) ? (int) $fromQuery : (int) ($this->record?->getKey() ?? 0);

        return $id > 0 ? $id : null;
    }

    public function targetTicket(): ?Ticket
    {
        $id = $this->targetTicketId();

        return $id ? Ticket::query()->find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return TicketRescheduleForm::configure($schema);
    }

    /**
     * Punto de extensión de Livewire/Filament para el schema "form": fija el
     * statePath 'data' (como defaultForm() en EditTenantProfile).
     */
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

    public function getFormContentComponent(): \Filament\Schemas\Components\Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('confirmReschedule')
            ->footer([
                $this->getFormActionsContentComponent(),
            ]);
    }

    public function getFormActions(): array
    {
        return [
            Action::make('confirm_reschedule')
                ->label(fn (): string => $this->isOpenDateMode() ? 'Dejar con fecha abierta' : 'Confirmar reprogramación')
                ->color(fn (): string => $this->isOpenDateMode() ? 'warning' : 'success')
                ->icon('heroicon-m-check-circle')
                ->requiresConfirmation()
                ->modalDescription(fn (): ?string => $this->confirmationDescription())
                ->disabled(function () {
                    // Fecha abierta: no hay fecha, horario ni asiento que elegir.
                    if ($this->isOpenDateMode()) {
                        return false;
                    }

                    // getRawState() lee el estado sin validar: getState() lanzaría
                    // ValidationException al renderizar con el formulario aún vacío.
                    $state = $this->form->getRawState();

                    return blank($state['date'] ?? null)
                        || blank($state['schedule_id'] ?? null);
                })
                ->action(fn () => $this->confirmReschedule()),

            Action::make('cancel_reschedule')
                ->label('Cancelar')
                ->color('gray')
                ->action(function () {
                    // Liberar reservas de esta sesión y volver a la vista del boleto.
                    SeatReservation::releaseBySession(session()->getId());

                    $ticket = $this->targetTicket();

                    $this->redirect(TicketResource::getUrl('view', ['record' => $ticket?->getKey() ?? $this->record?->getKey()]));
                }),
        ];
    }

    /**
     * Texto del modal de confirmación. Con "Cambiar de clase" muestra la
     * diferencia de precio: el selector no sincroniza el asiento en cada clic,
     * así que este es el primer momento en que el servidor lo conoce.
     */
    private function confirmationDescription(): ?string
    {
        if ($this->isOpenDateMode()) {
            return 'El boleto queda sin fecha ni asiento y el asiento se libera en el viaje actual.';
        }

        $state = $this->form->getRawState();

        if (! ($state['change_class'] ?? false)) {
            return null;
        }

        $summary = TicketRescheduleForm::classChangeSummary(
            $this->targetTicket(),
            fn (string $field): mixed => data_get($state, $field),
        );

        return $summary !== '' ? $summary : null;
    }

    /**
     * ¿El formulario está en "Dejar con fecha abierta"? Solo si la opción se
     * le ofrece a este usuario y boleto: un estado manipulado no alcanza.
     */
    public function isOpenDateMode(): bool
    {
        return ($this->form->getRawState()['mode'] ?? null) === TicketRescheduleForm::MODE_OPEN_DATE
            && TicketRescheduleForm::canOpenDate($this->targetTicket());
    }

    public function getFormActionsContentComponent(): \Filament\Schemas\Components\Component
    {
        return Actions::make($this->getFormActions())
            ->key('form-actions')
            ->alignment('left')
            ->fullWidth(false);
    }

    public function confirmReschedule(): void
    {
        $this->authorizeAccess();

        $ticket = $this->targetTicket();
        if (! $ticket) {
            abort(404, 'Boleto no encontrado.');
        }

        $isOpenDate = $this->isOpenDateMode();

        $data = $this->form->getState();

        $scope = $data['scope'] ?? 'outbound';
        // Mismo criterio que el formulario (y que el service): la ida de un ida
        // y vuelta puede reprogramar ambos tramos aunque la vuelta siga
        // pendiente (venta sin fecha) y el link `return_trip_id` todavía no exista.
        $isOutboundTicket = TicketRescheduleForm::isOutboundOfRoundTrip($ticket);

        $payload = [
            'scope' => $isOutboundTicket ? $scope : 'outbound',
            'date' => $data['date'] ?? null,
            'schedule_id' => $data['schedule_id'] ?? null,
            'seat_id' => $data['seat_ids'][0] ?? null,
        ];

        if ($isOutboundTicket && $scope === 'both') {
            $payload['return_date'] = $data['return_date'] ?? null;
            $payload['return_schedule_id'] = $data['return_schedule_id'] ?? null;
            $payload['return_seat_id'] = $data['return_seat_ids'][0] ?? null;
        }

        // Cambio de clase explícito: el servicio toma el precio de la clase
        // nueva y, si se eligió otro, el método de pago de todo el boleto.
        if ((bool) ($data['change_class'] ?? false)) {
            $payload['change_class'] = true;
            $payload['payment_method'] = $data['payment_method'] ?? null;
        }

        // Confirmación de contraseña (opt-in vía Configuración). El servicio
        // la valida antes de cualquier mutación y lanza ValidationException
        // con la clave 'confirm_password'.
        $payload['confirm_password'] = $data['confirm_password'] ?? null;

        try {
            if ($isOpenDate) {
                app(TicketRescheduleService::class)->openDate($ticket, [
                    'scope' => $payload['scope'],
                    'reason' => $data['reason'] ?? null,
                    'confirm_password' => $payload['confirm_password'],
                ]);
            } else {
                app(TicketRescheduleService::class)->reschedule($ticket, $payload);
            }
        } catch (\App\Exceptions\DuplicatePassengerOnTripException $e) {
            \App\Support\DuplicateTicketNotification::send($e->conflicts(), 'Volver');

            return; // Conservar el estado del form
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ((array) $messages as $message) {
                    Notification::make()
                        ->title($isOpenDate ? 'No se pudo dejar con fecha abierta' : 'No se pudo reprogramar')
                        ->body($message)
                        ->danger()
                        ->persistent()
                        ->send();
                }
            }

            return; // Conservar el estado del form
        }

        // Éxito: entregar el boleto según el parámetro de emisión.
        $freshTicket = $ticket->fresh()->load(['sale', 'passenger', 'trip', 'returnTrip', 'seat']);

        // Flujo "emisión por link": sin PDF en sesión ni descarga; el detalle
        // del boleto abre el modal de entrega (pedido en la sesión flash).
        if (! Setting::descargaAutomaticaPdf()) {
            TicketDelivery::flashForReschedule($freshTicket, $isOpenDate);

            $this->redirect(TicketResource::getUrl('view', ['record' => $freshTicket->id]));

            return;
        }

        $pdf = (new TicketPdfService)->forTicket($freshTicket);

        session([
            'ticket_pdf_content' => base64_encode($pdf['content']),
            'ticket_pdf_filename' => $pdf['filename'],
        ]);

        $downloadUrl = route('tickets.download');

        Notification::make()
            ->title($isOpenDate ? 'Boleto con fecha abierta' : 'Boleto reprogramado')
            ->body($isOpenDate
                ? "El boleto N°{$freshTicket->id} quedó sin fecha.".(Setting::panelClientesActivo() ? ' El pasajero puede elegirla desde su panel.' : '')
                : "El boleto N°{$freshTicket->id} fue reprogramado correctamente.")
            ->success()
            ->actions([
                Action::make('download')
                    ->label('Descargar boleto')
                    ->url($downloadUrl, shouldOpenInNewTab: true)
                    ->button(),
            ])
            ->send();

        $this->js("window.open('{$downloadUrl}', '_blank');");

        $this->redirect(TicketResource::getUrl('view', ['record' => $freshTicket->id]));
    }

    /**
     * Conflicto de reserva desde el selector de asientos (mismo contrato que CreateTicket).
     */
    public function handleSeatReservationConflict($data): void
    {

        $message = $data['message'] ?? 'Conflicto de reservación detectado';

        Notification::make()
            ->title('Conflicto de reservación')
            ->body($message.'. Por favor, seleccione otros asientos.')
            ->warning()
            ->send();

        // Refrescar disponibilidad del viaje de ida
        if ($tripId = $this->data['trip_id'] ?? null) {
            $trip = Trip::find($tripId);
            if ($trip) {
                $availableSeatIds = $trip->availableSeats()->pluck('id')->toArray();
                $current = (array) ($this->data['seat_ids'] ?? []);
                $this->data['seat_ids'] = array_values(array_intersect($current, $availableSeatIds));
            }
        }

        // Refrescar disponibilidad del viaje de vuelta
        if ($returnTripId = $this->data['return_trip_id'] ?? null) {
            $trip = Trip::find($returnTripId);
            if ($trip) {
                $availableSeatIds = $trip->availableSeats()->pluck('id')->toArray();
                $current = (array) ($this->data['return_seat_ids'] ?? []);
                $this->data['return_seat_ids'] = array_values(array_intersect($current, $availableSeatIds));
            }
        }
    }

    /**
     * Notificación de expiración de reserva desde el selector (mismo contrato que CreateTicket).
     */
    public function notifyReservationExpired(): void
    {
        Notification::make()
            ->title('Asientos expirados')
            ->icon('heroicon-m-clock')
            ->body('Los asientos han sido liberados. Por favor, seleccionalos nuevamente si aún los necesitas.')
            ->warning()
            ->persistent()
            ->send();
    }

    /**
     * Liberar reservas si el admin abandona la página sin confirmar.
     * (Patrón __destruct de CreateTicket.)
     */
    public function __destruct()
    {
        try {
            if (! request()->ajax() && ! request()->hasHeader('X-Livewire')) {
                $sessionId = session()->getId();
                SeatReservation::where('user_session_id', $sessionId)->delete();
            }
        } catch (\Throwable $e) {
            // Ignorar errores en la destrucción del componente
        }
    }
}
