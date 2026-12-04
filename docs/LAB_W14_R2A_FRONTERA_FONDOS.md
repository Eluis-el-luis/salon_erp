# LAB-W14-R2A — Frontera operativa del fondo F1c

Fecha: **2026-12-04**. Autoridad: LAB-W14-R2A y DEC-12, SGA-ERP-DEC-01 v1.0. **La implementación actual no permite acreditar una sesión F1c exclusiva frente a todos los escritores inspeccionados. F1c permanece cerrada.** Se entrega diseño de contención, inventario trazable y contrato de evaluación aislado; no se instala esa contención ni se registra un proveedor operativo. Se caracteriza además una incompatibilidad del validador de reversas con el cobro/vuelto desglosado, sin corregirla.

**No hubo conexión a ninguna base, SQL, DDL o negocio.** El estado 44 tablas / 30 operaciones F1c procede de [R1B](LAB_W14_R1B_FINALIZACION_ESQUEMA.md), no de una lectura SQL nueva. La diferencia histórica W11 de C$37,50 no se corrigió ni se consultó de nuevo. No hay aprobación externa ni demostración de separación física empresarial.

## 1. Reconocimiento y evidencia

Se revisaron AGENTS.md, [DEC-12](DECISIONES_PROVISIONALES_PROTOTIPO.md), [matriz de implementación](MATRIZ_DECISIONES_IMPLEMENTACION.md), [F1c](H04_F1C_REEMBOLSO_DOCUMENTADO_IMPLEMENTADO.md), [W14](LAB_W14_REEMBOLSO_F1C_SQL.md), [R1B](LAB_W14_R1B_FINALIZACION_ESQUEMA.md) y [F1b SQL R2](LAB_W13_R2_INTEGRACION_FUNCIONAL_F1B.md). La investigación siguió rutas, controladores, servicios y sumideros reales de fondos, pagos y contabilidad; no ejecutó Artisan route:list ni bootstrap de aplicación.

Se inspeccionaron estáticamente **190 archivos PHP de app/routes**, con **41 archivos candidatos** en el barrido acotado de contabilizaciones, reversiones, modelos operativos y Caja. El [inventario verificable](lab-w14-r2a/inventory-verified.json) conserva esos candidatos con archivo/hash/línea, además de las 28 filas revisadas y sus anclas de método. El [catálogo](../tests/LabWindows/w14-r2a-writers.json) incluye para cada fila: entrada, ejecutor, fuente documental, cuenta/efecto, identidad de fondo, locks, disponibilidad, permisos y riesgo.

SHA-256 del catálogo: `8d778ed3bb100a937f94ea41d6564837871b0ea5488f0f45c97971a99179c91c`. Se conserva también `inventory.json`, primera extracción; la extracción final trata correctamente las llaves de interpolación PHP al delimitar métodos. No se modificaron fuentes de aplicación para producir las anclas.

**Límite:** el barrido y los grupos inspeccionados no son una prueba exhaustiva de alcanzabilidad dinámica. Hay resolución por contenedor, relaciones polimórficas, llamadas directas de servicios/modelos y posibles procesos o SQL ajenos. No se encontraron directorios app/Jobs, app/Listeners o app/Observers en este árbol; eso no demuestra ausencia de consumidores externos. routes/console.php declara inspire; no se ejecutaron comandos ni workers. No se inspeccionaron credenciales o `.env` para inferir usuarios externos.

## 2. Matriz de escritores

**A** = atribuidos/coordinados en la ruta F1c existente, sin acreditar todavía exclusividad externa. **B** = exclusión lógica verificable en una rama o ruta expresamente delimitada, no segregación física. **C** = ambiguos, no atribuidos o con entrada directa no contenida que impiden cerrar el inventario. Resultado: **4 A / 5 B / 19 C**. Una rama B no convierte en B sus llamadores alternativos ni su sumidero público.

Permisos web comunes: auth y role. El código vigente de RoleMiddleware da bypass a **alvaro**, no a admin; prevalece la implementación sobre comentarios/documentos antiguos. POS/caja/cambio están en recepcion/contador/admin; proveedores/bancos/retiros en admin/contador; gastos/asientos/períodos en alvaro/contador; RRHH/compras en admin; aprobación en alvaro, con su bypass. PIN es una autorización de actor y no una prueba de origen del efectivo. Las entradas PHP directas no heredan automáticamente middleware o PIN de su controlador.

### A. Rutas F1c atribuidas

