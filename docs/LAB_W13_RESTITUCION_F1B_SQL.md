# LAB-W13 — Primera integración F1b: detenida durante instalación aditiva

Fecha: **2026-12-04**. **LAB-W13 no completado: instalación parcial detenida por una guarda demasiado restrictiva del arnés.** Se ejecutaron cinco sentencias DDL autorizadas; no se crearon las tablas de traza ni se habilitó la capacidad F1b. No se ejecutaron los escenarios comerciales, negativos, rollback de negocio o concurrencia.

Se respetó la instrucción de detenerse ante DDL parcial: **sin DROP/TRUNCATE, reconstrucción, restauración o continuación automática**. No se modificaron la migración F1b ni servicios empresariales. El fallo es del arnés de instalación; no demuestra un defecto económico de F1b ni valida el resto de su esquema.

Evidencia: [preflight](lab-w13/preflight.json), [primer intento sin DDL](lab-w13/schema.json), [segundo intento y cinco sentencias completadas](lab-w13/schema-attempt2.json), [inspección posterior de solo lectura](lab-w13/inspection.json).

## 1. Identidad MySQL y aislamiento

| Elemento | Comprobación efectiva |
| --- | --- |
| Servidor / endpoint / esquema | MySQL **8.4.3**, **127.0.0.1:3317**, **salon_lab_core** |
| UUID / datadir | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` / `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Procesos / listener | Servidor **6956**, monitor **3816**, único listener **127.0.0.1:3317** |
| Preflight SQL | Runtime conexión **14**, observador **15** |
| Inspección final | Runtime **20**, observador **21**, provisionador **22**, PDO independientes |
| Objetos antes y después | **40 tablas InnoDB**, **61 columnas de FK** originales; no tablas nuevas |

La instancia estaba activa; no se arrancó ni reinició. Se reutilizaron `Assert-LabServer` y `LabIdentity`: binario/configuración, rutas sin redirección, UUID de disco, proceso/argumentos/parentesco y listener antes de SQL; luego identidad efectiva SQL, usuario, versión, esquema, datadir, motor, SQL mode, roles y grants exactos. El snapshot inicial coincidió con el final W12.

SQL mode verificado: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`; rol efectivo `NONE`. Runtime mantiene únicamente SELECT/INSERT/UPDATE/DELETE del esquema; observador, SELECT. Ninguno obtuvo DDL o privilegios globales efectivos.

Los secretos DPAPI se transmitieron por stdin privado. No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`, ni se cargó `.env`, bootstrap empresarial o TestCase histórico. La aplicación mínima utilizada pertenece a `tests/LabWindows`. H03/H04-B/H06 y el opt-in F1b permanecieron cerrados.

## 2. Revisión del esquema antes de instalar

Se examinó [la migración preparada](../database/migrations/2026_12_03_000001_create_unit_inventory_trace.php), sin modificarla. El inventario SQL confirmó ausencia de las dos columnas F1b y de ambas tablas nuevas, así como diez columnas de identidad/referencia `BIGINT UNSIGNED` compatibles con las FK compuestas propuestas.

Se registraron tablas, columnas, tipos, nullable/defaults, índices, constraints, FK y CHECK existentes. Los índices aditivos instalados no chocaron con datos existentes. La compatibilidad efectiva de las tablas nuevas, sus DECIMAL, CHECK, UNIQUE y FK **no llegó a evaluarse por MySQL**: la parada ocurrió antes de crearlas.

Se invocó exclusivamente `up()` de esa migración mediante un contexto fijo del laboratorio, fuera de transacción. No se ejecutó Artisan, el migrador general, `down()`, backfill o seeders.

## 3. Aprovisionamiento limitado y primer intento

El DDL fue ejecutado por **`lab_w01_provision@127.0.0.1`**. La identidad administrativa nueva del laboratorio se utilizó solamente para conceder/revocar permisos temporales por tabla; no se preparó ni ejecutó un runner comercial con esa identidad.

Primer intento: se intentó conceder ALTER/INDEX también sobre `stock_unit_movements` antes de que existiera. MySQL devolvió **SQLSTATE 42S02**. Se revocaron los permisos temporales ya concedidos a tablas existentes. **Cero DDL ejecutado**, sin instalación parcial en ese intento. Se conservó [el registro](lab-w13/schema.json).

Se corrigió únicamente el aprovisionamiento del arnés: ALTER/INDEX sobre las cuatro tablas existentes antes de instalar; permisos sobre cada tabla nueva solo después de su CREATE. No se cambió el contenido de la migración ni se ampliaron privilegios globales. El segundo intento usa evidencia distinta; no sobrescribe el primero.

