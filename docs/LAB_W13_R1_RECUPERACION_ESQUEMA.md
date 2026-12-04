# LAB-W13-R1 — Recuperación controlada del esquema F1b

Fecha: **2026-12-04**. **Instalación incompleta, detenida y preservada.** Se instalaron dos de las veinte sentencias pendientes del manifiesto R1. Una comprobación del arnés rechazó los grants temporales antes de la tercera sentencia; se revocaron los permisos temporales y se verificó el estado mediante conexiones nuevas. **No se cumple todavía el criterio de aceptación estructural de R1.** No se inició R2, ninguna operación comercial ni la capacidad F1b.

Se respetó la instrucción específica de R1: «En caso de fallo: detenerse inmediatamente [...] no continuar con escenarios de negocio». Después de la parada solo se ejecutaron inspecciones de lectura y pruebas aisladas del arnés; no se reintentó DDL.

Evidencias nuevas, sin sobrescribir W13:

- [Preflight R1](lab-w13-r1/preflight.json): estado parcial inicial, SHOW CREATE de las cuarenta tablas, identidades y hashes.
- [Instalación detenida](lab-w13-r1/install.json): SQL confirmado, punto de rechazo y concesiones/revocaciones.
- [Inspección posterior](lab-w13-r1/inspect.json): estado real final, SHOW CREATE, preservación y grants restablecidos.
- [Manifiesto de recuperación](../tests/LabWindows/w13-r1-remaining-ddl.json): cinco sentencias satisfechas y veinte inicialmente pendientes, en orden. **Ahora sus posiciones 1 y 2 también están satisfechas; no debe ejecutarse íntegramente.**

## 1. Identidad efectiva

| Control | Resultado |
| --- | --- |
| Servidor / endpoint / esquema | MySQL **8.4.3**, **127.0.0.1:3317**, **salon_lab_core** |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Proceso / parentesco / listener | mysqld **6956**, monitor **3816**, argumentos y parentesco verificados, único listener **127.0.0.1:3317** |
| Preflight SQL | Runtime **23**, observador **24**, provisionador **25** |
| DDL | Provisionador **28**; el administrador se utilizó exclusivamente para privilegios de esas tablas |
| Inspección final SQL | Runtime **30**, observador **31**, provisionador **32**, PDO independientes |

`Assert-LabServer` comprobó hashes, rutas sin reparse points, UUID de disco, procesos efectivos, argumentos, parentesco y listener antes de cada fase. `LabIdentity` verificó versión, esquema, UUID, datadir, puerto, usuario efectivo, InnoDB, rutas de logs/temporales, roles `NONE`, transportes y grants exactos. No fue necesario arrancar ni reiniciar servidores.

SQL mode conservado: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Las conexiones tienen DSN fijo; no hay selección de otro destino, configuración empresarial, reconexión ni bootstrap Laravel empresarial. Los secretos DPAPI viajaron únicamente por stdin privado del proceso PHP.

## 2. Estado parcial inicial acreditado

La metadata completa coincidió exactamente con [la inspección original W13](lab-w13/inspection.json), incluyendo orden de columnas de índices y referencias. También se guardó SHOW CREATE de cada tabla. Existían únicamente:

1. `sales.unit_inventory_version`: `tinyint unsigned`, nullable, default NULL.
2. `sales.unit_return_evidence`: JSON, nullable, default NULL.
3. UNIQUE `f1b_detail_identity`: `sale_details(id,sale_id,item_id)`.
4. UNIQUE `f1b_lot_identity`: `lotes(id,item_id)`.
5. UNIQUE `f1b_ledger_identity`: `stock_ledger_entries(id,item_id,referencia_id)`.

No existían CHECK F1b, tablas `stock_unit_*` ni FK nuevas. Todas las ventas conservaban versión y evidencia NULL. Se verificaron las cuarenta tablas y la proyección histórica W12, no solamente los nombres de los cinco objetos. No se ejecutó nuevamente ninguna de esas cinco sentencias.

## 3. Errores originales y corrección acotada

W13 había intentado conceder ALTER/INDEX antes de existir una tabla y, en el siguiente intento, rechazó un ALTER válido sin backticks. No se modificó la migración ni el instalador original, para conservar su evidencia y evitar una repetición de `up()`.

R1 introduce un instalador separado con contrato cerrado. Acepta identificadores delimitados o sin delimitar **solo al reconocer las sentencias derivadas de la migración fijada por hash**; no acepta SQL de entrada arbitrario. Valida operación, tabla, objeto, orden y definición; rechaza DROP/TRUNCATE y cualquier sentencia ajena al contrato. Para compilar el manifiesto se evalúan exclusivamente las dos declaraciones Blueprint del archivo cuyo hash está fijado; nunca se instancia ni invoca `up()` o `down()`. La conexión del compilador es una closure que lanza excepción: la generación se ejecutó con PHP `-n`, sin drivers PDO.

