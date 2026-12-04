# LAB-W13-R1B — Finalización controlada del esquema F1b

Fecha: **2026-12-04**. **Completado exclusivamente el alcance estructural R1B.** Se ejecutaron las **18 sentencias restantes**, sin repetir las siete operaciones satisfechas. El esquema coincide con el contrato de la migración inmutable: **42 tablas InnoDB**, ocho FK F1b y veintitrés columnas referenciantes, UNIQUE de fuentes/inversas y tres CHECK F1b presentes y enforced. Las dos tablas nuevas están vacías. Grants originales restablecidos; historia preservada.

**F1b continúa deshabilitado.** No se registró proveedor de capacidad, no se ejecutaron compras/ventas/anulaciones, ni se inició LAB-W13-R2. Este resultado no acredita restitución, conciliación económica, rollback comercial o concurrencia F1b.

Evidencia reproducible de esta intervención:

- [Ready: preflight, inventario y prueba real de grants sin DDL](lab-w13-r1b/ready.json).
- [Instalación: dieciocho SQL, hashes, tiempos, grants y SHOW CREATE tras cada sentencia](lab-w13-r1b/install.json).
- [Verificación final con PDO nuevos](lab-w13-r1b/verify.json).
- [Manifiesto exclusivo R1B](../tests/LabWindows/w13-r1b-remaining-ddl.json).

## 1. Identidad SQL y aislamiento

| Comprobación | Resultado efectivo |
| --- | --- |
| MySQL / destino único | **8.4.3 / 127.0.0.1:3317 / salon_lab_core** |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Binario | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Proceso / parentesco | mysqld **6956**, monitor **3816**, ejecutable y argumentos fijados por `Assert-LabServer` |
| Listener | Uno solo, **127.0.0.1:3317** |
| Ready, connection IDs | Runtime **33**, observador **34**, provisionador **35**, administrador de grants **36** |
| Instalación, connection IDs | Runtime **37**, observador **38**, provisionador DDL **39**, administrador de grants **40** |
| Verificación final, connection IDs | Runtime **41**, observador **42**, provisionador **43**; sin administrador |

El servidor estaba activo. No hubo arranque, reinicio, inicialización ni restauración. Antes de cada fase se ejecutó `Assert-LabServer`, con hashes, rutas sin redirecciones, UUID de disco, procesos/argumentos/parentesco y listener. Después `LabIdentity` verificó cada conexión: versión, UUID, puerto, datadir, esquema, usuario efectivo, motor, roles, SQL mode, transportes y rutas exclusivas de logs/temporales. El provisionador se volvió a contrastar antes de cada DDL, incluyendo su connection ID y ausencia de transacción.

SQL mode: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Roles efectivos **NONE**. DSN fijo, PDO no persistente y sin reconexión o selección de bases alternativas. Se utilizó únicamente el autoload de Composer y componentes del arnés; no `.env`, bootstrap empresarial, TestCase histórico ni aplicación funcional.

## 2. Estado inicial: siete operaciones satisfechas

INFORMATION_SCHEMA completo y SHOW CREATE de las **41 tablas** coincidieron exactamente con [la inspección final R1](lab-w13-r1/inspect.json). Se contrastó además el prefijo de la migración por tipos, orden, precisión, nulabilidad, defaults, índices, expresión generada y constraints:

| Origen | Operación ya satisfecha, no reejecutada |
| --- | --- |
| W13 | `sales.unit_inventory_version`: TINYINT UNSIGNED nullable, default NULL |
| W13 | `sales.unit_return_evidence`: JSON nullable, default NULL |
| W13 | UNIQUE `f1b_detail_identity`: `sale_details(id,sale_id,item_id)` |
| W13 | UNIQUE `f1b_lot_identity`: `lotes(id,item_id)` |
| W13 | UNIQUE `f1b_ledger_identity`: `stock_ledger_entries(id,item_id,referencia_id)` |
| R1 | CHECK `f1b_sale_version`, definición exacta y **ENFORCED=YES** |
| R1 | `stock_unit_movements`: doce columnas y PK `id`, InnoDB, cero filas y sin restricciones secundarias todavía |

