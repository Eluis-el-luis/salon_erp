# Bitácora: acciones, controlador y prueba

Fecha: 2026-12-22 (la tabla original es del 2026-12-20). Rama `auditoria`. Fuente: `config/bitacora.php` (catálogo), el código de cada controlador y `tests/`. La tabla se armó buscando cada clave en `app/` y en `tests/Feature` y `tests/Unit`; si cambia el catálogo, `BitacoraCoberturaRutasTest::test_cada_accion_del_catalogo_tiene_una_prueba` falla hasta que la acción tenga una prueba que la mencione.

Qué guarda cada fila de `bitacora_acciones` (inmutable): quién la pidió (`usuario_id`), quién autorizó con PIN (`autorizado_por`, `modo_autorizacion`), cuándo (`created_at`), dónde (`pantalla`, `metodo`, `ruta`, `ip`), sobre qué documento, el motivo y los valores `antes` / `despues`. Nunca guarda un PIN ni una contraseña, ni en claro ni como hash (`LogSeguro` enmascara las claves; los cambios de contraseña y PIN se guardan solo como `password_cambiada` / `pin_cambiado`).

Motivo: **si** = el servicio lo exige siempre; **cond.** = lo exige el controlador según el caso; **opc.** = se guarda si llega. PIN: de qué tipo, según `config('bitacora.pin')`.

## Las 28 acciones del catálogo

| # | Acción | Ámbito | Motivo | PIN | Dónde se registra | Prueba que la cubre |
|---|---|---|---|---|---|---|
| 1 | `venta.anular` | contable | sí | autorizador | `VentaController::anular` | `AnularVentaPorRolTest`, `AutorizacionPorAccionTest` |
| 2 | `producto.eliminar` | operativo | sí | autorizador | `InventarioController::destroy` | `EliminarProductoTest` |
| 3 | `descuento.manual` | operativo | sí | autorizador (Álvaro exento) | `VentaController` (`store`, `facturarCita`) | `DescuentoManualTest` |
| 4 | `caja.abrir` | operativo | opc. | autorizador (también Álvaro) | `CajaController::open` | `CajaAperturaCierreBitacoraTest` |
| 5 | `caja.cerrar` | contable | cond. (con diferencia) | propio o autorizador | `CajaController::close`, **incluida la rama de fondo prospectivo** | `CajaAperturaCierreBitacoraTest` |
| 6 | `caja_chica.gasto` | contable | opc. | autorizador | `CajaChicaController::store` | `CajaChicaPorRolTest` |
| 7 | `aprobacion.venta` | operativo | cond. (rechazo) | autorizador | `AprobacionController` (aprobar y rechazar venta) | `AprobacionBitacoraTest` |
| 8 | `aprobacion.compra` | operativo | cond. (rechazo) | autorizador | `AprobacionController` (aprobar y rechazar compra) | `AprobacionCompraBitacoraTest` |
| 9 | `asiento.manual` | contable | sí | no | `AsientoManualController::store` | `AsientoManualBitacoraTest` |
| 10 | `asiento.reversar` | contable | sí | no | `AsientoManualController::reversar` | `AsientoManualBitacoraTest` |
| 11 | `inventario.merma` | operativo | sí | no | `MermaController::store` | `MermaAperturaBitacoraTest` |
| 12 | `inventario.apertura` | operativo | sí | no | `InventarioController::registrarApertura` | `MermaAperturaBitacoraTest` |
| 13 | `periodo.cierre` | contable | sí | no | `PeriodoContableController::cierreFiscal` | `PeriodoCierreBitacoraTest` |
| 14 | `inventario.precio` | operativo | cond. (cambio) | no | `InventarioController::store` y `update` | `PrecioInventarioBitacoraTest` |
| 15 | `servicio.precio` | operativo | cond. (cambio) | no | `ServicioController::store` y `update` (precio base y variantes) | `ServicioBitacoraTest` |
| 16 | `servicio.eliminar` | operativo | sí | **autorizador (también Álvaro)** | `ServicioController::destroy` | `ServicioBitacoraTest`, `EliminarServicioPinTest` (2026-12-22) |
| 17 | `servicio.formula` | operativo | opc. | no | `FormulaController` (`store`, `update`, `destroy`) | `ServicioBitacoraTest` |
| 18 | `usuario.crear` | operativo | opc. | no | `EmpleadoController::store` | `UsuarioBitacoraTest` |
| 19 | `usuario.editar` | operativo | cond. (rol, correo, sueldo, comisiones, contraseña, PIN) | no | `EmpleadoController::update`; **también** `PortalColaboradorController::updatePassword` (cambio de la propia contraseña, sin motivo) | `UsuarioBitacoraTest`, `PortalPasswordTest` (2026-12-22) |
| 20 | `usuario.baja` | operativo | sí | no | `EmpleadoController::destroy` | `UsuarioBitacoraTest` |
| 21 | `cita.estado` | operativo | opc. | no | `AgendaService` (vía `CitaController`) | `AgendaPorRolTest`, `BitacoraAccionTest` |
| 22 | `autorizadores.editar` | operativo | opc. | no (ruta solo `alvaro`) | `AutorizacionController::update` | `AutorizacionesPorRolTest` |
| 23 | `nomina.anular` | contable | sí | no | `NominaController::anular` (en la misma transacción que `NominaService::anular`) | `NominaAnularBitacoraTest` (2026-12-22) |
| 24 | `adelanto.revertir` | contable | sí | no | `AdelantoController::destroy` | `AdelantoRevertirBitacoraTest` (2026-12-22) |
| 25 | `banco.conciliacion` | contable | opc. (las observaciones) | no | `BancoController::guardarConciliacion` (antes del `commit`) | `BancoConciliacionBitacoraTest` (2026-12-22) |
| 26 | `tasa.oficial` | contable | opc. | no | `MesaCambioController::registrarTasaOficial` | `TasaOficialBitacoraTest` (2026-12-22) |
| 27 | `proveedor.cambio` | operativo | cond. (la baja) | no | `ProveedorController` (`store`, `update`, `destroy`) | `ProveedorBitacoraTest` (2026-12-22) |
| 28 | `catalogo.cuenta` | contable | cond. (editar y eliminar) | no | `CuentaContableController` (`store`, `update`, `destroy`, `importar`) con el gancho `$auditar` de `AccountIntegrityService::save/remove` | `CatalogoCuentaBitacoraTest` (2026-12-22) |