Antes de cada DDL, el arnés compara el manifiesto con su regeneración, verifica el PDO de provisión y sus grants, y comprueba todo el prefijo estructural anterior. Después verifica nuevamente el estado esperado. Las columnas se contrastan por tipo, nulabilidad, default, generación y precisión; los índices y FK por columnas ordenadas, destinos y reglas; los CHECK mediante árbol de expresión que conserva precedencia y exige `ENFORCED=YES`.

### Parada nueva de R1

Antes de la sentencia 3 falló `exact_temporary_grants_before_DDL`, después de conceder ALTER/INDEX sobre la tabla recién creada. **La sentencia 3 no se envió al servidor.** No hubo SQLSTATE de error SQL; el rechazo fue una `RuntimeException` del arnés.

La comparación ejecutada exigía igualdad textual entre `SHOW GRANTS` y las cadenas construidas, incluyendo el orden de los privilegios. Se identificó esa fragilidad y se preparó una comparación de conjuntos ordenados de privilegios, conservando exactamente objeto y cuenta. Pruebas aisladas comprueban que `INDEX, ALTER` y `ALTER, INDEX` son equivalentes y que un privilegio faltante o un alcance distinto siguen rechazándose.

**Límite de diagnóstico:** el intento detenido no guardó la pareja de grants actual/esperada antes de revocar. El orden de presentación es una explicación probable, no una causa SQL demostrada. La versión preparada ahora registra esa pareja ante futuros fallos. No se volvieron a conceder permisos para reproducirla ni se reutilizaron marcadores. Esta corrección posterior está comprobada solo en aislamiento, no mediante otro intento DDL.

## 4. Manifiesto y DDL confirmado

Migración fuente inmutable: `database/migrations/2026_12_03_000001_create_unit_inventory_trace.php`.

- SHA-256 de migración: `ab984aefb50072d3b81fad775e83b0ebcfcfd94d25fefb78187e9aaac323e3d4`.
- SHA-256 lógico del manifiesto: `9bbd7de2845d18c3fe07298136549fae4d181711c84e29dfef142895f2920692`.
- El hash lógico se calcula sobre JSON compacto con `JSON_UNESCAPED_SLASHES`, excluyendo únicamente `manifest_sha256`. El preflight guarda además el hash del archivo físico.
- El manifiesto identifica servidor, cinco operaciones satisfechas (`execute=false`), columnas esperadas, veinte sentencias restantes con hash individual y objetos/constraints. Su versión original se conserva, sin borrar las posiciones ya ejecutadas.

DDL confirmado con SQLSTATE **00000**, conexión **28**:

| Posición R1 | Sentencia / objeto | Tiempo |
| --- | --- | --- |
| 1 | `ALTER TABLE sales ADD CONSTRAINT f1b_sale_version CHECK ((unit_inventory_version IS NULL AND unit_return_evidence IS NULL) OR (unit_inventory_version IS NOT NULL AND unit_inventory_version = 1))` | 2903,035 ms |
| 2 | CREATE TABLE `stock_unit_movements`, doce columnas, PK `id`, InnoDB; SQL íntegro en manifiesto y evidencia | 484,324 ms |

El CREATE incluye `value_delta DECIMAL(15,2)`, cantidades BIGINT con signo, claves BIGINT UNSIGNED, timestamps nullable y `source_detail_guard` almacenada como `CASE WHEN reverses_movement_id IS NULL THEN sale_detail_id ELSE NULL END`. SHOW CREATE e INFORMATION_SCHEMA coinciden con las doce definiciones; la tabla está vacía.

Quedan **18 sentencias**, posiciones **3–20** del manifiesto: las cinco FK, cuatro UNIQUE y CHECK de movimientos; CREATE de asignaciones; sus tres FK, tres UNIQUE y CHECK. No hay fila de migración completa simulada.

## 5. Privilegios temporales y revocación

Se concedió al provisionador:

- `ALTER` sobre `salon_lab_core.sales` a las 09:51:56 UTC.
- `ALTER, INDEX` sobre `salon_lab_core.stock_unit_movements` a las 09:52:00 UTC, **después del CREATE confirmado**.

Ambas concesiones se revocaron a las 09:52:00 UTC al detenerse. Cero errores de revocación; `LabIdentity` confirmó los grants originales inmediatamente y otra vez desde la conexión nueva 32:

- USAGE global.
- SELECT, INSERT, CREATE, REFERENCES exclusivamente sobre `salon_lab_core.*`.
- Los tres ALTER preexistentes de W02: `periodos_contables`, `providers`, `purchase_invoices`.

