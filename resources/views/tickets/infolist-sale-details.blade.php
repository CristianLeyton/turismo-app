{{-- Tarjeta "Detalles de venta" del infolist del boleto --}}
@php
    /* Mismo criterio que infolist-summary-header: $record inyectado al incluir
 la vista fuera del infolist; fallback al ViewEntry con $getRecord(). */
    $record = $record ?? null;
    if (!$record && isset($getRecord) && is_callable($getRecord)) {
        $record = $getRecord();
    }

    $sale = $record?->sale;
    $methodLabel = $record ? \App\Models\PaymentMethod::label($record->payment_method) : '—';
    $methodBadge = $record
        ? \App\Models\PaymentMethod::badgeClasses($record->payment_method)
        : 'bg-gray-500/10 text-gray-600 dark:text-gray-300';
    // Cada boleto tiene su propio precio, también la vuelta.
    $price = (float) ($record?->price ?? 0);
    // En un ida y vuelta con los dos tramos vigentes, además el total del pasaje.
    $passage = $record?->passageTickets();
    $passageTotal = $passage && $passage->count() === 2 ? (float) $passage->sum(fn ($leg) => (float) $leg->price) : null;
@endphp

<h2 class="text-2xl font-bold mb-4">Detalles de venta</h2>

<div class="rounded-xl border p-5 bg-white dark:bg-gray-900 border-gray-200 dark:border-gray-700 mb-4">
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">

        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">N° Venta</div>
            <div class="text-base font-semibold text-gray-900 dark:text-gray-100">
                {{ $sale?->id ?? '—' }}
            </div>
        </div>

        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Fecha de venta</div>
            <div class="text-base font-semibold text-gray-900 dark:text-gray-100">
                {{ $sale?->sale_date ? \Carbon\Carbon::parse($sale->sale_date)->format('d/m/Y H:i') : '—' }}
            </div>
        </div>

        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Precio</div>
            <div class="text-base font-semibold text-primary-600 dark:text-primary-400">
                ${{ number_format($price, 0, ',', '.') }}
            </div>
            @if ($passageTotal !== null)
                <div class="text-xs text-gray-500 dark:text-gray-400">
                    Ida y vuelta: ${{ number_format($passageTotal, 0, ',', '.') }}
                </div>
            @endif
        </div>

        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Método de pago</div>
            <div class="text-base font-semibold">
                <span class="inline-block px-2 py-0.5 rounded text-xs font-semibold {{ $methodBadge }}">
                    {{ $methodLabel }}
                </span>
            </div>
        </div>

        <div>
            <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Vendedor</div>
            <div class="text-base font-semibold text-gray-900 dark:text-gray-100">
                {{ $sale?->user?->name ?? '—' }}
            </div>
        </div>
    </div>

    @if (filled($record?->observation) && \App\Models\Setting::observacionesActivas())
        {{-- Observación interna: nunca va en el PDF del pasajero. --}}
        <div
            class="mt-4 rounded-lg border-l-4 border-amber-400 bg-amber-50 px-4 py-3 dark:border-amber-500 dark:bg-amber-900/20">
            <div class="text-xs uppercase tracking-wide text-amber-800 dark:text-amber-300">Observación</div>
            <div class="mt-1 text-sm break-words whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $record->observation }}</div>
        </div>
    @endif
</div>
