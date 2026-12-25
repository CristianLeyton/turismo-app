# Cómo desplegar a producción

> Procedimiento para llevar los cambios del panel a producción (Hostinger:
> `/home/u791829980/domains/expressosofiaturismo.com.ar/public_html/panel`).
> Es una checklist, no una guía de git: los pasos están en el orden en que hay
> que ejecutarlos y cada uno se puede correr más de una vez sin romper nada.

## 1. Rama que usa producción

El repo tiene varias ramas (`main`, `desarrollo`, `desarrollo-finanzas`, ...).
Antes de tocar el servidor, confirmá desde qué rama actualiza:

- Si el servidor trabaja sobre **`desarrollo`**: alcanza con pushear esa rama.
- Si el servidor trabaja sobre **`main`**: hay que mergear `desarrollo` en
  `main` y pushear `main`. Ojo: `main` puede estar desactualizado respecto de
  `desarrollo` (revisar con `git log --oneline main..desarrollo`).

## 2. Antes de salir (en local)

```bash
php artisan test        # suite completa en verde
vendor/bin/pint --test  # estilo sin novedades propias
git push
```

## 3. En producción (orden exacto)

Conectado por SSH al hosting:

```bash
cd /home/u791829980/domains/expressosofiaturismo.com.ar/public_html/panel

# 3.1 Backup de la base de datos ANTES de migrar (panel de Hostinger o:)
mysqldump ... > backup_antes_de_deploy.sql

# 3.2 Código
git pull                # o subir los archivos por SFTP si no hay git

# 3.3 Migraciones (imprescindible si el diff incluye database/migrations)
#     Antes, leer la sección 7 (avisos pendientes para el próximo deploy).

php artisan migrate --force

o 

/opt/alt/php84/usr/bin/php artisan migrate

# 3.4 Permisos (imprescindible si cambió app/Support/Permissions.php)
php artisan permissions:sync

o

/opt/alt/php84/usr/bin/php artisan permissions:sync

# 3.5 Assets del frontend (public/build NO viaja en git: se compila en el server)
npm ci && npm run build

# 3.6 Cachés
php artisan optimize:clear && php artisan optimize
/opt/alt/php84/usr/bin/php artisan optimize:clear && /opt/alt/php84/usr/bin/php artisan optimize
```

El cron de `app:cleanup-expired-reservations` ya está configurado en el
hosting y no cambia con los deploys (ver README).

## 4. Qué revisar según qué cambió en el diff

| Qué cambió en el commit | Paso obligatorio |
| --- | --- |
| `database/migrations/*` | `php artisan migrate --force` |
| `app/Support/Permissions.php` | `php artisan permissions:sync` (solo agrega, no revoca) |
| `resources/**` o `app/**` (clases nuevas en blades/tema) | `npm ci && npm run build` (tema Filament con Tailwind) |
| `composer.json` / `composer.lock` | `composer install --no-dev --optimize-autoloader` |
| `package.json` / `package-lock.json` | `npm ci && npm run build` |
| `.env.example` | Comparar con el `.env` del servidor y agregar las variables nuevas |
| `routes/*.php` o `bootstrap/app.php` | `php artisan route:clear` (lo incluye `optimize:clear` del paso 3.6). Si las rutas quedan cacheadas, el servidor sigue con las viejas: por ejemplo, sin el `auth` nuevo |

Si no cambió nada de la tabla, ese paso se puede saltear.

## 5. Post-deploy: verificación