La segunda tabla y las dieciocho operaciones pendientes estaban ausentes. Ninguna venta tenía versión F1b ni evidencia de recepción. Los conteos y las proyecciones históricas W12 por PK coincidieron antes de conceder permisos de prueba.

## 3. Manifiesto inmutable R1B

La migración `database/migrations/2026_12_03_000001_create_unit_inventory_trace.php` conserva SHA-256 **`ab984aefb50072d3b81fad775e83b0ebcfcfd94d25fefb78187e9aaac323e3d4`**. El manifiesto R1B se deriva de esa fuente fijada por hash, del manifiesto R1 y de las dos sentencias realmente completadas en su evidencia; no se invoca `up()` ni `down()`.

El documento JSON identifica servidor, siete operaciones satisfechas con `execute=false`, dieciocho pendientes, posición nueva y posición R1, SQL/hash individual, operación, tabla/objeto, privilegios requeridos, prefijo dependiente y estado esperado antes/después. Las definiciones de columnas también están incluidas. Su comparación contra la regeneración se repite antes de cada DDL.

| Artefacto | SHA-256 |
| --- | --- |
| Manifiesto R1, lógico, conservado | `9bbd7de2845d18c3fe07298136549fae4d181711c84e29dfef142895f2920692` |
| Manifiesto R1B, lógico | `fb2abd380c4d7f85fea41ac949ae4f8ef337be9af9f519721fd318fe3e619042` |
| Manifiesto R1B, archivo físico | `8704D638920904D4E244E67436A2EC903410D518B1E033FE456AD1C8C66AE6A8` |
| Ready R1B | `B0CA24E6F181B5E5802DC4A6B8F6CCE0F5A6A1AE4CDD0BA6C87CE230175F8BD1` |
| Instalación R1B | `1E9E7C4A94B57F4B8DFBE2137998841076CA460190FDB5025A0FF89F9DC2CDFE` |
| Verificación R1B | `4B94E32088AE16DC965080FBF5FDD1FA460768F0567FDC36CCA62DB772E05212` |

El hash lógico usa JSON compacto con `JSON_UNESCAPED_SLASHES` y excluye solo el campo `manifest_sha256`. Ready fija además los hashes de archivos de arnés, manifiestos y evidencias anteriores. No se modificaron los manifiestos/marcadores W13 o R1 ni se simuló una fila de migración completa.

## 4. Prueba real de grants, antes del DDL

Sobre `stock_unit_movements`, ya existente y vacía, el administrador concedió temporalmente **ALTER, INDEX** al provisionador a las **10:01:54 UTC**. El provisionador consultó sus grants efectivos; se revocaron inmediatamente en ese mismo segundo y `LabIdentity` confirmó la restauración exacta. La metadata y los SHOW CREATE antes/después de esta prueba permanecieron idénticos: **cero DDL y cero datos escritos** durante Ready.

La pareja registrada demuestra en la ejecución actual:

```text
Actual:   GRANT INDEX, ALTER ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`
Esperado: GRANT ALTER, INDEX ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`
```

La comparación textual, aun ordenando líneas, da **false**. La comparación estructurada conserva usuario/host, alcance exacto y cada privilegio; produce conjuntos idénticos, **sin privilegios faltantes ni excedentes**. También se validó contra este resultado real el normalizador preparado después de R1. Se almacenan cadenas originales, tuplas normalizadas y diferencias en Ready.

Esto reproduce y demuestra la fragilidad del comparador textual con el servidor actual; **no recupera la pareja original ausente del intento R1 ni modifica su evidencia histórica**. La restauración pasó antes de continuar. Roles efectivos NONE; no se aceptan roles adicionales, cuenta/host distintos, permisos globales extra o alcance ampliado.

## 5. Selftest previo del contrato

**165 aserciones aisladas aprobadas, cero fallidas**, sin SQL. Se ejecutaron al construir el manifiesto con PHP `-n`, sin drivers PDO, y nuevamente antes de cada fase SQL.