Runtime conserva USAGE y SELECT/INSERT/UPDATE/DELETE del esquema; observador conserva USAGE y SELECT del esquema. No recibieron DDL, privilegios globales efectivos ni roles. El administrador no ejecutó DDL del esquema ni operaciones comerciales. Se limitaron las esperas de metadata/filas a diez segundos en la conexión de provisión.

## 6. Estado estructural final y preservación

| Elemento | Estado verificado |
| --- | --- |
| Tablas | **41 InnoDB**: cuarenta previas y movimientos vacía |
| Cinco cambios originales W13 | Conservados sin reconstruir ni reejecutar |
| CHECK `f1b_sale_version` | Instalado, definición equivalente y **ENFORCED=YES** |
| `stock_unit_movements` | Doce columnas y PK instaladas; **sin FK, UNIQUE secundarios ni CHECK de signo todavía** |
| `stock_unit_lot_allocations` | Ausente |
| Nuevas FK F1b | **0 constraints / 0 columnas referenciantes** instalados; objetivo final pendiente: **8 constraints / 23 columnas** |
| Versiones/evidencia de venta | Todas NULL; ningún backfill |
| Grants | Originales restablecidos y verificados |
| Capacidad F1b | Deshabilitada, proveedor no registrado; cero operaciones de negocio |

El esquema esperado completo se modela en el manifiesto y en los verificadores, pero **no se afirma que sus constraints pendientes sean efectivos**. No se probaron violaciones SQL de UNIQUE/FK/CHECK ni flujo comercial F1b.

Las **559 filas** de las cuarenta tablas anteriores conservan cantidades y valores de la proyección W12 por PK, además de sus conteos exactos. Para `users` se conserva la proyección histórica segura (`id`, rol y actividad), sin exportar credenciales. La metadata previa queda idéntica excepto los objetos nuevos expresamente instalados. **91 hashes** de evidencia W01–W13 y fuentes funcionales coinciden antes/después, incluyendo los marcadores originales externos W13. Los SHOW CREATE inicial/final se conservan separadamente.

W11 permanece sin cambios: artículo 20 / venta 12, kárdex **C$387,50**, mayor atribuible **C$350,00**, diferencia **C$37,50**. La preservación se comprueba por igualdad de sus filas históricas; no se ejecutó nuevamente su anulación ni se creó ajuste o asignación retrospectiva.

Todos los PDO de la inspección final terminan fuera de transacción. No hubo conexión a bases protegidas, lectura de `.env`, migraciones generales, seeders, restauraciones, suites generales ni operaciones Git.

## 7. Verificaciones realmente ejecutadas

| Ejecución | Aprobadas | Fallidas | Alcance |
| --- | ---: | ---: | --- |
| Selftest inicial, PHP `-n` | 39 | 0 | Sin SQL ni drivers PDO |
| Preflight R1 | 74 | 0 | Identidad, estado parcial exacto y preservación |
| Instalación detenida | 219 | **1** | Comprobaciones repetidas antes/después; dos DDL confirmados |
| Selftest final del arnés | 42 | 0 | Incluye normalización de grants; sin SQL |
| Inspección SQL posterior | 163 | 0 | Estado parcial nuevo exacto, grants y preservación |

Son comprobaciones de infraestructura, varias repetidas por sentencia; **no son escenarios de ventas, pruebas de restitución ni una validación SQL positiva de F1b**. El selftest final sustituye al inicial como estado del arnés; no se suman para anunciar casos independientes. Las comprobaciones de sintaxis PHP de soporte/runner también pasaron.

## 8. Archivos nuevos y criterio para continuar

Archivos de arnés nuevos: `tests/LabWindows/W13R1Contract.php`, `W13R1Support.php`, `w13-r1-build.php`, `w13-r1.php`, `w13-r1-selftest.php`, `run-w13-r1.ps1` y `w13-r1-remaining-ddl.json`. Evidencia nueva: los tres JSON enlazados y registros externos `E:\salon-lab-w01\evidence\w13-r1-*.json`. No se cambió código funcional, migración original ni evidencia anterior.

**R2 no está habilitado.** Antes hace falta una recuperación estructural explícita que reconozca las siete operaciones ahora satisfechas (cinco W13 + dos R1), selle un manifiesto nuevo exclusivamente para las dieciocho pendientes y verifique grants temporales por privilegio/objeto/cuenta con diagnóstico completo. El runner actual rechaza repetir `install` al existir evidencia/progreso; no deben borrarse esos archivos para continuar.

La entrada a LAB-W13-R2 exige comprobar íntegramente ambas tablas, sus ocho FK y veintitrés columnas referenciantes, todos los UNIQUE/CHECK, tipos/precisiones, nulabilidad, índices compuestos, ausencia de datos nuevos y privilegios originales. Solo una autorización y fase posteriores podrán introducir capacidad técnica de laboratorio o escenarios de negocio. R1 se detiene en este estado, sin DROP, rollback DDL ficticio ni continuación automática.
