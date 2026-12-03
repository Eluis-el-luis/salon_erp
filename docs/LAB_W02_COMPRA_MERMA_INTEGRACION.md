# LAB-W02 — Compra, inventario y merma integrados

**Completado el 2026-12-02: siete escenarios y 72 aserciones aprobadas**, con servicios Laravel y MySQL/InnoDB reales. Compra a crédito: 10 unidades × C$20 = C$200. Merma: 2 unidades × C$20 = C$40. Saldo final: **8 unidades / C$160**. Dos fallos posteriores a INSERT demostraron rollback real. El fixture H01 permanece idéntico. Se detuvo el trabajo de escenarios después de LAB-W02.

Evidencia: [preflight](lab-w02/preflight.json), [DDL principal](lab-w02/schema.json), [dependencia Proveedor/grants finales](lab-w02/provider-dependency.json) y [resultado completo](lab-w02/result.json). SHA-256 del resultado: `FEA8B3DD5DF2F8EDA9CFD8A93997B1D76B8F10B73C2E702B14D15C182ED1EE15`.

## 1. Preflight e identidad

Se reutilizó la instancia de [LAB-W01](LAB_W01_PRIMERA_INTEGRACION_WINDOWS.md), sin crear otra ni reiniciarla.

| Elemento | Valor verificado |
| --- | --- |
| Binario | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Servidor | MySQL `8.4.3`, `127.0.0.1:3317`, esquema `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Configuración exclusiva | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID | Monitor `12736`, hijo servidor `12468` |
| Listener | Únicamente `127.0.0.1:3317` para esos procesos |
| Conexiones del ensayo | Runtime `26`, observador `27` |

Antes de SQL se validaron hash, paths sin redirecciones, configuración/hash, PID padre/hijo, comandos exactos, UUID de auto.cnf y listener mediante el procedimiento existente. Después, las consultas iniciales comprobaron versión, datadir, UUID, puerto, usuario/esquema, motor, SQL mode, rutas y grants. Las nueve tablas y la fila H01 coincidían con la evidencia W01. Hash del snapshot inicial: `ba30763a5766a33b515da06aa4bf887faa4e3acac1f6f2f1db6099e0b2d50ee9`.

Se conservaron el SQL mode estricto de W01, `partial_revokes=1`, roles activos NONE y los bloqueos de archivos/transportes externos. El bootstrap comprobó una sola conexión Laravel y el mismo PDO para lecturas/escrituras; cualquier nombre distinto de `lab` se rechaza, sin conectores alternativos ni reconexión. Las DSN permanecen fijadas a loopback/3317/salon_lab_core. No se leyó .env ni se arrancó el bootstrap empresarial.

Runtime mantiene exclusivamente SELECT/INSERT/UPDATE/DELETE del esquema; observador solo SELECT. Provisión conserva SELECT/INSERT/CREATE/REFERENCES del esquema y recibió **ALTER únicamente sobre `purchase_invoices`, `periodos_contables` y `providers`**. Sin privilegios globales, FILE o GRANT OPTION. El administrador solo concedió esos permisos de tabla; no entró en el runner. Identidades y conjuntos exactos de grants se verificaron antes de operar. Secretos DPAPI existentes, separados, transmitidos por stdin y nunca impresos.

## 2. Diagnóstico y ampliación aditiva

Se siguieron CompraService, su delegado de aprobación, InventarioService, StockLedger/Lote, MermaController y los métodos de compra/merma/cuadre de ContabilidadService. AccountIntegrityService::posting es una dependencia efectiva del cuadre y se ejecutó real. Las referencias H01/H02/H03/H04 confirmaron el uso de unidades enteras, mutex, FIFO y libro suficiente; H03 y H06 permanecieron cerrados y no se ejercitó restitución H04.

Las reglas técnicas existentes respaldan estos asientos sin resolver decisiones AC-05: compra de reventa no fraccionable → DEBE `1.1.4` / HABER `2.1.1` cuando es crédito; merma → DEBE `6.8` / HABER `1.1.4`. Códigos, tipos y naturalezas están definidos en ContabilidadService y los catálogos versionados ContabilidadBaseSeeder/CuentasComplementariasSeeder. Se leyeron sus declaraciones; no se ejecutaron seeders. No se introdujeron cuentas puente, efectivo ficticio, impuestos ni una política económica nueva.

| DDL añadido | Dependencia |
| --- | --- |
| cuentas_contables | Cuentas, naturaleza, jerarquía e imputabilidad verificadas por posting |
| monedas | Moneda base contable NIO |
| centros_costo, tipos_cambio | FK nullable de detalle_asientos; permanecieron vacías |
| detalle_asientos | Líneas reales de partida doble, con todas sus FK |
| cuentas_por_pagar | Compra a crédito, proveedor/factura, saldo y vencimiento |
| mermas | Documento real de baja, artículo y actor |
| purchase_invoices.aprobada_at / aprobada_por + FK | Auditoría del aprobador real |
| periodos_contables.generado_automaticamente | Resolver mensual real de ContabilidadService |
| providers.deleted_at | SoftDeletes requerido por el modelo Proveedor |

[DDL principal](../tests/LabWindows/w02-schema.sql): SHA-256 `5b07ac1bebfa75e18d754ecf44a61086f33ab995373eda114e891237fc9281f0`. [Adición de Proveedor](../tests/LabWindows/w02-provider.sql): `080401cbf4be9602f3643be63cb88de185069c3251c6436695626be819992c22`.

Resultado: **16 tablas InnoDB y 24 FK**, con FOREIGN_KEY_CHECKS=1. Se conservaron las nueve tablas y todas sus filas previas; no hubo DROP, reconstrucción, MODIFY, relajación de constraints ni cambio de precisión. Las modificaciones sobre tablas existentes fueron exclusivamente ADD. El esquema sigue siendo técnico y parcial: users conserva solo su PK; no representa autenticación ni RRHH.

## 3. Fixtures y documentos conservados

Corrida `LAB-W02-0001`: actor técnico users.id=2001, proveedor sintético con 30 días de crédito, NIO base y ocho nodos del catálogo (tres imputables: 1.1.4, 2.1.1 y 6.8, más sus ancestros). Sin saldos iniciales ni datos empresariales. Artículo nuevo ID `2`, código `LAB-W02-0001-UNITS`, no fraccionable, creado mediante InventarioController real; precio comercial C$99, inicialmente vacío. La fila H01 ID `1` no se usó para esta compra.

Factura ID `1`, documento `LAB-W02-0001-PURCHASE`, fecha 2026-12-02, crédito, 10 × C$20, sin IVA/descuento/envío. CxP ID `1`, pendiente C$200, vencimiento 2027-01-01. Aprobador 2001 y fecha guardados. El servicio contable generó su período mensual abierto real.

| Referencia física | Cantidad / costo / valor |
| --- | --- |
| Línea de compra 1 → factura 1 | 10 / C$20 / C$200 |
| Lote 1, LAB-W02-0001-LOT → línea 1 | Entrada 10; disponible final 8; costo C$20 |
| Kárdex ID 1, compra, factura_compra=1 | +10; +C$200; saldo 10/C$200 |
| Merma ID 1, daño sintético justificado | 2 unidades, C$40, actor 2001 |
| Kárdex ID 3, merma, merma=1 | −2; −C$40; saldo 8/C$160 |

El movimiento de compra original quedó idéntico después de la merma. Costo de salida C$20, diferente del precio de venta C$99. El artículo conservó costo promedio `20.000000`; volumen abierto cero.

| Asiento | DEBE | HABER |
| --- | --- | --- |
| COM-00001, ID 1, compra 1 | 1.1.4 C$200.00 | 2.1.1 C$200.00 |
| MER-00001, ID 3, merma 1 | 6.8 C$40.00 | 1.1.4 C$40.00 |

Ambos asientos pasaron AccountIntegrityService y validarCuadre reales antes del commit. El pasivo de C$200 permanece después de la merma; no se pagó al proveedor. Los saltos de ID corresponden a INSERT revertidos: InnoDB no restaura contadores AUTO_INCREMENT al hacer rollback.

## 4. Escenarios y observación independiente

| Escenario | Resultado |
| --- | --- |
| Factura retenida | Cabecera/línea persistidas; sin stock, lotes, kárdex, CxP o asiento |
| Aprobar mediante AprobacionService → CompraService | Documento registrado, stock/lote 10, kárdex C$200, CxP y COM enlazados |
| Segunda aprobación de la misma factura | Excepción de estado; snapshot completo de las 16 tablas idéntico |
| Compra con centinela posterior a INSERT contables | Escrituras reales alcanzadas y revertidas, sin afectar la compra previa |
| Merma real vía MermaController | Documento/stock/FIFO/kárdex/asiento coherentes: 8 unidades/C$160 finales |
| Merma con centinela posterior a INSERT contables | El controlador capturó el fallo y revirtió todos los niveles propios |
| Merma de 9 cuando hay 8 | Rechazo por existencias; sin huérfanos ni stock negativo |

**72 aserciones aprobadas.** Runtime y observador coexistieron con autocommit y conexiones diferentes. No hubo una transacción PHPUnit exterior. Cada operación autónoma terminó en nivel Laravel cero y PDO sin transacción. El observador confirmó persistencia tras los commits y comparó snapshots de todas las tablas después de cada rechazo/fallo; la última comparación mantuvo H01 idéntico.

Los dos centinelas se instalaron solo en el arnés mediante el evento QueryExecuted de la conexión real, después del segundo INSERT en detalle_asientos, antes del commit. No se alteró el ERP ni se simuló almacenamiento:

| Fallo | Visible en escritor antes de lanzar excepción | Observador y resultado posterior |
| --- | --- | --- |
| Compra | Stock 20; segunda factura/línea, lote, kárdex, CxP, asiento y dos líneas ya escritos; nivel 2 | No vio cambios sin commit; después el snapshot completo volvió al estado de compra aprobada, stock 10 |
| Merma | Stock 7; segunda merma, salida y dos líneas contables ya escritos; nivel 2 | No vio cambios sin commit; después snapshot completo idéntico al saldo previo, stock 8 |

La evidencia contiene esos snapshots no confirmados del escritor, la comprobación de aislamiento del observador y la lista de aserciones que exige igualdad posterior y nivel final cero. Son rollbacks de filas InnoDB reales, no rechazos anteriores a INSERT.

Estado final observado: 2 artículos (H01 y W02), 1 factura/línea, 1 lote, 2 movimientos de kárdex, 1 CxP, 1 merma, 2 asientos y 4 líneas contables. Sin documentos huérfanos de los intentos revertidos.

## 5. Errores, archivos y límites

Una dependencia del recorte W01, providers.deleted_at, se detectó al revisar SoftDeletes antes del escenario y se añadió sin reconstruir. La primera carga del runner falló antes de SQL por una colisión entre nombres W02.php/w02.php en Windows. Fue un error del arnés: se separaron W02Support.php y w02-integration.php, se comprobó su carga y se repitió la selección. La ejecución siguiente pasó completa; no se repitió después del éxito. No hubo errores del caso de negocio que requirieran cambiar servicios.

Cambios exclusivamente en `tests/LabWindows/`, este informe, cuatro JSON bajo `docs/lab-w02/` y evidencia/log sintéticos dentro de `E:\salon-lab-w01`. Identity.php recibió opciones explícitas para los grants DDL por tabla y la lista ampliada de objetos; su modo W01 conserva comprobaciones estrictas. El bootstrap W02 reutiliza bootstrap.php y añade DatabaseManager sobre el mismo PDO, actor autenticado sintético, sesión array, redirección y logger reales. No son mocks de dominio o persistencia.

Verificación final: lint de 13 PHP y parser de 13 PowerShell correctos; JSON, número de aserciones/escenarios y hashes de evidencia/DDL comprobados. Después del éxito solo se hicieron comprobaciones de archivos, sin repetir escenarios ni SQL.

Selección realizada:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/run-w02.ps1
```