Cubren las dieciocho sentencias, tipo/objeto/identificador, permisos, posición y dependencias, hashes, exclusión de las siete satisfechas, equivalencia con/sin backticks y rechazo de sentencias alteradas, fuera de orden, DROP, TRUNCATE, DDL ajeno y comandos múltiples. La comparación de grants rechaza privilegios faltantes, alcance distinto, otra cuenta/host, privilegios globales y roles no previstos. El reconocimiento no acepta SQL general: requiere igualdad de tokens contra una sentencia concreta de la posición autorizada.

## 6. Dieciocho operaciones realmente ejecutadas

Todas se ejecutaron con **`lab_w01_provision@127.0.0.1`**, conexión **39**, y SQLSTATE **00000**, en este orden. El SQL íntegro, hash individual, duración y SHOW CREATE posterior de cada posición figuran en la evidencia de instalación. Tiempo acumulado de ejecución de las sentencias: **26.417,142 ms**, excluyendo verificaciones y concesiones.

| R1B | R1 | Operación / objeto |
| ---: | ---: | --- |
| 1 | 3 | FK `stock_unit_movements_sale_id_foreign` |
| 2 | 4 | FK `stock_unit_movements_inventory_account_id_foreign` |
| 3 | 5 | UNIQUE `f1b_one_source_per_detail` |
| 4 | 6 | UNIQUE `f1b_movement_identity` |
| 5 | 7 | FK `f1b_movement_ledger_fk` |
| 6 | 8 | FK `f1b_movement_detail_fk` |
| 7 | 9 | FK `f1b_movement_source_fk` |
| 8 | 10 | UNIQUE `stock_unit_movements_stock_ledger_entry_id_unique` |
| 9 | 11 | UNIQUE `stock_unit_movements_reverses_movement_id_unique` |
| 10 | 12 | CHECK `f1b_movement_sign` |
| 11 | 13 | CREATE TABLE `stock_unit_lot_allocations`, trece columnas y PK |
| 12 | 14 | UNIQUE `f1b_one_allocation_per_lot` |
| 13 | 15 | UNIQUE `f1b_allocation_identity` |
| 14 | 16 | FK `f1b_allocation_movement_fk` |
| 15 | 17 | FK `f1b_allocation_lot_fk` |
| 16 | 18 | FK `f1b_allocation_source_fk` |
| 17 | 19 | UNIQUE `stock_unit_lot_allocations_reverses_allocation_id_unique` |
| 18 | 20 | CHECK `f1b_allocation_sign` |

Antes de cada sentencia se verificaron identidad y connection ID del provisionador, roles/SQL mode, grants exactos y privilegios de la operación, manifiesto y prefijo estructural completo. Después se contrastaron definiciones persistidas, columnas ordenadas, referencias, reglas, índices, CHECK y ausencia de datos. El progreso propio se guardó inmediatamente después del SQL y nuevamente tras la verificación; no existe rollback DDL ficticio.

No hubo errores SQL, reintentos DDL, concesiones sobre tablas ausentes o incompatibilidad estructural. Una lectura de progreso desde el sandbox fue denegada; se repitió únicamente esa lectura con permiso del sandbox, sin alterar ni reejecutar la instalación.

## 7. Privilegios temporales y revocación

| Fase | Concesión / revocación | Momento UTC |
| --- | --- | --- |
| Prueba Ready | GRANT y REVOKE ALTER/INDEX sobre movimientos existente | 10:01:54 |
| Instalación | GRANT ALTER/INDEX sobre movimientos existente | 10:02:58 |
| Instalación | GRANT ALTER/INDEX sobre asignaciones, **después del CREATE verificado** | 10:03:16 |
| Limpieza | REVOKE ALTER/INDEX sobre asignaciones y movimientos | 10:03:27 |

CREATE y REFERENCES se utilizaron desde los permisos preexistentes del esquema, sin ampliarlos globalmente. El administrador solo gestionó grants de esas dos tablas; el DDL siempre lo ejecutó el provisionador. Las rutas de excepción también preparan revocación y diagnóstico del estado persistido; no se necesitó esa recuperación durante R1B.

Grants finales, comprobados también mediante conexiones nuevas:

- **Runtime:** USAGE global y SELECT/INSERT/UPDATE/DELETE únicamente sobre `salon_lab_core.*`; sin DDL.
- **Observador:** USAGE global y SELECT únicamente sobre `salon_lab_core.*`.
- **Provisionador:** USAGE global; SELECT/INSERT/CREATE/REFERENCES del esquema; únicamente los tres ALTER históricos sobre `periodos_contables`, `providers` y `purchase_invoices`.

Todos conservan rol efectivo NONE. Ningún privilegio temporal residual. Secretos DPAPI únicamente por stdin privado, sin argumentos, scripts, manifiestos o informes. Esperas de metadata y filas delimitadas a diez segundos por conexión de provisión durante la instalación.

## 8. Verificación estructural final

La comprobación desde PDO nuevos **41/42/43**, sin administrador ni DDL, aprobó íntegramente el estado esperado. Se preservaron los dos campos de sales y tres índices originales. `f1b_sale_version` y los dos CHECK de signo están presentes y **ENFORCED=YES**; sus árboles de expresión coinciden con las declaraciones fuente, conservando precedencia, BETWEEN, signos y CAST.

**Ocho constraints FK / veintitrés columnas referenciantes** nuevas, todas RESTRICT para UPDATE y DELETE y dentro de `salon_lab_core`:

| Tabla / FK | Columnas de origen → tabla(columnas destino) | Número |
| --- | --- | ---: |
| Movimientos / `stock_unit_movements_sale_id_foreign` | `sale_id` → `sales(id)` | 1 |
| Movimientos / `stock_unit_movements_inventory_account_id_foreign` | `inventory_account_id` → `cuentas_contables(id)` | 1 |
| Movimientos / `f1b_movement_ledger_fk` | `stock_ledger_entry_id,item_id,sale_id` → `stock_ledger_entries(id,item_id,referencia_id)` | 3 |
| Movimientos / `f1b_movement_detail_fk` | `sale_detail_id,sale_id,item_id` → `sale_details(id,sale_id,item_id)` | 3 |
| Movimientos / `f1b_movement_source_fk` | `reverses_movement_id,item_id,sale_id,sale_detail_id` → `stock_unit_movements(id,item_id,sale_id,sale_detail_id)` | 4 |
| Asignaciones / `f1b_allocation_movement_fk` | `unit_movement_id,item_id,sale_id,sale_detail_id` → `stock_unit_movements(id,item_id,sale_id,sale_detail_id)` | 4 |
| Asignaciones / `f1b_allocation_lot_fk` | `lote_id,item_id` → `lotes(id,item_id)` | 2 |
| Asignaciones / `f1b_allocation_source_fk` | `reverses_allocation_id,item_id,lote_id,sale_id,sale_detail_id` → `stock_unit_lot_allocations(id,item_id,lote_id,sale_id,sale_detail_id)` | 5 |

Índices únicos verificados por columnas, orden y NON_UNIQUE=0: cuatro en movimientos, tres en asignaciones, además de sus PK y los tres índices de identidad preexistentes. Cubren origen por detalle, ledger de origen, inversa única, identidad compuesta y una asignación por lote/movimiento. Los índices de soporte FK también coinciden, sin constraints adicionales inesperados.

Tipos, precisión y nulabilidad coinciden: `value_delta DECIMAL(15,2)` en ambas tablas; deltas BIGINT con signo; identidades BIGINT UNSIGNED; `units_before/units_after` INT UNSIGNED; inversas nullable; timestamps nullable; defaults según la migración. Se verificó la expresión STORED de `source_detail_guard`. Los CHECK limitan magnitudes a 1–2147483647, signo coherente con original/inversa y, en asignaciones, `units_delta = CAST(units_after AS SIGNED) - CAST(units_before AS SIGNED)` con estados acotados.

Estado agregado: **42 tablas InnoDB**, **69 constraints FK / 84 columnas referenciantes** totales, incluidas las ocho/veintitrés nuevas. Movimientos: **0 filas**; asignaciones: **0 filas**. Todas las ventas anteriores mantienen versión/evidencia NULL. No se insertó una fila de migración completa: este fue aprovisionamiento explícito, no ejecución del migrador.