| ID / entrada | Fuente y cuenta/efecto | Fondo, locks y disponibilidad | Garantía actual / dependencia |
| --- | --- | --- | --- |
| A01 — POST /caja/abrir, CashRefundFunds::open | cash_sessions/fund_evidence; apertura declarada, sin nuevo asiento de aporte | Propietario y sesión nueva; usuario X en controlador; turnos X; usuario S en servicio; centavos | PIN y rol de montos, Gate, evidencia sintética; falta exclusión externa |
| A02 — POST /sales, LibroPagosService::registrar | Venta marcada y pagos; 1.1.1 recibe cobro y entrega vuelto | refund_cash_session_id y pagos.cash_session_id; usuarios S → sesión X; pagos X; validación de neto | NIO efectivo, actor/cajero/propietario, turno abierto. La aritmética de registro conserva floats normalizados; la validación/proyección F1c usa centavos |
| A03 — POST /ventas/{id}/anular marcado | cash_refunds + detalle de pagos; REV-ING acredita Caja **una vez**; delta operativo negativo | Usuarios S ordenados → sesión X → venta X → comprobante/pagos X → inventario/asientos; position actual en centavos | PIN en controlador; supervisor/evidencia/versión en servicio; UNIQUE durable. Falta testigo de exclusividad |
| A04 — consulta/cierre F1c | cash_sessions, proyección y ARQ si diferencia | Sesión propia; usuarios S → sesión X → libro; misma position que reembolso | Coordinación de cierre existente; demo propuesta exige diferencia cero. Actualmente puede emitir ARQ por diferencia |

Anclas principales: CashRefundFunds.php:29, LibroPagosService.php:34, CashRefundService.php:76 y CajaController.php:138. El detalle completo y hashes están en el inventario, sin asumir que el nombre de una sesión constituye exclusividad.

### B. Exclusiones condicionadas

| ID / rama inspeccionada | Cuenta y documento | Exclusión demostrable por código / límite |
| --- | --- | --- |
| B01 — CompraService, **solo crédito** | COM: inventario/IVA contra 2.1.1 y CxP | No mueve Caja en esa rama. Fijar condición y fuentes del servidor; contado/aprobación/anulación no se excluyen por inferencia |
| B02 — BancoController::depositar/transferir, selección explícita de sesión | Transferencia/DEP y libro bancario; Caja/banco | FondosService::resolver rechaza sesión marcada F1c antes de operar. Bancos X preceden al resolver; no se afirma mutex de sesión en esta ruta. Entrada contable directa es C17 |
| B03 — MesaCambioController::store, selección explícita de sesión | Operación de divisas y asiento; NIO/USD/banco | Mismo rechazo del resolver para origen y destino F1c; saldo USD usa X. No contiene DivisaService/contabilidad llamados directamente |
| B04 — Cargo/abono **solo bancario** | Movimiento/CBA; banco contra gasto/costo/ingreso | BankBalanceService fija banco y AccountIntegrityService limita contrapartida. Excluir solo tras verificar mapeo real de banco a cuenta distinta de Caja; no basta el nombre banco |
| B05 — POST /periodos/{periodo}/cierre | Cierre fiscal: clases 4–7 y 3.2 | Vector inspeccionado no mueve 1.1.1; sí puede interferir en períodos. No se admite su ejecución concurrente durante la demo mínima |

### C. Escritores y entradas sin exclusividad acreditada