El launcher **rechaza una corrida ya completada**; no es un reset/replay automático. DDL y preflight inicial también son de aplicación única. No ejecutar de nuevo LAB-W01 como reset: su guarda de nueve tablas rechaza el esquema ampliado deliberadamente. La evidencia W01 se conservó. Los JSON originales W02 están en `E:\salon-lab-w01\evidence`; las copias enlazadas no contienen credenciales.

Cobertura: servicio real de compra/aprobación y controlador real de merma, transacciones/savepoints, valoración, libro y contabilidad. No kernel/middleware HTTP, PIN/roles de aprobación, autenticación empresarial, concurrencia, reversión H04, fraccionables V2, IVA o landed cost con ajustes. Rechazar segunda aprobación no demuestra idempotencia universal al crear dos facturas nuevas; ese contrato no existe y no se inventó. El catálogo manual es únicamente un fixture de las reglas técnicas vigentes; no resuelve AC-05 ni sustituye decisiones del contador.

No hubo conexiones a salon_erp, salon_erp_test o salon_erp_bootstrap_check, ni cambios en Laragon, datadirs/configuración históricos, migraciones originales, código funcional, H03/H04/H06/R01, AC-04/AC-05 o políticas económicas. Sin backups, restauraciones, seeders generales, suites generales o Git de escritura. La instancia manual permanece activa, con el mismo UUID/configuración y datos sintéticos conservados. No se inició otro módulo.
