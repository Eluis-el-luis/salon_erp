# Bitácora: acciones, controlador y prueba

Fecha: 2026-12-20. Rama `auditoria`. Fuente: `config/bitacora.php` (catálogo), el código de cada controlador y `tests/`. La tabla se armó buscando cada clave en `app/` y en `tests/Feature` y `tests/Unit`; si cambia el catálogo, `BitacoraCoberturaRutasTest::test_cada_accion_del_catalogo_tiene_una_prueba` falla hasta que la acción tenga una prueba que la mencione.

Qué guarda cada fila de `bitacora_acciones` (inmutable): quién la pidió (`usuario_id`), quién autorizó con PIN (`autorizado_por`, `modo_autorizacion`), cuándo (`created_at`), dónde (`pantalla`, `metodo`, `ruta`, `ip`), sobre qué documento, el motivo y los valores `antes` / `despues`. Nunca guarda un PIN ni una contraseña, ni en claro ni como hash (`LogSeguro` enmascara las claves; los cambios de contraseña y PIN se guardan solo como `password_cambiada` / `pin_cambiado`).

Motivo: **si** = el servicio lo exige siempre; **cond.** = lo exige el controlador según el caso; **opc.** = se guarda si llega. PIN: de qué tipo, según `config('bitacora.pin')`.

## Las 22 acciones del catálogo

| # | Acción | Ámbito | Motivo | PIN | Dónde se registra | Prueba que la cubre |
|---|---|---|---|---|---|---|
| 1 | `venta.anular` | contable | sí | autorizador | `VentaController::anular` | `AnularVentaPorRolTest`, `AutorizacionPorAccionTest` |
| 2 | `producto.eliminar` | operativo | sí | autorizador | `InventarioController::destroy` | `EliminarProductoTest` |
| 3 | `descuento.manual` | operativo | sí | autorizador (Álvaro exento) | `VentaController` (`store`, `facturarCita`) | `DescuentoManualTest` |
| 4 | `caja.abrir` | operativo | opc. | autorizador (también Álvaro) | `CajaController::open` | `CajaAperturaCierreBitacoraTest` |
| 5 | `caja.cerrar` | contable | cond. (con diferencia) | propio o autorizador | `CajaController::close`, **incluida la rama de fondo prospectivo** | `CajaAperturaCierreBitacoraTest` |
| 6 | `caja_chica.gasto` | contable | opc. | autorizador | `CajaChicaController::store` | `CajaChicaPorRolTest` |
| 7 | `aprobacion.venta` | operativo | cond. (rechazo) | autorizador | `AprobacionController` (aprobar y rechazar venta) | `AprobacionBitacoraTest` |
| 8 | `aprobacion.compra` | operativo | cond. (rechazo) | autorizador | `AprobacionController` (aprobar y rechazar compra) | `AprobacionCompraBitacoraTest` (nueva) |
| 9 | `asiento.manual` | contable | sí | no | `AsientoManualController::store` | `AsientoManualBitacoraTest` |
| 10 | `asiento.reversar` | contable | sí | no | `AsientoManualController::reversar` | `AsientoManualBitacoraTest` |
| 11 | `inventario.merma` | operativo | sí | no | `MermaController::store` | `MermaAperturaBitacoraTest` |
| 12 | `inventario.apertura` | operativo | sí | no | `InventarioController::registrarApertura` | `MermaAperturaBitacoraTest` |
| 13 | `periodo.cierre` | contable | sí | no | `PeriodoContableController::cierreFiscal` | `PeriodoCierreBitacoraTest` (nueva) |
| 14 | `inventario.precio` | operativo | cond. (cambio) | no | `InventarioController::store` y `update` | `PrecioInventarioBitacoraTest` (nueva) |
| 15 | `servicio.precio` | operativo | cond. (cambio) | no | `ServicioController::store` y `update` (precio base y variantes) | `ServicioBitacoraTest` (nueva) |
| 16 | `servicio.eliminar` | operativo | sí | no (ver decisión pendiente) | `ServicioController::destroy` | `ServicioBitacoraTest` (nueva) |
| 17 | `servicio.formula` | operativo | opc. | no | `FormulaController` (`store`, `update`, `destroy`) | `ServicioBitacoraTest` (nueva) |
| 18 | `usuario.crear` | operativo | opc. | no | `EmpleadoController::store` | `UsuarioBitacoraTest` (nueva) |
| 19 | `usuario.editar` | operativo | cond. (rol, correo, sueldo, comisiones, contraseña, PIN) | no | `EmpleadoController::update` | `UsuarioBitacoraTest` (nueva) |
| 20 | `usuario.baja` | operativo | sí | no | `EmpleadoController::destroy` | `UsuarioBitacoraTest` (nueva) |
| 21 | `cita.estado` | operativo | opc. | no | `AgendaService` (vía `CitaController`) | `AgendaPorRolTest`, `BitacoraAccionTest` |
| 22 | `autorizadores.editar` | operativo | opc. | no (ruta solo `alvaro`) | `AutorizacionController::update` | `AutorizacionesPorRolTest` |