Las pruebas nuevas comprueban, por acción: sin motivo o con motivo corto no se guarda nada y no queda fila; con motivo queda la fila con antes y después; si falla la bitácora se revierte la operación completa; y que cada una falla contra el controlador anterior.

## Cobertura de rutas de escritura

`tests/Feature/Permisos/BitacoraCoberturaRutasTest.php` recorre todas las rutas `POST`, `PUT`, `PATCH` y `DELETE` de **contabilidad**, **inventario**, **caja**, **nómina** y **usuarios** (prefijos en la constante `ALCANCE`) y exige que cada una esté en:

- `INSTRUMENTADAS`: con la acción del catálogo que registra. Se comprueba que la acción exista en `config/bitacora.php` y que el archivo del controlador la mencione y use `BitacoraService`. **Límite:** la comprobación es por archivo, no prueba que el camino se ejecute; eso lo hacen las pruebas por acción de la tabla.
- `EXCEPCIONES`: con tipo (`documento`, `sin_efecto` o `pendiente`) y justificación de al menos 40 caracteres.

Una ruta nueva sin clasificar, una entrada que ya no corresponde a una ruta, o una acción del catálogo que ninguna prueba mencione, hacen fallar la prueba. En total se recorren 63 rutas de escritura: **40 instrumentadas** y 23 exceptuadas (13 de tipo `documento`, 6 `sin_efecto` y **4 `pendiente`**). El 2026-12-20 eran 28 instrumentadas y 16 pendientes.

### Huecos pendientes (tipo `pendiente`: 4 rutas sin rastro en la bitácora)

El 2026-12-22 se cerraron 12 de las 16 rutas pendientes (nómina anular, adelantos, conciliación, tasa oficial, proveedores ×3, catálogo ×4 y la contraseña del portal). Quedan estas, con la recomendación de cada una:

| Ruta | Qué falta | Recomendación |
|---|---|---|
| `POST contabilidad/politicas/ensayo/{target}/{action}` | Solo opera en modo ensayo (exige la identidad SQL de ensayo); sin bitácora. | **Dejarla.** Se decide junto con el código de modo prueba (PLAN-ACTIVO, fase de entrega, punto 2): si ese modo se elimina, la ruta se va con él; si algún día opera en producción, instrumentarla como contable con motivo obligatorio. |
| `POST nomina/estructuras` | Crear una estructura salarial no deja rastro. | **Instrumentar** como `nomina.estructura` (operativo, motivo opcional en el alta): la estructura decide cómo se calcula la nómina siguiente. Costo bajo (un controlador, rutas de `admin` y `alvaro`). |
| `POST nomina/estructuras/{id}/toggle` | Activar o desactivar una estructura no deja rastro. | **Instrumentar** con la misma acción, **motivo obligatorio** al desactivar: apagar una estructura cambia el neto de la próxima corrida. |
| `POST rrhh/propinas` | El registro de propinas (custodia `1.1.1.3` / `2.1.6`) no queda en la bitácora; la `Propina` no guarda quién la registró. | El asiento sí guarda `usuario_id` (`contabilizarRegistroPropinas`, con `auth()->id() ?? 1`): **reclasificar como `documento`** o, mejor, guardar el registrador en `Propina` y/o instrumentar `propina.registrar`. Revisar el `?? 1` (ver abajo). |