| ID / entrada y ejecutor | Fuente y efecto | Sesión / locks / disponibilidad | Riesgo que requiere contención |
| --- | --- | --- | --- |
| C01 — POST /sales y facturarCita; VentaController::store | Venta/pagos; 1.1.1 o USD | NIO tradicional sin sesión por línea; agenda/artículos/venta; cobertura comercial | rejectLegacy solo contiene el turno que descubre; otro usuario o llamada directa no queda excluido |
| C02 — AprobacionService::aprobarVenta | Payload retenido → inventario/pagos/ING | Agenda → venta → inventario → LibroPagos; turno del cajero/aprobador, fallback | Puede reconocer Caja sin una fuente operativa atribuida a F1c; no equivalen retención/aplicación/cobro |
| C03 — VentaController::cobrar | COB/pagos de emitida | Venta X antes de LibroPagos; turno descubierto; cobertura de total | No es creación prospectiva; orden potencial venta → sesión, fuera de la rama inicial |
| C04 — VentaController::anular sin F1c | Originales/REV, físico según F1a/F1b/V2 | Agenda/venta → efectos/pagos/asientos; no disponibilidad NIO | Reversa de Caja no acredita desembolso ni fondo. F1a y demás puertas se conservan |
| C05 — PagoProveedorService::registrar | CxP/recibo/PXP-PAGO; haber 1.1.1 si efectivo | CxP X → pagos X → contabilidad; valida saldo de deuda, **no efectivo** | Sin sesión o mutex de fondos; servicio público evita cualquier filtro solo de ruta |
| C06 — RetiroController::store | Retiro/RET; debe 3.3, haber 1.1.1 | Transacción, sin fondo/disponibilidad/mutex de sesión | Actor no identifica bóveda; no se reescribió el controlador |
| C07 — ContabilidadController::storeGasto y contabilizarGasto público | GST; haber 1.1.1 si efectivo | Período/transacción; sin sesión o disponibilidad | Cuenta válida y asiento cuadrado no acreditan origen del dinero |
| C08 — CajaChicaController::index/store | Caja chica/movimiento/CCH; haber 1.1.1 | ID propio de caja chica; suma fondo−gastos, sin mutex F1c | No hay enlace de segregación física. index incluso crea fondo técnico legado; no se invocó |
| C09 — CompraService::registrarFactura/aprobarFactura contado | Factura/líneas/COM; haber 1.1.1 | Factura, usuarios/artículos/lotes; sin fondos disponibles | La aprobación puede producir salida posterior sin atribución; crédito B01 no habilita contado |
| C10 — CompraService::anularFactura | REINV-COM; contado efectivo debita 1.1.1 | Factura X → CxP/pagos X → usuarios/artículos/lotes → asientos | Reembolso del proveedor contable sin evidencia operativa de recepción; no usarlo para nutrir el fondo |
| C11 — NominaService::procesar / contabilizarColillaNomina | Corrida/colilla/NOM; Caja/custodia/banco | Empleados/colillas/fuentes/cuotas; cap laboral, sin disponible de turno | Método banco tampoco basta: absorción de custodia puede debitar 1.1.1 |
| C12 — NominaService::anular | REV-NOM y reapertura de fuentes | Corrida X → colillas/fuentes/cuotas → asiento | Reversa monetaria no documenta efectivo devuelto/retirado de una sesión |
| C13 — ContabilidadService::contabilizarNomina legacy | Asiento de payroll; 1.1.1 si efectivo | Sin sesión; período/transacción | No se encontró llamador de escritura vigente; método público permanece. Lectura histórica no lo convierte en seguro por defecto |
| C14 — AdelantoController::store/destroy | advances y movimiento contrario/CXC; Caja entra o sale | Sin sesión ni mutex de fondo; transacción | Cobro/adelanto no pasa por pagos.cash_session_id; no inferir exigibilidad o fondo |
| C15 — RrhhController::propinasStore / contabilizarRegistroPropinas | PRO: 1.1.1.3 contra 2.1.6 | Custodia sin sesión F1c; transacción | Cuenta distinta no prueba billetes separados. No se mezcla custodia o nómina con la demo |
| C16 — AsientoManualController::store/reversar | MAN/REV; cuenta elegida puede ser 1.1.1 | Original X para reversa; período; sin fondo | DetalleAsiento::create evita una guarda colocada solo en ContabilidadService |
| C17 — Entradas contables directas | Venta/cobro, transferencia, cambio, nómina, REV | Algunas relaciones traen ubicación; sin requerir frontera común | contabilizarTransferencia y contabilizarOperacionCambio resuelven relaciones/cuentas sin pasar por resolver/rejectLegacy. cuentaContableNio tampoco es una guarda |
| C18 — Apertura/cierre/arqueo tradicionales | Sesión/ARQ; 1.1.1 contra 7.3/7.4 si diferencia | Usuario/sesión X en controlador; efectivo por cajero/fecha | Apertura automática puede heredar el último cierre de **cualquier usuario**, incluido uno prospectivo si no se excluye expresamente |
| C19 — Modelos, SQL directo y DivisaService público | Pago, SesionCaja, DetalleAsiento y saldo_moneda | FK/CHECK/nullable/polimorfismo; Divisa bloquea saldo X | No existe guarda común en modelos/conexión. El método de moneda acepta código/ubicación y no acredita F1c; no confundir su saldo con position |

Los C no prueban que una operación concreta haya tomado billetes de un fondo sintético: **prueban que falta evidencia para excluirlo o atribuirlo**. Tampoco alteran por sí mismos la proyección F1c, precisamente porque esa proyección no los lee. Las dos afirmaciones son distintas.

Quedan además fuera del permiso de demostración: cambios de catálogo/mapa contable, restauraciones, importaciones, DDL, escrituras administrativas y conexiones externas. No son nuevos cobros del libro F1c, pero pueden invalidar identidades o saltar el límite; deben estar indisponibles o verificablemente excluidos, no autorizados por omisión.

## 3. Contrato del fondo sintético

Modalidad **una sesión y un propietario**, creada desde cero con apertura **C$0** para la primera demo. Debe persistir evidencia de versión, mode=synthetic, actor, referencia, confirmación y conteo; nada se hereda del último arqueo. Cuenta compartida 1.1.1 no se utiliza como identidad del efectivo. El identificador de fondo será la sesión efectiva más origen/propietario/evidencia, bajo capacidad y conexiones verificadas.

Se admiten exclusivamente apertura, venta F1b/F1c nueva de producto ordinario NIO efectivo, cobro/vuelto atribuidos, reembolso completo documentado y cierre exacto. La preparación de compras **a crédito** se realiza antes de armar la demostración; no se desembolsa una compra al contado desde el fondo. No se incorporan movimientos externos ni se añade un segundo libro de dinero.

```text
Disponible en centavos
  = apertura acreditada
  + pagos NIO vinculados a la sesión
  − vueltos NIO vinculados
  − cash_refunds recorded vinculados
```