Las pruebas nuevas comprueban, por acción: sin motivo o con motivo corto no se guarda nada y no queda fila; con motivo queda la fila con antes y después; si falla la bitácora se revierte la operación completa; y que cada una falla contra el controlador anterior.

## Cobertura de rutas de escritura

`tests/Feature/Permisos/BitacoraCoberturaRutasTest.php` recorre todas las rutas `POST`, `PUT`, `PATCH` y `DELETE` de **contabilidad**, **inventario**, **caja**, **nómina** y **usuarios** (prefijos en la constante `ALCANCE`) y exige que cada una esté en:

- `INSTRUMENTADAS`: con la acción del catálogo que registra. Se comprueba que la acción exista en `config/bitacora.php` y que el archivo del controlador la mencione y use `BitacoraService`. **Límite:** la comprobación es por archivo, no prueba que el camino se ejecute; eso lo hacen las pruebas por acción de la tabla.
- `EXCEPCIONES`: con tipo (`documento`, `sin_efecto` o `pendiente`) y justificación de al menos 40 caracteres.

Una ruta nueva sin clasificar, una entrada que ya no corresponde a una ruta, o una acción del catálogo que ninguna prueba mencione, hacen fallar la prueba. En total se recorren 63 rutas de escritura: 28 instrumentadas y 35 exceptuadas (13 de tipo `documento`, 6 `sin_efecto` y 16 `pendiente`).

### Huecos pendientes (tipo `pendiente`: 16 rutas sin rastro en la bitácora)

Son lo que la prueba deja a la vista; ninguno se instrumentó en este bloque.

| Ruta | Qué falta |
|---|---|
| `POST/PUT/DELETE catalogo`, `POST catalogo/importar` | Cambios del catálogo de cuentas sin rastro. Se instrumentan en la fase de catálogo (CLAUDE.md). |
| `POST contabilidad/politicas/ensayo/{target}/{action}` | Solo opera en modo ensayo; se decide con el código de modo prueba. |
| `POST bancos/{cuenta}/conciliacion` | No registra quién concilió ni cuándo. |
| `POST/PUT/DELETE proveedores` | Cambios de datos y condiciones de crédito sin rastro. |
| `DELETE adelantos/{id}` | Revierte un movimiento CxC sin motivo ni rastro del actor. |
| `POST mesa-cambio/tasa-oficial` | Cambia la tasa oficial sin rastro del actor. |
| `POST nomina/corrida/{id}/anular` | Guarda `motivo_anulacion` y el asiento `REV-NOM-*`, pero no quién anuló. Candidata a `nomina.anular`. |
| `POST nomina/estructuras`, `.../{id}/toggle` | Estructuras salariales sin rastro. |
| `POST rrhh/propinas` | Registro de propinas sin rastro. |
| `POST portal/perfil/password` | La ruta apunta a `PortalColaboradorController::updatePassword`, que **no existe** (daría 500). |

Las otras 19 exceptuadas son de tipo `documento` (la operación crea un documento o asiento inmutable con el actor, que se corrige solo con reversión: gasto contable, retiros, depósitos y transferencias bancarias, abonos a proveedores, compras, cobros, nómina procesada, mesa de cambio, adelantos) o `sin_efecto` (período vacío, categoría de servicios, vista previa de nómina y `api/items`, que es un esqueleto vacío). Cada justificación está en el archivo de la prueba.

## Decisiones tomadas en este bloque

- **Costo de inventario:** no tiene edición directa; lo dicta el ledger y cambia solo por compras, mermas y apertura de kárdex, que ya tienen documento y bitácora. Lo que se instrumentó es el **precio de venta** (`precio_c`, `precio_usd`).
- **Alta frente a cambio:** el alta de un artículo, servicio o usuario se registra sin exigir motivo; un cambio de precio, rol, correo, sueldo, comisiones, contraseña o PIN sí lo exige. Cambiar solo el nombre o el teléfono de un usuario se registra sin motivo.
- **Baja de servicio sin PIN:** `ServicioController::destroy` exige motivo y deja rastro, pero no PIN (la baja es lógica y el historial se conserva). **Decisión pendiente de Álvaro:** si debe exigir el PIN de un autorizador, como eliminar un producto; se activa agregando `servicio.eliminar` a `config/bitacora.php` → `pin` y llamando a `autorizarAccion` antes de la transacción.
- **Los formularios piden el motivo con `prompt()`**, igual que ya hacía eliminar producto. No se probó en navegador (ver "No se pudo verificar" en `PLAN-ACTIVO.md`).