- [ ] Entrar al panel con una cuenta normal (no solo superusuario).
- [ ] Abrir el módulo que cambió y probar el flujo de punta a punta.
- [ ] Revisar `storage/logs/laravel.log` (no debería haber errores nuevos).
- [ ] Si se agregó una feature "por bandera" (permiso que ningún rol trae por
      defecto, p. ej. `tickets.edit`): otorgarla desde la matriz de Roles y
      configurar su setting si tiene (p. ej. "Pedir contraseña al editar
      boletos" en Configuración).

## 6. Cambiar las horas de un servicio en una fecha

Para un feriado o una víspera: cambia las horas de un horario **solo ese día**.
No toca las horas habituales ni los boletos; los ya vendidos muestran la hora
nueva al volver a abrirlos.

**Desde el panel:** Configuración > Destinos > Horas especiales > "Cargar horas". Se
elige fecha y servicio y se cambia la salida: las demás paradas se mueven solas. Después
se corrige la que haga falta y se revisa antes de guardar. "Pasajeros a avisar" lista a quienes ya
tienen boleto y "Volver a las habituales" deshace la carga.

La sección solo la ve quien tiene el permiso "Cambiar horas de una fecha" (módulo
Horarios de la matriz de roles). Tras desplegarla hay que correr `permissions:sync`:
queda apagado para todos los roles salvo Super Administrador.

**Por comando**, con los mismos datos y reglas. El segundo argumento es el id del
horario, y las horas se calculan siempre desde las habituales (repetirlo no las
corre dos veces).

```bash
# 1. Simular: muestra las horas de antes y de después y los pasajeros a avisar.
php artisan horarios:especiales 2026-12-31 6 --minutos=-150 --parada="Gral. Güemes=14:45" --simular

# 2. Si está bien, el mismo comando sin --simular.
php artisan horarios:especiales 2026-12-31 6 --minutos=-150 --parada="Gral. Güemes=14:45"

# Volver a las horas habituales.
php artisan horarios:especiales 2026-12-31 6 --deshacer
```

En Hostinger, con `/opt/alt/php84/usr/bin/php`. Los boletos impresos y los PDF ya
descargados conservan la hora vieja: hay que avisar a los pasajeros del listado.
Necesita la migración `create_schedule_special_times_table`: sin la tabla, los
viajes y la venta fallan, así que el deploy va con `php artisan down` hasta migrar.

## 7. Avisos para el próximo deploy

### Precio por boleto: reparto de los pasajes de ida y vuelta

Desde este cambio cada boleto guarda su propio precio: en un ida y vuelta, la
vuelta deja de valer $0. Las ventas nuevas ya se emiten así. Los pasajes
vendidos antes se reparten con un comando aparte, **después** de migrar, en
cada empresa:

```bash
# 1. Backup (paso 3.1) y migración (paso 3.3): solo agrega la columna
#    tickets.price_before_split, no toca ningún boleto.
php artisan migrate --force
```

Los pasos 2 y 3 cambian según la empresa:

**Sofía Turismo** (carga los precios a mano y nunca prendió el precio fijo):

```bash
# 2. Simulación: además del reparto, informa cuántos boletos "sin modo" se
#    marcarían como manuales. No modifica nada.
php artisan tickets:repartir-precios --simular --marcar-manuales

# 3. Si el informe dice "Totales ... idénticos", aplicar.
php artisan tickets:repartir-precios --marcar-manuales
```

**Don Esteban** (usa el precio fijo; alternó entre manual y fijo):

```bash
# 2. Simulación: informa cuántos pasajes se reparten, cuántos se excluyen y por
#    qué, y si los totales de ventas quedan idénticos. No modifica nada.
php artisan tickets:repartir-precios --simular

# 3. Si el informe dice "Totales ... idénticos", aplicar el reparto.
php artisan tickets:repartir-precios
```

- `--marcar-manuales` pasa a "manual" todos los boletos sin modo de precio
  (los vendidos antes de este cambio), también los eliminados. No cambia
  ningún precio ni deja historial. Así, si Sofía algún día prende el precio
  fijo, esos boletos siguen editables y el menor no ajusta un seguro que no
  se cobró.
- **No correr `--marcar-manuales` en Don Esteban.** Desbloquearía el precio de
  todos sus boletos viejos, y después no hay forma de saber cuáles no tenían
  modo: solo se deshace restaurando el backup del paso 3.1. Sin la opción, sus
  boletos sin modo se siguen tratando como vendidos con precio fijo.
- Las marcas van en la misma transacción que el reparto: si algún total
  cambia, no queda nada repartido ni marcado.
- El comando no cambia ningún total: lo verifica por venta y por vendedor, día
  y método de pago, y si algo difiere en un centavo deshace todo.
- No toca los pasajes con un tramo eliminado, con métodos de pago distintos en
  la ida y la vuelta, con la vuelta con precio ni de ventas eliminadas: quedan
  con la ida con todo el precio y la vuelta en $0.
- Cada boleto repartido deja en su historial el cambio de precio a nombre del
  Super Administrador (usuario 1). Si ese usuario no existe, el comando se
  corta sin modificar nada.
- Se puede correr más de una vez: lo ya repartido no se vuelve a tocar. El
  precio original queda en `tickets.price_before_split`.
- Entre la migración y el paso 3, la vuelta de los pasajes viejos sigue
  mostrando $0. No es un error.

### Clases de asiento

Agrega el catálogo de clases de asiento (planta alta, planta baja, etc.), la
clase de cada asiento y la clase registrada en cada boleto, y borra la columna
`seats.seat_type`, que ninguna pantalla usaba. Mientras nadie cree clases, todo
cobra y se ve como antes. Ningún boleto ni venta existente se modifica.

Hacerlo **en un horario de poco movimiento** y en este orden, en cada empresa:

```bash
# 1. Modo mantenimiento: entre traer el código y migrar, el código nuevo ya
#    busca columnas que todavía no existen y una venta daría error.
php artisan down

# 2. Backup (paso 3.1) y código (paso 3.2).

# 3. Migración: crea seat_classes, agrega las columnas de clase (vacías) y
#    borra seats.seat_type.
php artisan migrate --force

# 4. Assets (el selector y el diseñador tienen clases nuevas de Tailwind).
npm ci && npm run build

# 5. Cachés.
php artisan optimize:clear && php artisan optimize

# 6. Salir del modo mantenimiento.
php artisan up
```

- No hay permisos nuevos: las clases se manejan con "editar colectivos"
  (`buses.update`), el mismo permiso del diseñador de asientos.
- Verificación: comparar los totales de Ventas por vendedor y método de un día
  antes y después (deben ser idénticos) y hacer una venta de prueba: tiene que
  cobrar lo mismo que antes.
- Para empezar a usar las clases, en este orden: crear las clases en
  Colectivos > Clases de asiento, cargar su precio en Parámetros > Venta (una
  columna por clase en cada período) y recién después pintar los asientos en
  el diseñador (modo "Clase"). Con el precio fijo prendido, el diseñador no
  deja guardar una clase sin precio.
- Rollback: revertir el código y `php artisan migrate:rollback --step=3`. El
  `down()` recrea `seat_type` con "normal" en todos los asientos.