Se conservan los pagos de la venta anulada y se descuenta su comprobante una vez. REV-ING se usa para conciliar el único crédito contable de Caja, **no** como otro delta operativo. Ejemplo de contrato: 0 + 25000 − 5000 − 20000 = 0. No se suman saldos generales de Caja, reversiones de nómina o entradas de otros módulos.

Un intento externo de usar ese fondo debe rechazarse antes de cualquier escritura de negocio. Toda omisión de fondo, documento incompatible, cuenta/origen contradictorio, fuente histórica, recibo duplicado o testigo de cierre incompleto detiene la operación, sin fallback. El replay íntegro conserva el comprobante original sin nueva salida; otra intención para la venta/UUID es conflicto.

El conteo de cierre de esta demo debe coincidir con la proyección, sin operaciones prepared pendientes. Una diferencia no se oculta emitiendo ARQ para lograr conciliación. Es una **restricción técnica de la demostración propuesta**, sin cambiar DEC-12 o la política empresarial de arqueos. Hoy el controlador permite ARQ; restringir la rama de demo requiere autorización posterior.

## 4. Alternativas evaluadas

| Alternativa | Seguridad y doble conteo | Cambios / compatibilidad | Concurrencia y pruebas | Garantía alcanzable / límite |
| --- | --- | --- | --- | --- |
| A — Fondo dedicado separado de tradicionales | Coherente si cada escritor tiene origen físicamente/operativamente segregado y verificable. Un ID, nombre o cuenta auxiliar no basta | Requiere identidad de bóveda y exclusión efectiva de escritores C, quizá contrato de datos adicional. No reasigna historia | Mutex por fondo; pruebas de targeting, operaciones no atribuidas y cierre | No existe hoy evidencia suficiente. Separar cuentas tampoco separa efectivo. **No seleccionada como solución suficiente** |
| B — Atribuir todos los externos al fondo | Permitiría disponibilidad común si cada documento produce un delta exacto e identidad durable | Ampliación considerable de AP, retiros, gastos, compras, nómina y reversas; riesgo de doble registro y lectores históricos | Orden global de locks y regresión cruzada extensa; validación SQL por módulo | Útil para producto futuro, excede R2A y el contrato inicial; **descartada para esta demo mínima** |
| C — Contención temporal verificable | Denegar escritores incompatibles mientras la demo esté armada; permitir solo A con fuente y contexto probado. Cuenta general no es el libro operativo | Frontera común en servicios y sumideros, control de ejecución y cierres; cambios acotados pero **aún no autorizados**. Fuera de demo conservar comportamiento histórico | Coordinador antes de locks, sesión X, lectura actual; negativos de entrada directa, apertura/cierre y carreras | **Seleccionada como diseño mínimo viable condicionado**. No demuestra efectivo empresarial ni resiste por sí sola SQL hostil con credenciales |

Se selecciona **C con una sesión sintética dedicada**, no A basada solo en una declaración de segregación. Congelar rutas solo en interfaz, elegir un usuario distinto o detener manualmente otros usos sin prueba no satisface C. Si no puede cerrarse el inventario de escritores/procesos, la alternativa sigue bloqueada: **no hay proveedor que pueda autorizar legítimamente con el código actual**.

## 5. Frontera lógica y puntos de contención futuros

Dos niveles obligatorios, con denegación por defecto de entradas no reconocidas:

1. **Entrada de caso de uso:** establece contexto tipado en la conexión real, inventario/versiones sellados, identidad de corrida/sesión/actor, intención y dueño de transacción. Se ejecuta antes de adquirir locks de negocio. Un servicio público directo debe establecer el mismo contexto o rechazar; no depende de middleware.
2. **Sumidero:** antes de persistir pagos, comprobantes, cambios de sesión y líneas de fondos, exige contexto vigente y compatibilidad de fuente/cuenta/importe. No adquiere tarde el coordinador ni inventa contexto. Las llamadas directas de ORM/query builder y conexiones alternativas también requieren interceptación o exclusión verificable.

Durante la demo, todos los escritores C quedan denegados, incluso si el actor es supervisor. B tampoco se ofrece como operación concurrente salvo exclusión técnica expresamente comprobada: preparar a crédito antes de armar es más acotado. Cuenta, catálogo, período, versión o huella que cambien invalidan el testigo.

La aplicación no tiene actualmente estos dos niveles. Los modelos Pago, SesionCaja y DetalleAsiento no implementan una frontera de exclusividad. Un observador Eloquent aislado es insuficiente para DB::table/raw PDO; una guarda solo en ContabilidadService no cubre asientos manuales o cambios operativos previos. La futura contención debe rechazar esas vías o ejecutarlas únicamente dentro del manifiesto controlado, antes de mutar datos.

Además se necesita acreditar el perímetro de ejecución: procesos PHP identificados, una conexión de escritura verificada por proceso, observador solo lectura, sin HTTP/worker/tareas desconocidas sobre ese fondo, credenciales administradas fuera del runner, ausencia de canales de escritura ajenos no contenidos. Cambiar o detener procesos ajenos no está autorizado aquí. Con las credenciales DML generales existentes, **la aplicación no puede prometer impedir SQL arbitrario no cooperante**; esa posibilidad bloquea la capacidad si no puede excluirse en el entorno de ensayo. Un snapshot posterior detecta divergencia, no reemplaza la prevención.

