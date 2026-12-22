# Cómo incluir las dos migraciones de la fase D en la instalación de la demo

Fecha: 2026-12-20. Solo documentación: **no se tocó** `E:\laragon\www\salon-demo-202612\installer` ni ninguna otra carpeta de `E:\`. Lo que se afirma del instalador sale de **leerlo en modo solo lectura** (`README.md`, `scripts/install-core.ps1`, `scripts/build-stage.ps1`, `sql/`), y de `docs/DEMO_05_INSTALACION_ESQUEMA.md` y `docs/DEMO_05_R1_RECUPERACION.md`.

## 1. Qué hay que incluir

| Migración | Tabla | Notas |
|---|---|---|
| `2026_12_21_000001_create_bitacora_acciones.php` | `bitacora_acciones` | Bitácora inmutable (sin `updated_at`). 2 claves foráneas a `users` (`usuario_id`, `autorizado_por`) y 5 índices. |
| `2026_12_21_000002_create_accion_autorizadores.php` | `accion_autorizadores` | Delegados por acción. 2 claves foráneas a `users` (`user_id`, `creado_por`) y una única `(accion, user_id)`. **Nace vacía:** solo Álvaro autoriza hasta que él delegue en `/autorizaciones`. |

Las dos son aditivas e idempotentes (`if (Schema::hasTable(...)) return;`), no tocan datos y no llevan seeder. Las acciones nuevas de la bitácora (`periodo.cierre`, `inventario.precio`, `servicio.*`, `usuario.*`) **no necesitan migración**: `bitacora_acciones.accion` es un texto y el catálogo vive en `config/bitacora.php`.

Dependen de que `users` exista (ya está en cualquier instalación).

## 2. Cómo instala hoy el `.exe` (verificado leyendo, sin ejecutar)

El instalador **no corre `php artisan migrate`**. `scripts/install-core.ps1` hace, en este orden:

1. Crea la base `salon_erp_prod` y un usuario temporal `salon_installer` con DDL+DML.
2. **Importa un volcado fijo**, `installer/sql/salon_pilot_structure.sql` (volcado `mysqldump` de `salon_demo_202612`, MySQL 8.4.3, 93 tablas). `build-stage.ps1` lo copia a `stage/schema/` y exige que su SHA-256 coincida con `$ExpectedSchemaHash` (`AE588E83…3315`).
3. Comprueba **exactamente 93 tablas** y **exactamente 166 claves foráneas**; si no, aborta con `exit 1`.
4. Revoca y elimina `salon_installer`; crea `salon_app` con solo `SELECT, INSERT, UPDATE, DELETE` sobre `salon_erp_prod` (sin DDL).
5. `key:generate`, `db:seed --class=DatabaseSeeder`, `salon:propietario --pin=…` (deja al propietario con PIN, que las acciones con PIN de autorizador necesitan), cachés y `verify_seed_counts.sql`.

Consecuencia: **si el `.exe` se reconstruye con el código actual sin tocar el volcado, la app instalada no tiene `bitacora_acciones` y falla en la primera acción que registra** (abrir caja, anular, eliminar producto…). Las migraciones no se aplican solas.

## 3. Camino A: instalaciones nuevas (reconstruir el `.exe`)

Se hace cuando se decida cómo construir el instalador desde el principal (decisión pendiente, `CLAUDE.md`). Pasos, en orden:

1. **Aplicar las dos migraciones a la base de la que sale el volcado** (`salon_demo_202612` en el laboratorio), con la cuenta estructural y la ventana de permisos del procedimiento DEMO-05 (`docs/demo-05/`: desbloquear la cuenta estructural, ejecutar, y volver a ejecutar `03-close-schema-account.sql`). Como `php artisan migrate` se detiene en la migración 8 (guarda de `salon_erp_test`), usar solo las dos rutas:
   `php artisan migrate --path=database/migrations/2026_12_21_000001_create_bitacora_acciones.php --force`
   `php artisan migrate --path=database/migrations/2026_12_21_000002_create_accion_autorizadores.php --force`
   (Equivalente sin artisan: ejecutar el DDL de las dos migraciones desde HeidiSQL con la cuenta estructural.)
2. **Volver a generar `salon_pilot_structure.sql`** con el mismo método del original (`mysqldump --no-data` de esa base) y comprobar con `SHOW TABLES` que hay **95 tablas**.
3. **Actualizar las tres constantes que acopla el instalador al volcado:** el hash `$ExpectedSchemaHash` de `build-stage.ps1`, el `93` de `install-core.ps1` (tablas) y el `166` (claves foráneas).
   - Tablas: 93 → **95**.
   - Claves foráneas: 166 → **170** (+2 de `bitacora_acciones`, +2 de `accion_autorizadores`). *Cifra calculada desde las migraciones, no medida:* confirmarla con `information_schema.TABLE_CONSTRAINTS` sobre la base antes de fijarla.
4. Revisar `verify_seed_counts.sql`: solo cuenta catálogos sembrados; las dos tablas nuevas **deben quedar vacías** (0 filas) tras instalar. Conviene agregar dos comprobaciones de existencia (`information_schema.TABLES`) para que una instalación sin ellas falle en la auditoría y no en producción.
5. Reconstruir con `build-stage.ps1` y compilar con Inno Setup; probar en una máquina limpia.

## 4. Camino B: equipos que ya tienen la demo instalada

El volcado no se reaplica a una base con datos. Para cada equipo:

1. **Respaldo** de la base antes de empezar (`/backups` del sistema, o `mysqldump`). Sin respaldo no se continúa.
2. Instalar el código nuevo (la bitácora lo necesita) y **antes de reiniciar el servicio** aplicar el DDL de las dos migraciones con una cuenta que tenga `CREATE`, `INDEX` y `REFERENCES` sobre la base. La cuenta de la app (`salon_app`) solo tiene `SELECT/INSERT/UPDATE/DELETE` y **no sirve**: usar `root` o una cuenta estructural temporal, y revocarla al terminar (mismo cuidado que `03-close-schema-account.sql`).
3. Aplicar con `php artisan migrate --path=…` (las dos rutas del paso A.1) o con el DDL equivalente. Ambas son idempotentes: repetirlas no daña nada.
4. Verificar con solo `SELECT`:
   - `SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '<base>' AND TABLE_NAME IN ('bitacora_acciones','accion_autorizadores');` → **2**.
   - `SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = '<base>' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND TABLE_NAME IN ('bitacora_acciones','accion_autorizadores');` → **4**.
   - `SELECT COUNT(*) FROM accion_autorizadores;` → **0**.
5. Prueba funcional mínima: abrir caja con el PIN de Álvaro y comprobar que `/` → Movimientos → Bitácora muestra la apertura.
6. **No se revierte con `down()` si la bitácora ya tiene filas.** `bitacora_acciones` es un registro de auditoría: no se borra. Si algo falla antes del primer uso, `down()` de las dos migraciones es seguro porque las tablas están vacías.

## 5. No verificado

- **Si la tabla `migrations` de las instalaciones de la demo registra las migraciones** (ya figuraba como no verificado en `PLAN-ACTIVO.md`, fase de entrega, punto 1). El instalador importa el volcado y no migra; si no hay registro, `php artisan migrate` sin `--path` volvería a intentar las migraciones antiguas. Por eso se aplican siempre con `--path`.
- Las cifras de 95 tablas y 170 claves foráneas: calculadas, no medidas sobre una base real.
- Que el volcado actual de `salon_pilot_structure.sql` corresponda exactamente a `salon_demo_202612` hoy (solo se leyó su cabecera).
- Nada se ejecutó: ni el instalador, ni las migraciones sobre la demo, ni el `.exe`.

## 6. Antes del primer día de uso

- Álvaro configura la delegación en `/autorizaciones` (hoy nadie más autoriza). `PLAN-ACTIVO.md`, fase de entrega, punto 5.
- Álvaro necesita **PIN** (lo fija `salon:propietario --pin`): sin él no puede autorizar abrir caja, anular, eliminar producto ni aprobar ventas y compras retenidas.

## 7. Migraciones del arqueo por sesión (2026-12-22)

Además de las de la fase D y de `2026_12_22_000001`, el volcado del instalador debe incluir `2026_12_22_000002` (columna generada `abierta_user_id` con índice único: una caja abierta por usuario), `000003` (índice único `saldos_moneda_ubicacion_unica`) y `000004` (tabla `movimientos_caja`; columnas `sesion_caja_id` en `pagos` y `sales`; columnas de conteo, herencia, retenido y reconteo en `cash_sessions`; `tasa_oficial` y `monto_nio` en `retiros_propietario`). Cambian las constantes de tablas, índices y claves foráneas que el instalador verifica (no recalculadas: el instalador es de solo lectura hasta decidir cómo construirlo). En un equipo ya instalado: cerrar todas las cajas abiertas, comprobar con `docs/consultas-caja.sql` y aplicar las tres con `--path`, en orden. **Antes de operar, cargar los saldos iniciales de bancos y cajas, o los pagos se rechazarán** (`PLAN-ACTIVO.md`, fase de entrega, punto 7).