## 4. Cinco sentencias realmente ejecutadas

El [registro del segundo intento](lab-w13/schema-attempt2.json) contiene las sentencias y sus duraciones. Todas finalizaron antes de la parada:

```sql
alter table `sales` add `unit_inventory_version` tinyint unsigned null
alter table `sales` add `unit_return_evidence` json null
alter table `sale_details` add unique `f1b_detail_identity`(`id`, `sale_id`, `item_id`)
alter table `lotes` add unique `f1b_lot_identity`(`id`, `item_id`)
alter table `stock_ledger_entries` add unique `f1b_ledger_identity`(`id`, `item_id`, `referencia_id`)
```

Estado real posterior:

| Objeto | Estado |
| --- | --- |
| `sales.unit_inventory_version` | Instalada, nullable; NULL en todas las ventas |
| `sales.unit_return_evidence` | Instalada, JSON nullable; NULL en todas las ventas |
| `f1b_detail_identity` | Índice único instalado |
| `f1b_lot_identity` | Índice único instalado |
| `f1b_ledger_identity` | Índice único instalado |
| CHECK `f1b_sale_version` | **No instalado** |
| `stock_unit_movements` | **No creada** |
| `stock_unit_lot_allocations` | **No creada** |
| CHECK/UNIQUE/FK de las tablas nuevas | **No instalados ni probados** |

El DDL MySQL es persistente y no se deshizo. No se intentó simular un rollback de esas cinco sentencias.

## 5. Causa exacta de la parada parcial

La siguiente instrucción de la migración era `ALTER TABLE sales ADD CONSTRAINT f1b_sale_version CHECK (...)`, escrita sin backticks alrededor de `sales`. Es SQL válido.

La guarda nueva de `w13-install.php` solo reconocía ALTER/CREATE con nombre entre backticks. Al no reconocer esa representación, la rechazó como **`Nonadditive migration command rejected`**, antes de enviarla al servidor. La excepción es `RuntimeException`, sin SQLSTATE del motor para ese segundo rechazo. Fue una limitación incorrecta del validador del arnés, no un rechazo de ese CHECK por MySQL.

El campo `attempted_DDL` del registro conserva el último DDL reconocido —el índice del ledger— y no la sentencia rechazada. La identificación de la siguiente instrucción procede de revisar la secuencia de la migración y la línea 41 de la guarda; no se presenta como una sentencia ejecutada. Asimismo, el resumen inicial del launcher mostró cero DDL al buscar otra propiedad; la lista `completed_statements` contiene las **cinco** operaciones reales y es la autoridad de este informe. Se corrigió solo ese contador de presentación para lecturas futuras.

Al confirmarse la instalación parcial **se detuvo el DDL**, sin ampliar el validador para continuar ni eliminar objetos. El launcher quedó restringido a fases implementadas y rechaza reanudar `schema` si existe `w13-ddl-progress.json`. No se borró ese marcador ni se reintentó `up()` sobre un estado que ahora sería parcial.

## 6. Inspección posterior y preservación

La [inspección de lectura](lab-w13/inspection.json) aprobó 12 comprobaciones:

- Filas y columnas originales W01–W12 conservadas por PK contra el snapshot histórico.
- Las 40 tablas continúan presentes con InnoDB; ninguna tabla de traza nueva existe.
- Las dos columnas nuevas son nullable y todas las ventas conservan NULL en ambas.
- Los tres índices de identidad existen; los tres CHECK F1b todavía no existen.
- **79 hashes** de artefactos anteriores, documentos canónicos, migración y fuentes funcionales permanecen idénticos, comprobado también localmente al cierre.
- No hay actores 13001/13002, fixtures comerciales W13, PIN instalado o evidencia de recepción nueva.
- Runtime, observador y provisionador terminaron fuera de transacción.
- Las 61 columnas de FK originales permanecen; no se reconstruyó ni eliminó una tabla.

Los permisos ALTER/INDEX temporales de esta intervención se revocaron y se verificaron grants exactos. El provisionador conserva su conjunto previo: SELECT/INSERT/CREATE/REFERENCES sobre el esquema y los tres ALTER anteriores de W02 (`periodos_contables`, `providers`, `purchase_invoices`); no conserva ALTER/INDEX F1b sobre las tablas afectadas.