Las otras 19 exceptuadas son de tipo `documento` (la operación crea un documento o asiento inmutable con el actor, que se corrige solo con reversión: gasto contable, retiros, depósitos y transferencias bancarias, abonos a proveedores, compras, cobros, nómina procesada, mesa de cambio, adelantos) o `sin_efecto` (período vacío, categoría de servicios, vista previa de nómina y `api/items`, que es un esqueleto vacío). Cada justificación está en el archivo de la prueba.

### Observaciones de esta tanda (2026-12-22)

- **Asientos de adelantos con número `CXC-<time()>`:** dos movimientos de adelanto dentro del mismo segundo chocan con la restricción única de `asientos_contables.numero_asiento` (500 y rollback completo). Pasa también al revertir un movimiento recién creado. Las pruebas de adelantos lo evitan renumerando; el defecto está sin corregir (ver `PLAN-ACTIVO.md`).
- **`auth()->id() ?? 1`:** `BancoController::guardarConciliacion` y `ContabilidadService` (propinas, entre otros) atribuyen a un usuario `1` cuando no hay sesión. En una petición web no ocurre (la ruta exige sesión), pero atribuiría a un usuario ajeno en un comando o cola. No se tocó.
- **`CajaController::open` no impide abrir una segunda sesión** del mismo usuario (solo bloquea el fondo prospectivo); `close()` cierra una con `firstOrFail`. Visto en `salon_erp`: las sesiones 5 y 6 del usuario 3 se abrieron con 2 s de diferencia.

## Decisiones tomadas

- **Costo de inventario:** no tiene edición directa; lo dicta el ledger y cambia solo por compras, mermas y apertura de kárdex, que ya tienen documento y bitácora. Lo que se instrumentó es el **precio de venta** (`precio_c`, `precio_usd`).
- **Alta frente a cambio:** el alta de un artículo, servicio, usuario, proveedor o cuenta se registra sin exigir motivo; un cambio de precio, rol, correo, sueldo, comisiones, contraseña o PIN sí lo exige, y editar o eliminar una cuenta del catálogo también. Cambiar solo el nombre o el teléfono de un usuario se registra sin motivo. **Editar un proveedor (incluidas las condiciones de crédito) no exige motivo**; sí la baja.
- **Baja de servicio con PIN (2026-12-22, a pedido del propietario):** `servicio.eliminar` exige el PIN de un autorizador (también Álvaro teclea el suyo), igual que eliminar un producto, además del motivo. `autorizarAccion` se llama antes de la transacción; el 422 del PIN se responde en JSON a mano porque `/servicios` no está en `shouldRenderJsonWhen`.
- **Reversión de adelantos:** la reversión queda vinculada al original por `advances.reversa_de_id` (única, con clave foránea) y no se revierte dos veces ni se revierte una reversión; también reconoce las reversiones antiguas por su descripción (`REVERSIÓN AUTOMÁTICA MOV. #id`). Migración `2026_12_22_000001_add_reversa_de_to_advances` (idempotente, reversible): **se aplicó solo en `salon_erp_test`**; en `salon_erp` y en la demo se aplica con `--path` (ver `PLAN-ACTIVO.md`).
- **Contraseña del portal (`POST /portal/perfil/password`):** exige la contraseña actual (5 intentos por minuto), una nueva de 8+ caracteres confirmada y distinta; solo cambia la del usuario con sesión cuyo token de portal coincide; en la bitácora solo queda `password_cambiada` (acción `usuario.editar`). No invalida las demás sesiones ni tokens del portal (mejora posible).
- **Los formularios piden el motivo y el PIN con el diálogo único del sistema** (`window.Dialogo`, `resources/js/dialogo.js`), que reemplazó a `prompt()`, `confirm()`, `alert()` y a los modales sueltos de confirmación y PIN (2026-12-21). Las vistas nuevas de esta tanda (adelantos, catálogo, proveedores, servicios) usan `Dialogo.motivo` y, en servicios, el evento `open-pin`. Solo se probaron los endpoints; los diálogos no se probaron en navegador (ver "No se pudo verificar" en `PLAN-ACTIVO.md`).
