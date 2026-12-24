<?php

namespace App\Providers;

use App\Models\Clients;
use App\Models\User;
use App\Observers\UserObserver;
use App\Policies\ClientPolicy;
use App\Support\Permissions;
use App\Support\SpecialTimes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SpecialTimes::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super Administrador: bypass de todas las verificaciones de
        // autorización (policies y Gate). Debe devolver null para el resto
        // de los usuarios para que se ejecuten las policies normales.
        // Excepción: al primer administrador no lo elimina nadie, ni siquiera
        // el superadministrador (se delega en UserPolicy, que lo rechaza).
        Gate::before(function (User $user, string $ability, array $arguments = []) {
            $target = $arguments[0] ?? null;

            if (in_array($ability, ['delete', 'forceDelete'], true) && $target instanceof User && $target->isFirstAdmin()) {
                return null;
            }

            return $user->hasRole(Permissions::ROLE_SUPER) ? true : null;
        });

        // El modelo se llama Clients (plural): el autodescubrimiento de
        // policies busca App\Policies\ClientsPolicy y no lo encuentra, así
        // que la página de Clientes quedaba sin gate (Filament permite todo
        // cuando no hay policy). Se registra explícitamente para que se
        // autorice con los permisos clients.* del catálogo.
        Gate::policy(Clients::class, ClientPolicy::class);

        // Compatibilidad is_admin <=> roles (ver UserObserver).
        User::observe(UserObserver::class);

        // Resumen de totales para las tablas del clúster de dinero (Ventas y
        // Pagos). Reemplaza a las filas "Resumen" del footer: se inyecta dentro
        // del componente Livewire (TOOLBAR_AFTER) para que reaccione a los
        // filtros sin eventos extra.
        // TOOLBAR_AFTER se renderiza sin scopes en filament-tables::index, así
        // que el guard "¿en qué página estoy?" vive en el componente.
        \Filament\Support\Facades\FilamentView::registerRenderHook(
            \Filament\Tables\View\TablesRenderHook::TOOLBAR_AFTER,
            fn (): string => (new \App\View\Components\TableSummaryCard)->render()->render(),
        );

        // Botón "mes siguiente" en el encabezado del date-picker de Filament.
        // El panel del picker es wire:ignore, así que el botón inyectado en el
        // DOM no entra en conflicto con el morph de Livewire; el click muta
        // focusedMonth del componente Alpine y el propio picker recalcula
        // focusedDate (incluyendo el paso de diciembre a enero).
        \Filament\Support\Facades\FilamentView::registerRenderHook(
            \Filament\View\PanelsRenderHook::SCRIPTS_AFTER,
            fn (): \Illuminate\Contracts\View\View => view('filament.date-picker-next-month'),
        );
    }
}