W11 permanece inalterado: artículo 20/venta 12, kárdex **C$387,50**, mayor atribuible **C$350**, diferencia **C$37,50**. No se volvió a anular ni se generaron asignaciones o ajustes. Las expectativas y evidencias W10/W11/W12 no cambiaron.

## 7. Capacidad, flujo comercial y escenarios no ejecutados

| Entrega solicitada | Estado al detenerse |
| --- | --- |
| Proveedor tipado SQL `UnitInventoryAuthorization` del arnés | **Pendiente**; no se implementó/registró tras la parada del esquema |
| Artículo vacío y compras/venta F1b nuevas | **No ejecutados** |
| Asignaciones originales desde consumo | **No generadas** |
| Retorno al lote original / +C$40 | **No ejecutado** |
| Stock 10 / kárdex C$350 / promedio 35 / lotes 5/5 | **Criterios pendientes**, no resultados observados W13 |
| Mayor, pagos, REV-ING y REV-CMV nuevos | **No generados ni conciliados en esta fase** |
| Evidencia de recepción persistida / reembolso | No recepción nueva ni desembolso; no F1c |
| Negativos de negocio y constraints efectivos | **No ejecutados**, faltan las tablas/constraints |
| Rollback posterior a escrituras de negocio/evidencia | **No ejecutado**; no sustituirlo por la revocación de permisos |
| Carrera compra/anulación | **No ejecutada ni declarada validada** |

El observador independiente se utilizó para identidad, metadatos y preservación, **no** para acreditar un commit comercial o una restitución que no ocurrieron. Las 342 aserciones aisladas anteriores de F1b/F1a/V2 no se convierten en evidencia SQL de este intento.

## 8. Recuento y errores

| Comprobaciones efectivamente concluidas | Aprobadas | Fallidas |
| --- | ---: | ---: |
| Preflight de identidad, esquema previo y preservación | 8 | 0 |
| Inspección posterior de solo lectura | 12 | 0 |
| **Subtotal de comprobaciones previas/posteriores** | **20** | **0** |

Hubo **dos intentos de instalación detenidos por errores del arnés**, el segundo después de cinco sentencias. No se suman como pruebas funcionales satisfactorias. **Cero escenarios de restitución SQL ejecutados. Criterio de aceptación LAB-W13 no alcanzado.** No se observó un fallo económico porque el circuito económico nuevo no se ejecutó.

Los PHP nuevos pasaron sintaxis y el launcher PowerShell pasó parser. No se ejecutaron suites, migraciones generales, seeders, backups, restauraciones o Git.

## 9. Archivos nuevos y límites de esta intervención

- `tests/LabWindows/W13Support.php`: baseline W12, hashes y lectores de metadatos/constraints.
- `tests/LabWindows/run-w13.ps1`: preflight, instalación e inspección; cierre de reanudación automática tras DDL parcial.
- `tests/LabWindows/w13-install.php`: aplicación acotada de la migración y registro de progreso/fallo.
- `tests/LabWindows/w13-inspect.php`: inspección posterior sin escritura SQL.
- Este informe y cuatro JSON en `docs/lab-w13/`; evidencia privada adicional de progreso/fallos bajo `E:\salon-lab-w01\evidence`.

No se modificó código funcional, migraciones originales/F1b, configuración empresarial, Laragon, servicios existentes o puertas H03/H04-B/H06. La instancia quedó conservada con **esquema parcial conocido**, sin capacidad F1b activa. No debe describirse como lista para probar el escritor nuevo.

## 10. Reanudación necesaria; no realizada

Se necesita una intervención explícita para completar este estado parcial, sin volver a aplicar ciegamente `up()`. Primero cotejar el inventario de cinco operaciones y hashes con el estado real; revisar el reconocimiento de identificadores SQL del arnés y preparar un manifiesto de **solo sentencias restantes**, derivado de la migración sin alterar sus invariantes. Conceder permisos temporales solo a objetos existentes o justo después de crear cada tabla, revocarlos y registrar cada operación. No ejecutar DROP ni limpiar historia o marcadores para que pase una guarda.

Después de instalar y verificar todos los objetos: construir la capacidad tipada ligada al PDO real/identidad/grants/esquema y autorización de corrida, y realizar compra/venta completas, retorno exacto, negativos, rollback y carrera con fixtures nuevos y observador independiente. Cualquier adaptación debe permanecer en el arnés; la habilitación empresarial y F1c/H03/H06 continúan fuera de alcance.

**La intervención termina documentando el bloqueo de instalación. No se reanuda automáticamente ni se declara LAB-W13 aprobado.**
