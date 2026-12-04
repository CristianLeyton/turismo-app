# Tareas

## 1. Opción `--marcar-manuales` en el reparto

- [x] 1.1 Agregar a `SplitTicketPrices` la opción `--marcar-manuales`. Con la opción, después de repartir y antes de la foto de totales de después, el comando cuenta y marca como "manual" todos los boletos sin modo, incluidos los eliminados. Usa una sola consulta (`withTrashed()->whereNull('price_mode')`, `toBase()->update`), sin tocar `updated_at` y sin historial. Actualizar el docblock de la clase. Se verifica con los tests de 1.3.
- [x] 1.2 Sumar al informe la fila "Boletos sin modo a marcar como manual", solo con la opción activa. Ajustar el mensaje final ("Listo: ...") para que nombre los boletos marcados. Se verifica con los tests de 1.3.
- [x] 1.3 En `tests/Feature/SplitTicketPricesCommandTest.php`, cubrir un test por cada escenario de la spec `ticket-leg-price`:
  - boletos sin modo (solo ida y pasaje repartido)
  - boletos con modo
  - boleto eliminado
  - pasaje excluido por métodos distintos
  - sin la opción
  - diferencia de totales, sin marcas
  - simular con la opción
  - segunda ejecución con 0
  - sin historial y con `updated_at` intacto

  Correr `php artisan test --compact tests/Feature/SplitTicketPricesCommandTest.php` en verde.

## 2. Método de pago por pasaje en "Cambiar de clase"

- [x] 2.1 En `TicketRescheduleService::resolveClassChanges()`, si hay al menos un cambio de clase cotizado y el método elegido difiere del boleto que se reprograma, aplicar el método a todos los tramos de `$ticket->passageTickets()`. Los tramos que no cambian de clase reciben una entrada solo con `payment_method` y su edición `FIELD_PAYMENT_METHOD`. Un tramo que ya tiene ese método no se toca. Se verifica con los tests de 2.3.
- [x] 2.2 Extraer el texto del aviso a `EditTicketForm::passageNoticeFor(Ticket $ticket, Collection $passage): ?string` y usarlo en `passageNotice()` y en el campo "Método de pago" de `TicketRescheduleForm`. Quitar "Si lo cambiás, cambia para todo el boleto.". Sin otro tramo vigente, el campo no lleva ayuda. Se verifica con los tests de 2.3 y con los tests de edición que ya prueban el aviso.
- [x] 2.3 En `tests/Feature/TicketRescheduleSeatClassTest.php`, cubrir los escenarios nuevos de la spec `seat-class`:
  - método nuevo en un ida y vuelta, cambiando solo la vuelta, con el historial de la ida
  - aviso del método en un ida y vuelta
  - otro tramo eliminado
  - método sin cambiar en un pasaje anterior con métodos distintos

  Mantener `test_puede_cambiar_el_metodo_de_pago_de_todo_el_boleto`. Correr `php artisan test --compact tests/Feature/TicketRescheduleSeatClassTest.php` y los tests de edición del boleto (`--filter=EditTicket`) en verde.

## 3. Documentación y archivos pendientes

- [x] 3.1 En `docs/deploy.md` §7 ("Precio por boleto: reparto..."), separar los pasos por empresa:
  - **Sofía Turismo:** `php artisan tickets:repartir-precios --simular --marcar-manuales` y después `php artisan tickets:repartir-precios --marcar-manuales`.
  - **Don Esteban:** el comando sin la opción.

  Avisar que la opción no se corre en Don Esteban y que solo se deshace con el backup. Se verifica releyendo la sección y confirmando que los comandos coinciden con la firma del comando (`php artisan tickets:repartir-precios --help`).
- [x] 3.2 Actualizar `docs/precios-de-boletos.md` con `--marcar-manuales` y con el método de pago por pasaje en "Cambiar de clase". Actualizar también su fecha de corte. Se verifica buscando las dos novedades en el archivo.
- [x] 3.3 Confirmar que la ayuda de `app/Filament/Pages/TicketSettings.php` ("Prendido, el precio se calcula solo.") quede en el commit y que ningún test use el texto viejo (`grep` de "nadie lo puede cambiar" en `tests/`).

## 4. Verificación final

- [x] 4.1 Correr `vendor/bin/pint --dirty --format agent` y la suite completa (`php artisan test --compact --parallel`) en verde.
- [x] 4.2 Correr `openspec validate correcciones-precio-por-boleto --strict` sin errores.

## Seguimiento del flujo

- Archivar el cambio con `/opsx:archive` y sincronizar las specs `ticket-leg-price` y `seat-class`.
- Mergear `precio-por-boleto` a `desarrollo` para que el equipo lo pruebe.
- Cambio futuro: consulta extra por fila en "Mis boletos" del panel de clientes y cálculo del pasaje antes de la transacción al editar.
