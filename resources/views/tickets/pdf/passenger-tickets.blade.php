{{-- Colores de marca: paleta del color de la empresa en hex (dompdf no
     entiende var() ni oklch). Se calcula acá si quien renderiza no la pasa. --}}
@php
    $brand = $brand ?? \App\Support\BrandPalette::currentAsHex();
@endphp
<!DOCTYPE html>
<html lang='es'>

<head>
    <meta charset='utf-8'>
    <title>Boleto N° {{ $tickets->first()?->id }} {{ $tickets->count() > 1 ? 'y ' . $tickets->last()->id : '' }}
    </title>

    <style>
        @page {
            size: A4;
            margin: 3mm;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #111827;
            margin: 0;
        }

        .sheet {
            width: 100%;
        }

        .ticket {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 3mm;
            height: 130mm;
            /* media hoja A4 */
        }

        .ticket:first-child {
            margin-bottom: 15mm;
        }

        .ticket-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            /* 2/3 y 1/3 */
            gap: 3mm;
            flex: 1;
        }

        .header {
            text-align: center;
            margin-bottom: 4mm;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 3mm;
        }

        .title {
            font-size: 14px;
            font-weight: bold;
        }

        .route-title {
            font-size: 14px;
            font-weight: bold;
            color: {{ $brand[500] }};
            text-transform: uppercase;
        }

        .leg-label {
            display: inline-block;
            margin-top: 1mm;
            padding: 0.5mm 2mm;
            border: 1px solid {{ $brand[500] }};
            border-radius: 3px;
            color: {{ $brand[500] }};
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .section-title {
            font-size: 11px;
            font-weight: bold;
            margin-top: 2mm;
            margin-bottom: 1mm;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 1mm;
        }

        .box {
            background: #f9fafb;
            padding: 2mm;
            border-radius: 4px;
            font-size: 11px;
        }

        .child-box {
            background: {{ $brand[100] }};
            border-left: 3px solid {{ $brand[500] }};
            padding: 1.5mm 2mm;
            margin-top: 1.5mm;
            border-radius: 4px;
            font-size: 10px;
        }

        .pet-box {
            background: #ffe9cf;
            border-left: 3px solid #ea580c;
            padding: 1.5mm 2mm;
            margin-top: 1.5mm;
            border-radius: 4px;
            font-size: 10px;
        }

        .reschedule-mark {
            background: {{ $brand[50] }};
            border: 2px solid {{ $brand[100] }};
            color: {{ $brand[500] }};
            font-size: 10px;
            font-weight: bold;
            padding: 1mm;
            margin-top: 1.5mm;
            border-radius: 4px;
            text-align: center;
            letter-spacing: 0.5px;
        }

        /* Boleto sin fecha: título y aviso en un solo recuadro, para que entre
           en la media hoja aunque lleve acompañante y mascota. */
        .pending-box {
            background: #fef3c7;
            border: 2px solid #f59e0b;
            border-radius: 6px;
            padding: 1.5mm 3mm;
            font-size: 9.5px;
            line-height: 1.35;
            color: #92400e;
            text-align: center;
        }

        .pending-title {
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 1mm;
        }

        .seat {
            font-size: 18px;
            font-weight: bold;
            color: {{ $brand[500] }};
            margin: 1.5mm 2mm;
            padding: 1.5mm;
            border-radius: 4px;
            border: 1px solid {{ $brand[100] }};
            text-align: center;
            background-color: {{ $brand[50] }};
        }

        .price {
            font-size: 14px;
            font-weight: bold;
            color: #059669;
            text-align: right;
            margin-top: 2mm;
        }

        .barcode {
            font-family: monospace;
            font-size: 18px;
            background: #f3f4f6;
            padding: 2mm;
            text-align: center;
            border-radius: 4px;
            margin-top: 2mm;
            width: 98%;
            font-weight: bold;
        }

        .conditions {
            font-size: 8.5px;
            text-align: justify;
            line-height: 1.3;
        }

        .conditions strong {
            font-size: 9px;
        }

        /* Aviso de responsabilidad dentro del recuadro del acompañante: en la
           columna de condiciones no entraba y el boleto pasaba a otra hoja. */
        .companion-note {
            font-size: 9px;
            font-weight: bold;
            margin-top: 0.5mm;
        }



        .company-header {
            text-align: center;
            margin-bottom: 4mm;
        }

        .company-name {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .company-subtitle {
            font-size: 10px;
            color: #6b7280;
            margin-top: 1mm;
        }

        /* Teléfonos de contacto: una fila compacta debajo del asiento. */
        .contact-lines {
            font-size: 10px;
            color: #4b5563;
            margin: 1mm 2mm 0;
            line-height: 1.4;
        }

        .contact-lines-title {
            font-weight: bold;
        }

        .contact-lines a {
            color: #111827;
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>

<body>
    @php
        /* Se leen una vez por PDF: son las mismas para todos los boletos. */
        $contactLines = \App\Models\Setting::contactLines();
        /* Horas de anticipación para elegir fecha (Parámetros > Clientes): 0 = sin mínimo. */
        $advanceHours = \App\Models\Setting::clientAdvanceNoticeHours();
    @endphp

    @foreach (\App\Services\TicketPdfService::sheets($tickets) as $pair)
        @php
            /* La hoja de ida y vuelta junta los dos boletos vigentes de un
               pasaje: además del precio de cada tramo se muestra el total. */
            $isPassageSheet = $pair->count() === 2
                && $pair->first()->sale_id === $pair->last()->sale_id
                && $pair->first()->passenger_id === $pair->last()->passenger_id
                && $pair->contains(fn ($leg) => $leg->isReturnLeg());
            $passageTotal = $isPassageSheet ? $pair->sum(fn ($leg) => (float) $leg->price) : null;
        @endphp
        <div class='sheet'>

            @foreach ($pair as $index => $ticket)
                @php
                    /* Tramo del boleto según su marca: "IDA" para la ida de un
                       diferido, "VUELTA" para la vuelta (sin el N° de la ida,
                       que confundía al pasajero) y sin etiqueta para un
                       boleto sólo de ida. */
                    $legLabel = null;
                    if ($ticket->isReturnLeg()) {
                        $legLabel = 'VUELTA';
                    } elseif ($ticket->is_round_trip) {
                        $legLabel = 'IDA';
                    }
                @endphp
                <div class='ticket'>

                    <table width='100%' cellspacing='0' cellpadding='0'>
                        <tr>
                            {{-- Columna izquierda 2/3 --}}
                            <td width='66%' valign='top' style='padding-right: 6mm;'>

                                {{-- HEADER --}}
                                <table width='100%' cellspacing='0' cellpadding='0'>
                                    <tr>
                                        <td valign='top'>
                                            <div class='company-name'>{{ config('app.name') }}</div>
                                        </td>

                                        <td align='right' valign='top'>
                                            <div class='route-title'>
                                                {{ $ticket->origin->name }} > {{ $ticket->destination->name }}
                                            </div>
                                            @if ($legLabel)
                                                <div class='leg-label'>{{ $legLabel }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>

                                <div class='section-title'>PASAJERO</div>
                                <div class='box'>
                                    <strong>Nombre:</strong> {{ $ticket->passenger->full_name }}<br>
                                    <strong>Documento:</strong> {{ $ticket->passenger->dni }}<br>
                                </div>

                                @php
                                    $hasChild =
                                        $ticket->travels_with_child && $ticket->passenger->children->isNotEmpty();
                                    $hasPets = $ticket->travels_with_pets && !empty($ticket->pet_names);
                                    $wasRescheduled = $ticket->wasRescheduled();
                                @endphp

                                @if ($wasRescheduled)
                                    @php
                                        $lastChange = $ticket->dateChanges()->latest('created_at')->first();
                                    @endphp
                                    <div class='reschedule-mark'>
                                        FECHA MODIFICADA EL
                                        {{ optional($lastChange?->created_at)->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i') }}
                                    </div>
                                @endif

                                {{-- Acompañantes: cada uno en una línea y el aviso de responsabilidad
                                     en el mismo recuadro (en la columna de condiciones no entraba y el
                                     boleto pasaba a otra hoja). Con menor y mascotas, un solo recuadro. --}}
                                @if ($hasChild || $hasPets)
                                    <div class='{{ $hasChild ? 'child-box' : 'pet-box' }}'>
                                        @if ($hasChild)
                                            @foreach ($ticket->passenger->children as $child)
                                                <strong style="color: {{ $brand[500] }};">Acompañante:</strong>
                                                {{ $child->full_name }}@if (filled($child->dni)) &middot; DNI {{ $child->dni }}@endif<br>
                                            @endforeach
                                        @endif
                                        @if ($hasPets)
                                            <strong style="color: #ea580c;">Mascotas:</strong>
                                            {{ $ticket->pet_names }}@if (filled($ticket->pet_count)) &middot; Cantidad: {{ $ticket->pet_count }}@endif<br>
                                        @endif
                                        <div class='companion-note' style="color: {{ $hasChild ? $brand[800] : '#9a3412' }};">
                                            @if ($hasChild && $hasPets)
                                                El pasajero adulto es responsable del menor y de las mascotas durante todo el viaje. No ocupan asiento.
                                            @elseif ($hasChild)
                                                El pasajero adulto es responsable del menor durante todo el viaje. El menor no ocupa asiento.
                                            @else
                                                El pasajero es responsable de las mascotas durante todo el viaje. Las mascotas no ocupan asiento.
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                <div class='section-title'>VIAJE</div>
                                <div class='box'>
                                    @if ($ticket->trip)
                                        <strong>Colectivo:</strong> {{ $ticket->trip->bus->name ?? '—' }}<br>
                                        <strong>Fecha del viaje:</strong>
                                        {{ $ticket->trip->trip_date?->format('d/m/Y') ?? '—' }}<br>
                                        <strong>Hora de salida:</strong>
                                        {{ ($ticket->getBoardingDepartureTime() ?? $ticket->trip->schedule?->departure_time)?->format('H:i') ?? '--:--' }}
                                        hs<br>
                                        <strong>Hora de llegada:</strong>
                                        {{ ($ticket->getBoardingArrivalTime() ?? $ticket->trip->schedule?->arrival_time)?->format('H:i') ?? '--:--' }}
                                        hs<br>
                                        <strong>Ruta:</strong> {{ $ticket->trip->route->name ?? 'Regular' }}
                                    @else
                                        <div class='pending-box'>
                                            <div class='pending-title'>FECHA Y HORARIO A CONFIRMAR</div>
                                            Al adquirir el pasaje queda en responsabilidad del pasajero
                                            elegir fecha y horario{{ $advanceHours > 0 ? " con al menos {$advanceHours}hs de anticipación, dentro de las cuales no se aplicaran recargos" : '' }}.
                                            La asignación del mismo se realizará solo si la unidad
                                            cuenta con asientos disponibles.
                                        </div>
                                    @endif
                                </div>

                                <div class='section-title'>PAGO</div>
                                <div class='box'>
                                    {{-- En un ida y vuelta, el total del pasaje va en el mismo renglón. --}}
                                    <strong>Precio boleto:</strong> ${{ number_format((float) $ticket->price, 2, ',', '.') }}@if ($passageTotal !== null) (Ida y vuelta: ${{ number_format($passageTotal, 2, ',', '.') }})@endif<br>
                                    <strong>Método de pago:</strong>
                                    {{ $ticket->payment_method ? \App\Models\PaymentMethod::label($ticket->payment_method) : 'No especificado' }}
                                </div>


                                {{-- Sin fecha no hay asiento: el aviso de fecha a confirmar ya lo dice. --}}
                                @if ($ticket->trip)
                                <table width='100%' cellspacing='0' cellpadding='0'>
                                    <tr>
                                        <td width='50%' valign='top'>
                                            {{--  <div class='section-title'>ASIENTO</div> --}}
                                            <div class='seat'>
                                                <span style="color:#111827"> Asiento: </span>
                                                {{ $ticket->seat?->seat_number ?? 'SIN ASIENTO' }}
                                            </div>
                                        </td>
                                        <td width='50%' valign='top'>
                                            {{-- <div class='section-title'>PISO</div> --}}
                                            <div class='seat' style="color:#111827">
                                                {{ $ticket->seat ? ($ticket->seat->floor == '1' ? 'Planta baja' : 'Planta alta') : '—' }}
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                                @endif

                                @if ($contactLines !== [])
                                    <div class='contact-lines'>
                                        <span class='contact-lines-title'>Líneas de contacto:</span>
                                        @foreach ($contactLines as $line)
                                            @if (! $loop->first)
                                                &middot;
                                            @endif
                                            {{ $line['name'] !== null ? $line['name'].':' : '' }}
                                            <a style="color:{{ $brand[500] }}" href="tel:{{ $line['dial'] }}">{{ $line['phone'] }}</a>
                                        @endforeach
                                    </div>
                                @endif
                            </td>

                            {{-- Columna derecha 1/3 --}}
                            <td width='34%' valign='top'>

                                <div class='conditions'>
                                    <strong>CONDICIONES:</strong><br>
                                    Al adquirir el servicio verifique en el acto si la fecha, hora de
                                    viaje, precio abonado y destino están conforme a lo solicitado.<br>
                                    Cada pasajero tiene derecho a transportar hasta 1 bolso y/o
                                    valija (hasta 15kg), cuyo tamaño no
                                    moleste al público ni al personal, y pueda llevarse en las bodegas
                                    destinadas a tal fin.<br><br>

                                    <strong>PROMOCIÓN IDA Y VUELTA:</strong><br>
                                    • La promoción ida y vuelta no admite devolución, sin excepción.<br>
                                    • Tiene una validez de 14 días corridos desde la fecha de emisión.<br>
                                    • No se permiten cambios ni reutilización una vez vencido el plazo.<br><br>

                                    <strong>DEVOLUCIONES:</strong><br>
                                    • Más de 48hs antes de la salida del servicio: 10% de retención.<br>
                                    • Entre 24hs y 48hs antes de la salida: 20% de retención.<br>
                                    • Dentro de las 24hs previas a la salida: 30% de retención.<br>
                                    • Una vez iniciadas las 24hs previas a la salida del servicio no se admitirán
                                    devoluciones.<br>
                                    • Los servicios adquiridos con tarjeta de crédito no se tomarán en devolución bajo
                                    ningún concepto.<br>
                                    • Los boletos recibidos en carácter de donación y/o sin cargo son intransferibles,
                                    sin excepción.<br><br>

                                    <strong>CAMBIO DE FECHA U HORARIO:</strong><br>
                                    • Se permitirá el cambio únicamente cuando sea solicitado con una anticipación mayor
                                    a 3hs respecto de la salida del servicio. <br>
                                    • Dentro de las 72hs previas a la salida: 10% de retención <br>
                                    • Dentro de las 48hs previas a la salida: 20% de retención <br>
                                    • Dentro de las 24hs previas a la salida: 30% de retención <br>
                                    <div class='section-title' style="font-size: 9px;">VENTA</div>
                                    <div class='box' style="font-size: 8px;">
                                        <strong>Fecha de emisión:</strong>
                                        {{ $ticket->sale->sale_date->format('d/m/Y H:i') }}<br>
                                        <strong>Vendedor:</strong> {{ $ticket->sale->user->name ?? 'N/A' }}
                                    </div>
                                </div>

                            </td>

                        </tr>
                    </table>
                    <div class='barcode'>
                        BOLETO N°{{ str_pad($ticket->id, 10, '0', STR_PAD_LEFT) }}
                    </div>

                    <p style="color: #6b7280; font-size: 10px; text-align: center;">
                        <strong>IMPORTANTE:</strong>
                        Presentar este boleto al momento del abordaje.
                        Conserve este documento durante todo el viaje.
                    </p>
                </div>
            @endforeach
        </div>
    @endforeach

</body>

</html>