Esta fase acredita instalación y definiciones enforced mediante metadata/SHOW CREATE. **No se hicieron INSERT negativos para provocar violaciones ni ensayos comerciales**; la ejecución funcional y los negativos de negocio corresponden a R2.

## 9. Preservación de datos y evidencias

Las **559 filas** de las cuarenta tablas anteriores conservan su proyección W12 por PK y sus conteos exactos. En `users` se mantiene la proyección histórica segura (`id`, rol y actividad), sin exportar credenciales. Las nuevas columnas de sales permanecen NULL. El esquema previo se conserva excepto los objetos aditivos autorizados.

Ready selló **116 hashes** de evidencias/fuentes y del arnés utilizado, y ambas fases posteriores comprobaron igualdad exacta. Incluye documentación y JSON W01–W13/R1, manifiestos, marcadores externos originales y código funcional F1a/F1b. Las evidencias R1B se escribieron con nombres nuevos en `docs/lab-w13-r1b/` y `E:\salon-lab-w01\evidence\w13-r1b-*.json`; el progreso propio nunca sustituyó marcadores W13/R1.

W11 sigue intacto: venta 12 / artículo 20, kárdex **C$387,50**, mayor atribuible **C$350,00**, diferencia **C$37,50**. La igualdad histórica preserva ese hallazgo; no se volvió a anular, backfillear, ajustar o revalorar. No se escribieron compras, ventas, lotes, stock, mayor o pagos existentes.

No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`. No hubo cambios funcionales/migraciones originales, suites generales, seeders, resets, restauraciones, operaciones Git, cambios de Laragon o activación de H03/H04-B/H06. Todos los PDO terminaron fuera de transacción.

## 10. Resultados y archivos nuevos

| Verificación | Aprobadas | Fallidas |
| --- | ---: | ---: |
| Selftest del contrato, sin SQL | **165** | **0** |
| Ready real, sin DDL | **190** | **0** |
| Instalación y controles antes/después | **5370** | **0** |
| Verificación final independiente | **295** | **0** |

Los controles de instalación se repiten por sentencia; estas cifras **no representan miles de casos de negocio independientes**. El selftest se repitió con el mismo resultado antes de las fases y se cuenta aquí una sola vez. Las comprobaciones de sintaxis PHP del soporte y runner pasaron. Las dieciocho sentencias devolvieron SQLSTATE 00000, sin errores inesperados.

Solo se crearon archivos del arnés R1B, este informe y sus evidencias:

- `tests/LabWindows/W13R1BContract.php`: manifiesto derivado, reconocimiento cerrado, grants por tuplas y selftest.
- `tests/LabWindows/W13R1BSupport.php`: identidad del PDO, preservación, inventario exacto y evidencia propia.
- `tests/LabWindows/w13-r1b-build.php` y `w13-r1b-remaining-ddl.json`: compilación offline y manifiesto inmutable.
- `tests/LabWindows/w13-r1b.php` y `run-w13-r1b.ps1`: Ready, instalación y verificación; no replay si existe evidencia/progreso.
- `docs/lab-w13-r1b/{ready,install,verify}.json` y este documento.

## 11. Condiciones de entrada para LAB-W13-R2

La dependencia estructural está satisfecha. R2 requiere una intervención autorizada independiente y un nuevo preflight sobre identidad, hashes, grants, constraints y preservación. Debe preparar y verificar una capacidad técnica tipada ligada al PDO efectivo, exclusivamente en el arnés, y mantener cerrado el entorno empresarial y las puertas ajenas.

Quedan pendientes los fixtures nuevos, venta prospectiva real, asignaciones desde consumo, compra posterior a distinto costo, retorno exacto al origen, conciliación kárdex/mayor/CMV, negativos efectivos y rollback posterior a escrituras. La concurrencia se validará solo bajo su alcance autorizado. El esquema completo por sí solo no acredita esas garantías.

No se inició R2, F1c, H03 ni H06. No hay decisión de habilitación empresarial ni aprobación externa implícita.