## 6. Contrato de locks propuesto

No se reutiliza un usuario como mutex global: agregaría un lock X antes de usuarios S ya compartidos con inventario y puede crear ciclos con operaciones de otro usuario. Tampoco se bloquea indefinidamente la fila del fondo desde un PDO controlador, porque impediría a los trabajadores obtener su propio lock de sesión.

Para la demo se propone **un único coordinador de conexión ajeno a las filas de negocio**, implementable como named lock MySQL de nombre fijo derivado de UUID/esquema, no del cliente; timeout acotado y nombre ≤64 caracteres. GET_LOCK es cooperativo, se libera explícitamente o al terminar la conexión y **no se libera con COMMIT/ROLLBACK**; requiere un ciclo de vida propio y no sustituye locks InnoDB. [Contrato de named locks MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/locking-functions.html).

Este es un diseño, **no SQL ejecutado ni un lock instalado**. Condiciones de implementación/ensayo:

- Adquirir el coordinador una sola vez en el PDO efectivo, **antes** de usuario/caja/venta/CxP/banco/artículo/período. Si una entrada ya tiene locks/transacción y carece del contexto, rechazar; no intentar adquirirlo tarde.
- Al armar/cerrar la demostración, usar ese mismo coordinador para drenar operaciones anteriores y comprobar el estado durable del contexto. Debe existir evidencia persistida y verificable de armed/draining/closed en el contrato de demo; una bandera en memoria o timeout de una declaración no desarma automáticamente una sesión tras caída. El almacenamiento exacto en evidencia JSON existente debe revisarse antes de implementarlo; no se agrega DDL aquí.
- Después de obtenerlo: transacción exterior → usuarios S en orden numérico → sesión X → venta/fuentes/pagos/comprobante → artículos/lotes y movimientos → contabilidad. Revalidar campos descubiertos previamente y disponibilidad con lecturas actuales.
- Mantener el coordinador hasta que termine el **commit/rollback exterior**. Llamadas internas solo validan contexto, no vuelven a GET_LOCK recursivamente ni lo liberan al confirmar un savepoint. Ante pérdida de conexión invalidar la capacidad; no reconectar ni reintentar la operación comercial automáticamente.
- Un sumidero sin contexto rechaza antes de escribir. El coordinador solo resuelve TOCTOU si **todos** los escritores pertinentes participan o quedan excluidos por una protección efectiva.

Órdenes observados y riesgos concretos:

| Camino actual | Orden relevante | Consecuencia para la contención |
| --- | --- | --- |
| F1c reembolso/cierre | Usuarios S → sesión X → documentos/libro; restitución llega después a artículos/lotes/asientos | Mantener orden interno; relectura tras sesión X. No introducir banco o CxP dentro del fondo |
| Apertura | Usuario propio X → consulta turnos X; servicio vuelve a usuario S | Adquirir coordinador antes; no inventar otro lock global de usuario |
| Cobro emitida | Venta X → LibroPagos | No insertar después un nuevo mutex de fondo; bloquear esta rama durante demo |
| AP | CxP X → pagos X → contabilidad | Guardia en entrada antes de CxP; el sumidero no solicita tarde sesión/coordinador |
| Banco/cambio | Bancos X antes de resolver sesión; saldo USD X | No ampliar ahora estos caminos a F1c, ni invertir bancos/sesión |
| Compra | Factura/CxP y artículos/lotes según fase; contabilidad | Preparar a crédito antes de demo; futuras carreras requieren análisis propio |

El coordinador serializa deliberadamente el alcance mínimo. No se afirma escalabilidad por fondo ni ausencia universal de deadlocks. Probar carreras con un proceso A que ya posea un lock de negocio antes de pedir el coordinador es un negativo de protocolo, no un orden autorizado. Cierre contra reembolso debe terminar en un orden único y revalidar el estado; nunca confirmar ambos contra una sesión ya cerrada.

## 7. Cambios funcionales que necesitan autorización posterior

**No implementados en R2A.** Paquete de contención propuesto, sin reescribir importes, cuentas o políticas:

| Área/archivos futuros | Cambio mínimo necesario | Prueba obligatoria |
| --- | --- | --- |
| Nuevo coordinador/contexto de demo y adaptador de evidencia | Identidad efectiva, vida de transacción/lock, inventario y ejecución cerrados; default deny | Otro PDO, reconexión, timeout, caída, contexto falsificado, liberación prematura |
| CashRefundFunds/Gate/Service y LibroPagosService | Consumir testigo de frontera real, no solo versión; mantener validación y libro únicos | Entrada directa sin contexto, otro fondo, falta de cobertura, replay y saldo |
| CashRefundService::mirror | Revisar la exigencia de una sola línea de Caja para admitir el vector original desglosado que ya emite contabilidad, conservando espejo exacto y neto acreditado; véase hallazgo §8.1 | Cobro 250/vuelto 50 con contabilización real, varias líneas, moneda/cuenta ajena, reversa alterada, cero doble crédito |
| CajaController / apertura y lectores tradicionales | Contener apertura/cierre paralelo; excluir fondo prospectivo del autoarrastre histórico; cierre demo sin ARQ de diferencia | Otro usuario, cierre F1c seguido de apertura tradicional, discrepancia/operación prepared |
| PagoProveedorService::registrar y RetiroController::store | Guardia temprana común que deniegue estas operaciones en demo; sin cambiar lógica económica | Invocación directa, actor diferente, transacción ya iniciada, cero filas/saldo/asientos al rechazar |
| CompraService/AprobacionService, gastos, adelantos y nómina | Integración temprana con la misma denegación o adaptador que la haga ineludible; no atribuirles historia F1c | Llamada directa, método banco con absorción Caja, compra contado/aprobación/anulación |
| ContabilidadService y AsientoManualController | Guarda antes de resolver/postear fondos y al sumidero; no autorizar fuente incompleta por cuadrar | Contabilización directa, MAN/REV que selecciona Caja, transferencia/cambio sin resolver |
| Pago/SesionCaja/CashRefund y líneas contables, acceso de conexión | Interceptar o impedir escrituras no coordinadas; cubrir ORM y query builder/raw dentro del perímetro aprobado | Eloquent directo, DB::table, fuente/cuenta distinta, nueva conexión, escritor desconocido |
| Control de ejecución del laboratorio | Lista de procesos/conexiones y versiones de código acreditados, cancelación/terminación solo propios | Intento de escritor ajeno; credencial/canal no contenido mantiene capacidad cerrada |

Cambios en gastos/nómina son solo **dependencias de frontera propuestas**, no autorización para tocar su contabilización. No se ha decidido una nueva política de atribución de esos movimientos. Si cubrir todos los sumideros exige un despliegue o DDL adicional, se debe diseñar y autorizar por separado; no relajar el contrato para habilitar R2B.

## 8. Contrato preparado y pruebas aisladas reales

Archivos nuevos:

- `tests/LabWindows/w14-r2a-writers.json`: matriz explícita de 28 grupos.
- `tests/LabWindows/w14-r2a-inventory.php`: inventario offline con fuentes/huellas/anclas y barrido acotado.
- `tests/LabWindows/W14R2AFrontier.php`: interfaz **BoundaryEvidence**, estados/operaciones tipados y **FrontierSpecification**, solo en namespace de tests.
- `tests/Isolated/H04FundBoundaryR2A/FundBoundaryTest.php`: pruebas del diseño y guardas reales acotadas.
- `tests/LabWindows/w14-r2a-snapshot.php`: preservación de archivos locales, sin autoload o SQL.

BoundaryEvidence exige inventario cerrado en entradas y sumideros, coordinador de la conexión antes de locks y mutex de la sesión. **No hay adaptador operativo**: no implementa CashRefundAuthorization, no abre PDO y no se registra en la aplicación. FrontierSpecification solo valida precondiciones; no emite permisos ejecutables ni modifica pagos/fondos. Su doble acepta cobertura hipotética explícita para probar el contrato positivo; no se reutiliza para autorizar el inventario real. Con los C actuales, la prueba de cobertura real propuesta rechaza antes de avanzar.

Pruebas nuevas: fondo atribuido hipotéticamente válido; evidencia incompleta; escritor sin fondo/diferente propietario; caja tradicional sin conversión; cuenta/flag insuficientes; centavos exactos y saldo insuficiente; doble solicitud de salida por venta/UUID/huella; sesión cerrada o comprobante prepared; cierre con diferencia; mutex/contexto ausentes y conexión diferente; escritor reclasificado; exclusión real de FondosService::efectivoNioDisponible y CashRefundFunds::rejectLegacy **antes de consultas**.

| Ejecución explícita | Casos | Aserciones | Fallos |
| --- | ---: | ---: | ---: |
| FundBoundaryTest nuevo, ejecución final | **17** | **56** | 0 |
| F1c seleccionado: gates, contexto directo, escritores legacy, libro/mutex | **7** | **23** | 0 |
| F1b seleccionado: gate cerrado/no capacidad, F1a y no fallback | **3** | **11** | 0 |
| F1a seleccionado: documental sin efectos, entrada directa, transacción, captura y comisión pagada | **6** | **46** | 0 |
| Encaminamiento V2 aislado | **4** | **30** | 0 |
| Total final, archivos seleccionados | **37** | **166** | **0** |

Son **17 casos nuevos** y **20 regresiones seleccionadas**, no una suite general. Se ejecutó PHP 8.3.30 con `-n`, solo mbstring adicional; el bootstrap aislado exige cero drivers PDO y no carga php.ini, `.env`, bootstrap empresarial o tests/TestCase.php. Cada archivo de regresión corrió en proceso separado. Resultados JUnit: [frontera final](lab-w14-r2a/frontier-tests-verified.xml), [F1c](lab-w14-r2a/f1c-regression.xml), [F1b](lab-w14-r2a/f1b-regression.xml), [F1a](lab-w14-r2a/f1a-regression.xml), [V2](lab-w14-r2a/v2-regression.xml).

La primera ejecución fue 16/52 satisfactoria, conservada en `frontier-tests.xml`. Al añadir la caracterización contable, el intento `frontier-tests-final.xml` alcanzó 17 casos/56 aserciones pero terminó con **un error de limpieza del arnés**: faltaban delimitadores en una rama else del restablecimiento del resolver Eloquent. Se corrigió solo el test; el resultado definitivo es 17/56, cero errores. Ambos intentos se conservan; no se suman sus casos/aserciones repetidos al total final.

Ejemplo reproducible, **sin SQL**:

```powershell
& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -n `
  -d extension_dir=E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/ext `
  -d extension=mbstring vendor/phpunit/phpunit/phpunit `
  --no-configuration --do-not-cache-result --colors=never `
  --bootstrap tests/Support/h04-f1a-bootstrap.php `
  tests/Isolated/H04FundBoundaryR2A/FundBoundaryTest.php
```

Regresiones: archivos H04F1c/CashRefundTest.php, H04F1b/UnitInventoryTest.php y H04F1a/H04LegacyContainmentTest.php seleccionados por los nombres descritos; H04V2RoutingContainmentTest.php completo. No se ejecutó tests/bootstrap.php, Artisan, migraciones ni launchers SQL.

**Qué no prueban:** BoundaryDouble simula cobertura/locks; UnitInventoryMemory simula persistencia/transacciones; los emisores contables de esas regresiones incluyen dobles. No hay evidencia nueva de bloqueo MySQL, atomicidad InnoDB, identidad actual de servidor, fondos físicos, ausencia de writers externos o cobertura HTTP completa. La prueba de entrada directa del diseño no demuestra que PagoProveedorService o RetiroController estén contenidos: **siguen sin esa guarda**.

### 8.1. Incompatibilidad adicional de cobro con vuelto

**Confirmada por código y por ejecución aislada del validador real; no ensayada en MySQL ni como anulación completa.** `ContabilidadService::contabilizarVenta` registra una línea de Caja por cobro y otra por el vuelto NIO: con el escenario previsto son DEBE 250 / HABER 50 de Caja y HABER 200 de ingreso. `reversarVenta` conserva las líneas e intercambia sus lados. El espejo queda equilibrado: HABER 250 / DEBE 50 de Caja y DEBE 200 de ingreso; neto de salida C$200.

Sin embargo, `CashRefundService::mirror` exige `originalCash->count() === 1` y `reverseCash->count() === 1`, además de DEBE original igual a amount y HABER cero. Ese contrato rechaza las **dos líneas válidas** de Caja. Los fixtures aislados F1c anteriores tienen cobro/vuelto en pagos, pero un ING neto de Caja 200 preparado por el arnés y un emisor de reversas doble; no ejercitan este desglose del contabilizador real.

El nuevo caso invoca mediante Reflection **el método privado real mirror** sobre originales/inversos equilibrados de dos líneas, en UnitInventoryMemory. Obtiene la excepción real «La cuenta/fondo original no concilia con el reembolso NIO», sin mutaciones y con nivel de transacción final cero. Los vectores se construyeron conforme a las ramas inspeccionadas; no se ejecutó el emisor contable completo ni se afirma un fallo SQL observado.

Esto es una dependencia funcional adicional para el futuro positivo 250−50−200, independiente del perímetro de fondos. Requiere autorización para revisar el validador conservando moneda/cuenta originales, vector espejo exacto y neto cobrado/desembolsado, sin consolidar o reescribir historia y sin contabilizar otra salida. No se modificaron servicios ni se ajustó la expectativa a un resultado favorable.

## 9. Preservación

Se fijó un baseline local de fuentes/config/rutas/migraciones/tests y evidencias/documentos anteriores, junto con AGENTS.md y Composer: **894 archivos**. La comparación definitiva por SHA-256 está en [preservation-final.json](lab-w14-r2a/preservation-final.json); se conservan la comprobación intermedia [preservation-after.json](lab-w14-r2a/preservation-after.json) y el baseline [preservation-before.json](lab-w14-r2a/preservation-before.json). Solo se agregaron los archivos propios listados y este informe/evidencia R2A.

No se accedió a salon_erp, salon_erp_test, salon_erp_bootstrap_check o salon_lab_core; tampoco se arrancó/detuvo un servidor, leyó secretos, alteró esquema/migración, usado Git o escrito evidencia W01–W14-R1B. Las 742 filas y la identidad del servidor se conservan como evidencia histórica R1B, **sin una revalidación SQL prohibida en esta fase**. Las puertas y configuración empresarial no se modificaron.

## 10. Riesgos residuales y garantía alcanzable

- Los 19 grupos C siguen abiertos técnicamente; basta uno sin contención para invalidar la capacidad. No existe hoy exclusividad operacional demostrada.
- UNIQUE/FK/CHECK actuales documentan relaciones e impiden algunas duplicaciones, no la procedencia física del efectivo ni escrituras externas en otros documentos.
- El coordinador propuesto es cooperativo y no protege frente a SQL arbitrario, administradores o procesos desconocidos; requiere control del perímetro y sumideros verificables.
- La apertura histórica y el cierre con diferencias son lectores/escritores que necesitan regresión propia. No convertir turnos antiguos o arrastrar sus saldos por inferencia.
- Colisiones con locks de bancos/CxP/agenda/inventario, commit incierto y muerte de proceso requieren MySQL real después de implementar la frontera. Los reintentos automáticos de negocio siguen excluidos.
- El validador actual de reversas no admite el cobro/vuelto desglosado del escenario 250/50. La cobertura anterior con emisor doble no sustituye la regresión pendiente del contabilizador real.
- Comprobante recorded y evidencia synthetic/business_verified=false documentarán una entrega del escenario, no una entrega empresarial de dinero. Se preservan las distinciones PIN/recepción/reversa/desembolso.

DEC-12 no cambia: NIO efectivo completo e inmediato, originales preservados, una sola salida contable/operativa. No se agregan cuentas, tasas, reglas laborales o modalidades nuevas.

## 11. Plan de validación SQL futuro, no ejecutado

Primero una intervención autorizada de **implementación de contención**, con pruebas aisladas sobre las entradas y sumideros reales. Solo después, integración SQL explícita:

1. Preflight íntegro de instancia/UUID/grants/esquema/preservación, sin reinterpretar W11 o marcadores anteriores.
2. Prueba sin negocio del coordinador: adquirir/verificar dueño desde PDO real, espera entre procesos, release tras commit/rollback exterior, caída/reconexión/contexto ausente y ausencia de liberación en savepoints.
3. Crear fondo nuevo con evidencia sintética/apertura cero; acreditar inventario cerrado y exclusión efectiva de todos los C. Intentar proveedores, retiro, gasto, asiento manual, ORM/query builder y contexto de otro PDO: rechazo **antes de escritura**, observador sin delta. Negativos de otro usuario/rol no pueden saltar la frontera.
4. Flujo real nuevo: cobro 250/vuelto 50/neto 200; restitución F1b histórica exacta; un comprobante 200, una REV-ING, delta operativo −200, disponible/cierre cero y originales intactos.
5. Duplicación/replay/conflicto y fondos incompatibles/insuficientes con fuentes legítimas; no fabricar movimientos no contratados para lograr un negativo.
6. Fallos después de físico, comprobante y salida/evidencia: escritor observa no confirmado, observador no; rollback íntegro, cero transacciones/locks propios pendientes.
7. Carrera reembolso/cierre y dos devoluciones contra el mismo fondo, con dos procesos/PDO, barrera y espera InnoDB. Registrar también la espera del coordinador: **no confundirla con espera de fila InnoDB**. Si el coordinador serializa antes de la fila, documentar esa granularidad y diseñar una prueba específica del mutex de sesión, sin inventar solapamiento.
8. Preservación final, grants sin cambios, cierres tradicionales sin conversión y retiro de la capacidad temporal del ensayo.

## 12. Criterios de autorización de LAB-W14-R2B

**R2B comercial no está listo para ejecutarse con el código actual.** Se necesita autorización independiente para los cambios funcionales de la sección 7; completar instalación DDL no los sustituye. Criterios verificables de entrada:

1. Todos los escritores C quedan contenidos o se acredita su exclusión concreta; catálogo/hash y procesos cubiertos, sin asumir que la lista está completa por los 190 archivos.
2. Guardas ineludibles en servicios y sumideros, con negativos reales de entrada directa y sin fallback. Lectores de apertura/cierre tradicional no convierten o heredan fondos F1c.
3. Protocolo de coordinador, estado durable y sesión probado, sin adquisición tardía o inversión de locks; fuentes/replay/rollback conservan F1a/F1b y demás puertas.
4. Incompatibilidad de mirror (§8.1) resuelta mediante cambio autorizado y regresión del vector contable real; el circuito positivo mantiene el cobro/vuelto propuesto sin asientos adicionales.
5. Perímetro SQL de ensayo, credenciales/procesos y conexión fija acreditados; si existe escritor no atribuible que no pueda excluirse, la capacidad sigue cerrada.
6. Solo entonces puede implementarse/probarse un proveedor CashRefundAuthorization de laboratorio, ligado al PDO/fondo reales y a ese testigo verificable, nunca a un booleano o nombre de sesión. Su registro empresarial permanece prohibido.

**R2A concluye con frontera diseñada y dependencias concretas, no instalada ni acreditada físicamente.** No se inicia R2B, F2/H03 o F3/H06 y no se presenta F1c como integrado funcionalmente en MySQL.
