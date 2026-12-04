# SGA-ERP-DEC-01 — Decisiones provisionales del prototipo

Versión **1.0**, fecha **2026-12-03**. Responsable interno: **desarrollador del proyecto, que autoriza esta línea base en la solicitud SGA-ERP-DEC-01**. Preparación: asistencia técnica de Codex. Alcance: diseño de un prototipo demostrable con datos sintéticos. No se atribuye al desarrollador identidad de contador o propietario ni se registra una reunión, firma o consentimiento externo.

**Se adoptan las políticas de este documento para el prototipo. La validación contable, laboral, fiscal y operativa externa sigue pendiente antes de producción.** La falta de respuesta externa deja de bloquear el diseño interno cuando aquí existe una decisión concreta. Los defectos e incompatibilidades de seguridad conservan su bloqueo técnico. Adoptar una política no equivale a implementarla o habilitar sus escritores.

Esta intervención solo creó este documento y [MATRIZ_DECISIONES_IMPLEMENTACION.md](MATRIZ_DECISIONES_IMPLEMENTACION.md). Sin SQL, conexiones a bases, migraciones, suites, cambios funcionales, activaciones ni operaciones Git. No se modificaron evidencias anteriores.

## 1. Autoridad, estados y control de versión

| Categoría | Significado y efecto |
| --- | --- |
| `ADOPTADA_PROTOTIPO` (AP) | Decisión interna seleccionada; permite diseñar su implementación y pruebas. Esta solicitud solo autoriza documentación; ejecutar cambios requiere otra intervención con alcance explícito. |
| `PENDIENTE_VALIDACION_EXTERNA` (VE) | Revisión profesional o empresarial todavía no recibida. Puede coexistir con AP; no impide ensayos sintéticos seguros bajo esta versión. Impide presentar la decisión como ratificada para producción. |
| `BLOQUEADA_TECNICAMENTE` (BT) | La ejecución actual no ofrece seguridad por defecto confirmado, incompatibilidad o ausencia de un invariante indispensable. Debe resolverse con código/esquema/evidencia, no quitando una guarda. |
| `DESCARTADA` (D) | Alternativa no seleccionada, con motivo registrado. No significa borrar cuentas o documentos históricos. |

El estado de decisión y el de ejecución son dimensiones distintas: AP+VE puede tener implementación pendiente, o una ruta actual BT. No se marca BT solo porque falte una respuesta del contador ni solo porque una característica aún no esté construida.

Cada ID DEC-* hereda responsable, fecha y versión de esta cabecera. La matriz complementaria fija dependencias, entrega y aceptación. Una modificación necesita una versión nueva, ID afectado, motivo, autor real y fecha, diferencias y efectos prospectivos. No se sobrescriben versiones/evidencias que sustentaron operaciones anteriores. Las decisiones externas futuras se registrarán solo al recibirlas, con alcance y soporte reales; no se rellenan aprobadores pendientes con nombres supuestos.

Las expresiones históricas «aprobado», «autorizado por propietario» o «verificado» en informes se conservan como antecedentes de sus intervenciones técnicas; **no se elevan aquí a aprobación formal del proceso empresarial o a dictamen profesional**. Esta versión sustituye, solo para continuar el prototipo, los bloqueos administrativos por falta de respuesta que resuelve expresamente; no altera los documentos anteriores ni sus resultados.

## 2. Reconocimiento y decisiones que estaban pendientes

Se revisaron [AGENTS.md](../AGENTS.md), [AC-04: habilitación y reversibilidad](AC_04B2B0_HABILITACION_REVERSIBILIDAD.md), [auditoría del piloto AC-04](AC_04B2B4C_AUDITORIA_FINAL_DEMO.md), [contrato AC-05](AC_05B3B0_CONTRATO_CLASIFICACION.md), [paquete del contador](AC_05B4B_PAQUETE_REVISION_CONTABLE.md), sus matrices, catálogo y seeders; H03-B2, H04-B/H04-R, H05/H06, H07/H08/H09/H11 y resultados W01–W11.

| Pendiente encontrado | Resolución provisional / decisión |
| --- | --- |
| AC-05: pertenencia, grupos, signos, comisiones/modelos, retiros, reembolsos, universos y cierre | DEC-02 y matriz completa de la sección 5; clasificación explícita para prototipo, sin cambiar atributos/asientos históricos. |
| H04: retorno a costo vigente/lote reciente y políticas de devolución | DEC-03/04: contención y retorno histórico con asignaciones y recepción acreditada; no ajustar W11. |
| H03/H04-B: guardas ligadas a una base de prueba protegida | DEC-05/06: conservarlas; proponer capacidad de laboratorio verificada por identidad real. No falsear nombres. |
| H06: varias participaciones, base de comisión y consumo | DEC-07: una prestación comercial, consumo único, comisiones independientes congeladas sobre bruto. |
| H09: reenvío accidental con saldo suficiente | DEC-08: identidad durable de intención, huella y unicidad; distinto pago requiere otra clave. |
| H11-B: remanentes anteriores, exigibilidad y anulaciones de adelanto | DEC-09: recuperación por antigüedad hasta fin del período, solo obligaciones vigentes documentadas y bajo cap; ampliar antes el contrato estructural. |
| H07/H08: cobertura, conceptos libres y legalidad del cálculo | DEC-10/11: conservar cobertura/conciliación y fórmulas actuales como hipótesis del software; bono tipado acotado; descartar deducciones arbitrarias. |
| Fondos: asiento de reversa frente a reembolso real | DEC-12: comprobante de devolución y desembolso atómico inicial NIO, sin duplicar la reversa contable. |
| AC-04: simulación frente a operación empresarial | DEC-13: conservar fronteras; una política provisional no convierte permiso simulation en business. |
| H05: precio/descuento/retención frente a venta aplicada | DEC-14: mantener contrato existente y sus estados distintos. |
| Historia y presentación de demostraciones | DEC-15: sin saldos iniciales inventados ni mezcla de ensayos con libros empresariales. |

Antecedentes SQL leídos, **no ejecutados nuevamente**:

| Informe | Aserciones aprobadas / fallidas | Alcance que sustenta; límite relevante |
| --- | --- | --- |
| [W01](LAB_W01_PRIMERA_INTEGRACION_WINDOWS.md) | 50 / 0 | Alta vacía, sin existencias ficticias. |
| [W02](LAB_W02_COMPRA_MERMA_INTEGRACION.md) | 72 / 0 | Compra/merma y rollback. |
| [W03](LAB_W03_CONCURRENCIA_INVENTARIO.md) | 81 / 0 | Compras/mermas concurrentes. |
| [W04](LAB_W04_CONCURRENCIA_CRUZADA.md) | 117 / 0 | Compra contra merma, ambos órdenes. |
| [W05](LAB_W05_ABONOS_PROVEEDORES.md) | 174 / 0 | Abonos y exclusión con anulación; no idempotencia universal ni nuevo libro bancario. |
| [W06](LAB_W06_CARRITO_VENTAS.md) | 136 / 0 | Venta/descuento/retención y rollback; no kernel HTTP completo. |
| [W07](LAB_W07_NOMINA_INTEGRACION.md) | 93 / 0 | Nómina básica y conciliación; no certificación de fórmulas legales. |
| [W08](LAB_W08_ADELANTOS_CUOTAS.md) | 125 / 0 | Cuota vigente y cap; no recuperación de atrasos. |
| [W09](LAB_W09_CONCURRENCIA_VENTAS.md) | 173 / 0 | Ventas competidoras; no idempotencia universal. |
| [W10](LAB_W10_ANULACIONES_REVERSAS.md) | 113 / 0 | Anulación con costo constante; no trazabilidad multilot demostrada. |
| [W11](LAB_W11_VALORACION_REVERSION_H04.md) | 88 / **1** | Caracterización válida de divergencia **C$37,50**, que permanece como defecto. |

## 3. Políticas funcionales adoptadas

### DEC-01 — Prototipo y producción separados

Estado AP+VE. Los documentos y futuras pantallas de demostración deben identificar datos sintéticos y reglas provisionales. Se pueden implementar y contrastar decisiones internas sin esperar al contador; no se presentará el prototipo como sistema empresarial habilitado. La autoridad actual no abre bases históricas, concede privilegios ni elimina controles.

### DEC-02 — Clasificación contable provisional explícita

Estado AP+VE. Adoptar la clasificación por cuenta de la sección 5 y perfiles de la sección 6. Separar catálogo, política de contabilización, presentación y edición emitida. Los códigos son referencias documentales; en implementación futura se resolverán a IDs verificados con fotografía de nombre/tipo/naturaleza/imputabilidad, sin importar IDs de test ni inferir equivalencia solo por prefijo. La selección de cuentas para asentar sigue teniendo su contrato de dominio y no se deriva de una clasificación de informe.

### DEC-03 — Contención H04

Política AP+VE; ruta heredada insegura BT hasta contención implementada. Mantener anulación documental de borradores/retenidas sin efectos y rechazo de contradicciones. Para una venta aplicada, rechazar restitución sin fuentes completas, valor original conciliado, asignaciones y recepción acreditada. Coincidencia de costos, PIN o existencia de un lote no sustituyen esa evidencia. No permitir fallback heredado desde una falla V2. W11 no vuelve a anularse ni se corrige automáticamente.

### DEC-04 — Restitución al origen y al valor histórico

Estado AP+VE; ejecución no fraccionable completa pendiente de implementación y trazabilidad. Adoptar A+B de [H04-R](H04_R_DISENO_CORRECCION_VALORACION.md): invertir cantidades/asignaciones efectivas y centavos del movimiento original; espejo exacto del CMV y actualización coherente del promedio artículo/kárdex. FIFO gobierna cantidades y lotes; promedio móvil gobierna valoración. No valorar al costo vigente ni al costo etiquetado del lote por sustitución.

En un fixture **nuevo** equivalente a W11 con asignaciones capturadas: 10 unidades, valor 350, promedio 35, lotes 5/5 y diferencia kárdex/mayor cero. El W11 existente permanece en 387,50/350. Historia sin asignaciones requiere revisión documentada separada; no reconstruirla mediante FIFO retrospectivo. Devolución parcial y venta mixta sin cobertura completa quedan fuera de la primera implementación por falta de contrato seguro, no por falta de opinión externa.

Sin restitución física, el camino V2 ya implementado conserva inventario/COGS y trata el ingreso conforme a su modalidad documentada; no equivale a neutralizar el servicio prestado. Se adopta esa separación para el prototipo, manteniendo guardas, constatación de prestación y agenda. No devolver materiales consumidos por un servicio prestado ni declarar recepción física por un espejo contable.

### DEC-05 — Consumo real H03

Estado AP+VE. Una fotografía inmutable por detalle/ejecución: modo estándar congela composición; modo completo exige ingredientes y ceros explícitos. Cantidades deben referirse a unidad/capacidad verificadas, sin negativos, ingredientes ajenos o duplicados. Cero real no dispara fallback a receta estándar. Aplicar consumo una vez; vincular movimiento y asignaciones al detalle. Cambiar receta después no cambia historia. Artículos fraccionables V2 no pueden entrar por escritores heredados.

[H03-B2](H03_B2_IMPLEMENTACION.md) y [H04-B §13](H04_B_REVERSIBILIDAD.md#13-implementación-h04-b-tras-aprobar-la-constatación-retrospectiva) acreditan implementación en su ámbito histórico de pruebas, no habilitación Windows. La tabla V2 exige `ml/gr/oz`, capacidad y estados cerrado/abierto: no convertir un producto ordinario a envase ficticio para aprovecharla.

### DEC-06 — Capacidad segura para laboratorio Windows

Estado AP. Proponer una capacidad específica emitida por servidor tras verificar endpoint `127.0.0.1:3317`, esquema `salon_lab_core`, UUID autorizado por manifiesto, datadir `E:\salon-lab-w01\data`, versión/binario/configuración, listener/PID, cuenta efectiva y grants exactos. Rechazar reconexión, conexiones alternativas, administrador en runner, rutas redirigidas y las tres bases protegidas. Provisionador DDL, runtime sin DDL/globales y observador SELECT separados.

Una adaptación futura reemplazará la dependencia de nombres históricos mediante ese verificador, conservando versiones/guardas H03/H04-B/H06 y opt-in interno de cada módulo. No simular `salon_erp_test`/`salon_erp_tester`, usar `.env` empresarial, fijar `sql_verified=true` sin evidencia o reutilizar privilegios AC-04. La identidad deberá comprobarse sobre el PDO realmente usado; la comparación de configuración sola no basta. Esta política no activa hoy ninguna capacidad.

### DEC-07 — Participación H06

Estado AP+VE. Adoptar el contrato prospectivo de [H06-P1](H06_P1_IMPLEMENTACION_AISLADA.md): `sale_details` ancla una prestación; participantes únicos por detalle, una fotografía/consumo por ejecución y precio íntegro, sin multiplicar cobros o inventario por estilistas. Identidades `creation_key`/huella/revisión y `performance_key` se conservan; no convertir documentos legacy automáticamente.

Cada participante recibe su comisión según esquema/rango o perfil existente, calculada sobre bruto y congelada al aplicar. No repartir por defecto una bolsa, descontar cabecera de esa base o recalcular en nómina. Ejemplo provisional: bruto 1.000, descuento 100, participantes 10%/15% → cobro 900, comisiones 100/150 y un solo consumo. Mostrar margen resultante; cualquier regla nueva de tope o reparto requiere otra versión, no un ajuste silencioso. La suma de comisiones podría reducir o superar el margen: antes de aplicar, el prototipo deberá advertir margen negativo y exigir confirmación supervisada con motivo; no prometer rentabilidad garantizada. La integración SQL y esa validación están pendientes; puertas permanecen cerradas.

### DEC-08 — Identidad e idempotencia de abonos H09

Estado AP+VE. Adoptar UUID de intención generado al iniciar un abono, conservado durante doble clic, timeout y reenvío. Persistir clave única por instalación/operación y huella canónica de actor, CxP, monto exacto NIO, fecha y método/origen permitido. Misma clave/misma intención devuelve el recibo confirmado sin nuevas escrituras; misma clave/otra intención o actor devuelve conflicto. Dos pagos distintos usan claves distintas aunque coincidan todos sus importes.

Preparar una intención durable ligada a su huella, sin efectos financieros; su preparación puede tener una transacción propia. Así un intento fallido no deja la clave libre para una intención diferente. La **confirmación** de operación, recibo, saldo y asiento debe ser atómica: bloquear operación y luego CxP, con orden uniforme en todos los escritores nuevos. Una solicitud que espera relee estado y saldo; no agregar lock inverso de factura en abono. La operación exitosa conserva clave y vínculo tanto como su documento, sin caducidad que permita duplicarlo. Error antes de commit conserva como máximo la intención preparada, nunca un éxito financiero; el reintento de esa misma intención puede continuar tras comprobar ausencia de confirmación. Un rechazo funcional no crea recibo ni asiento. Resultado incierto exige consultar la misma clave, no generar otra automáticamente.

No aceptar como equivalente `origen_pago_id`, ID posterior de recibo, importe/fecha o bloqueo de botón. Nuevos clientes deberán enviar clave; clientes antiguos sin clave podrán consultar historia, pero no registrar nuevos abonos por esa vía una vez migrado el contrato. No generar una clave por cada llegada HTTP: haría indetectable el reenvío. Mientras se implementa, el flujo actual puede demostrarse con su límite W05 visible, sin llamarlo idempotente. No cambiar por esta decisión el banco fijo ni inventar movimientos bancarios faltantes.

### DEC-09 — H11-B: continuidad de cuotas con exigibilidad estructurada

Política AP+VE. Seleccionar pendientes/parciales con vencimiento **hasta el fin del período**, incluidas anteriores, de obligaciones del empleado expresamente vigentes, ordenadas por vencimiento/ID. Recuperar solo el remanente positivo y hasta `max(0, ingresos − deducciones estructurales)`, con fuentes bloqueadas; nunca neto negativo, recargo, interés nuevo o vencimiento anticipado. Un remanente mantiene fecha original/estado parcial y se vuelve elegible en el siguiente período; no crear otra deuda ni reprogramarlo por inferencia.

La prioridad más antigua aplica a vigentes y atrasadas bajo el mismo cap. Excluir futuras, pagadas, otros empleados, suspendidas y anuladas. Registrar recuperación por cuota/colilla y permitir que anular nómina revierta exactamente esas aplicaciones. No cobrar dos veces una aplicación ni recuperar en períodos solapados prohibidos por H07.

**BT estructural actual:** `advances` no acredita vigencia/anulación por vínculo y las cuotas no representan suspensión/anulación. Antes de ampliar la consulta se necesitan estado/vínculos de origen/reversa y aplicaciones conciliables. No interpretar descripciones de movimientos contrarios. Nuevos adelantos pueden nacer con ese contrato; antiguos quedan fuera de recuperación ampliada hasta revisión explícita con evidencia, sin marcar todos activos por defecto. Se adopta la política ahora; la ejecución ampliada espera seguridad técnica, no respuesta externa. La deducción automática de una deuda salarial real requiere validación laboral y consentimiento/documentos aplicables antes de producción; aquí no se afirma su exigibilidad legal.

### DEC-10 — Nómina estándar y legalidad del cálculo

Estado AP+VE. Conservar cobertura inclusiva por empleado H07, rechazo de ordinarias solapadas/repetidas y anulación/reproceso con reversas y fuentes originales. Conservar H11-A: ingresos completos, retenciones, otras deducciones y cap al final, independiente del orden visual. H08 debe conciliar conceptos, neto, custodia, fondos y asiento, sin omitir conceptos desconocidos.

Las tasas y fórmulas INSS/IR, extras, ausencias y tardanzas existentes son **supuestos configurados del software para demostración**, no validación de normativa, base gravable, periodicidad o legalidad de descuentos. No se introducen tasas nuevas ni se afirma cumplimiento tributario/laboral. Propinas permanecen custodia/pasivo, no ingreso del salón; nómina consume comisiones congeladas. La transferencia bancaria externa tampoco queda acreditada por una colilla.

### DEC-11 — Conceptos personalizados acotados

Estado AP+VE para un **bono discrecional de remuneración**, con código nuevo estable `BONO_REMUNERATIVO_PROTO`, fuente/documento autorizado por administrador, importe NIO no negativo y tratamiento versionado congelado. Propuesta principal: suma a devengado/base de retenciones del motor vigente, DEBE 6.7 y contrapartidas de retención/fondo en la misma conciliación, sin custodia ni comisión implícita. Su reversa invierte el tratamiento original. Es una hipótesis de prototipo, no un criterio fiscal o laboral aprobado.

La ejecución del bono no está implementada: H08 lo rechaza hoy. Requiere ampliar explícitamente calculadora, códigos, conciliador, asiento y fotografía de política; no habilitar `fijo` libre ni reutilizar `SAL_BASE`. **Se descarta la deducción genérica `DESCUENTO_LIBRE`**: sin hecho económico definido no es una política comprobable. Para recuperación de adelanto se usará el concepto tipado ADELANTOS y su obligación; para retenciones, sus conceptos existentes. Otra deducción necesitará definición propia en una versión nueva, no un nombre o cuenta elegidos por el usuario. Esta delimitación permite completar la demostración sin dejar un concepto arbitrario como bloqueo administrativo.

### DEC-12 — Reembolso documentado y fondos

Estado AP+VE. Primera modalidad seleccionada: devolución completa e inmediata de una venta pagada íntegramente en **NIO efectivo**, por importe cobrado pendiente de devolver, con comprobante nuevo vinculado a venta/pagos originales, autorización, actor, fecha y sesión/bóveda efectiva. Nunca superar lo cobrado no reembolsado. Mantener pagos originales y registrar devolución explícita en un libro consumido por caja/fondos. La recepción de producto y el reembolso son evidencias distintas.

Para esa modalidad, validar disponibilidad real de la bóveda dentro de la misma transacción y con serialización común de fondos. Si falla el desembolso, no confirmar la anulación aplicada ni efectos parciales. La línea de efectivo del espejo de ingreso ya representa la salida contable: **vincularla al comprobante, sin contabilizar nuevamente otro gasto o salida**. El nuevo libro debe descontar una sola vez el efectivo teórico; no sumar a la vez el espejo y el comprobante como dos desembolsos.

No usar 7.1 como gasto automático de un reembolso. El flujo actual conserva pagos originales y no acredita entrega de NIO: hasta implementar libro, disponibilidad e integración, no presentar su reversa como reembolso conciliado. Primera entrega exige compatibilidad entre cuenta contable original y bóveda efectiva; si necesita transferencias entre fondos, queda fuera de esa modalidad. Ventas a crédito sin cobro revierten el derecho documentado y no inventan efectivo devuelto.

USD, pagos mixtos, devolución parcial, banco/asíncrono y obligación de reembolso pendiente necesitan un contrato posterior de moneda, fondos/estado y eventualmente pasivo específico; no se fuerzan al alcance NIO. Son ampliaciones técnicas de alcance, no esperas indefinidas de una reunión. No abrir una cuenta puente para aparentar que hoy existe tal pasivo.

### DEC-13 — AC-04 y autorizaciones técnicas

Estado AP+VE. Mantener UUID/huella, vínculos reales de banco/cuenta, reversa original, período abierto y coordinación con conciliación bancaria. Conservar el cierre empresarial de `resolveForPosting`/`assertBusinessAuthority` y fronteras de simulación existentes. Una futura demostración Windows puede adaptar su frontera con DEC-06 y pruebas propias; no promover un permiso de prueba a autorización empresarial, reutilizar sesiones de pilotos o modificar AC-04. No reabrir extractos cerrados como efecto secundario de una reversa.

### DEC-14 — H05: comercio, retención y efectos

Estado AP+VE. Mantener precio de línea, cantidad/variante válidas y descuento monetario de cabecera no negativo ni superior al subtotal; descuento explícito prevalece sobre grupo y omisión usa política vigente de grupo. Contabilidad conserva ingreso bruto y contraingreso 4.5, sin descontarlo dos veces. No inventar IVA ni convertir plantilla fiscal de catálogo en impuesto emitido.

Carrito/preparación no es venta aplicada. Retenida no produce pago, consumo ni asiento hasta aprobación válida, una vez. Una venta a crédito reconoce CxC según contrato y conserva límite/vencimientos; una pagada tiene cobro documentado. Mantener locks y rechazo de sobreconsumo probados W09. No extender la identidad H06 a ventas legacy ni afirmar idempotencia universal de altas.

### DEC-15 — Historia, datos y resultados de demostración

Estado AP. Todas las demostraciones nuevas usarán fixtures identificables y manifiesto de documentos de la corrida. No copiar saldos, importar respaldos, transformar datos sintéticos en libros empresariales o borrar movimientos para obtener conciliación. Cambios de política se aplican prospectivamente; una reclasificación histórica requiere intervención independiente con documentos y versiones anteriores disponibles.

## 4. Alternativas descartadas y causas

| Alternativa | Estado / razón |
| --- | --- |
| Esperar indefinidamente aprobación externa para cualquier diseño seguro | D: esta solicitud adopta decisiones internas explícitas y revisables. |
| Declarar aprobación profesional a partir de esta solicitud o de un fixture | D: autoridad inexistente. |
| Devolver al lote reciente/costo vigente y compensar la diferencia con un asiento | D; ruta actual BT: oculta W11 y pierde origen. |
| Reconstruir lotes antiguos desde stock actual o receta vigente | D: inventa evidencia histórica. |
| Falsear configuración de una base protegida para activar V2 | D: elude aislamiento; DEC-06 define verificación efectiva. |
| Deducir reenvío H09 por monto/fecha o generar token en cada POST | D: confunde pagos distintos o deja duplicar reenvíos. |
| Cobrar todas las cuotas antiguas sin acreditar obligación vigente | D; ampliación actual BT por ausencia de contrato estructural. |
| Repartir automáticamente una comisión entre participantes o consumir por estilista | D: distinto contrato económico/físico al seleccionado. |
| Conceptos salariales libres con cuenta elegida por el cliente | D: no garantiza fuente, retenciones ni conciliación. |
| Reembolso igual a gasto 7.1 o a mera reversa de caja | D: mezcla reconocimiento, documento y desembolso. |

## 5. Matriz AC-05 adoptada para prototipo

Fuente inmutable: [AC_05B4B_MATRIZ_REVISION.csv](AC_05B4B_MATRIZ_REVISION.csv), 68 filas, contrastada con [inventario](AC_05B4A_INVENTARIO_CATALOGO.md), [ContabilidadBaseSeeder](../database/seeders/ContabilidadBaseSeeder.php) y [complementos](../database/seeders/CuentasComplementariasSeeder.php). **50 base + 13 complementarias + 5 técnicas.** A/B/C de procedencia en el CSV no son los estados AP/VE/BT de este documento.

Naturaleza/tipo/imputabilidad son los del inventario de referencia, no una lectura actual de bases. «Uso» indica módulos o destino previsto: **CAT** catálogo/presentación, **GEN** gasto/manual configurable (no productor automático confirmado), **LEG** solo compatibilidad/historia, **TEST** ensayo, además de módulos nombrados. No se afirma que una cuenta tenga movimientos por figurar aquí.

Estados por fila: **AP+VE** clasificación provisional adoptada; **AP-H+VE** conservación/presentación histórica o auxiliar, sin nuevas imputaciones en el alcance seleccionado; **D-NEG/AP-TEC** excluida del catálogo económico del prototipo y conservada únicamente como evidencia técnica. «Sí → no nuevo» no cambia el atributo de la cuenta: limita el uso futuro propuesto. Tipos/naturalezas no se reescriben para acomodar la presentación.

| Código | Nombre de referencia | Naturaleza | Tipo | Imputable referencia / uso propuesto | Grupo y función económica provisional | Módulos / uso | Estado | Riesgo u observación |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | ACTIVO | Deudora | Activo | No | Activo; agrupador | CAT | AP+VE | Subtotal, no doble suma. |
| 1.1 | Activo Corriente | Deudora | Activo | No | Activo corriente; agrupador | CAT | AP+VE | Plazo de derechos debe comprobarse. |
| 1.1.2 | Bancos | Deudora | Activo | No | Activo corriente; fondos bancarios | CAT/Bancos | AP+VE | No sumar padre más hijos como saldos separados. |
| 1.1.1 | Caja General / Caja Chica | Deudora | Activo | Sí | Activo corriente; efectivo NIO operativo | Caja/Ventas/Compras/Nómina | AP+VE | Tiene hijos y movimientos directos; cada detalle una sola vez. |
| 1.1.2.1 | Banco Lafise | Deudora | Activo | Sí | Activo corriente; banco NIO | Bancos/H09/Nómina | AP+VE | H09 actual banco fijo, no acredita transferencia externa. |
| 1.1.2.2 | Banco BAC | Deudora | Activo | Sí | Activo corriente; banco NIO | Bancos/Ventas | AP+VE | Resolver vínculo real, no nombre del banco. |
| 1.1.3 | Cuentas por Cobrar | Deudora | Activo | Sí | Activo corriente; derechos de clientes | Ventas/Adelantos clientes | AP+VE | Separar vencimientos y clientes de empleados. |
| 1.1.4 | Inventario de Productos | Deudora | Activo | Sí | Activo corriente; reventa no fraccionable | Compras/Ventas/Mermas/H04 | AP+VE | W11 requiere corrección; clasificación no habilita restitución. |
| 1.1.5 | Inventario de Insumos | Deudora | Activo | Sí | Activo corriente; insumos/fraccionables | Compras/H03/Ventas/Mermas | AP+VE | Resolver por artículo, también al vender fraccionable directo. |
| 1.1.6 | Adelantos de Salario | Deudora | Activo | Sí | Activo corriente; derechos de empleados | Adelantos/Nómina/H11 | AP+VE | Plazo agregado provisional; obligación y recuperaciones documentadas. |
| 1.2 | Activo No Corriente | Deudora | Activo | No | Activo no corriente; agrupador | CAT | AP+VE | No genera activos ni saldos. |
| 1.2.1 | Mobiliario y Enseres | Deudora | Activo | Sí | Activo no corriente; bienes de uso | GEN/CAT | AP+VE | Sin inventar depreciaciones ni valor inicial. |
| 1.2.2 | Equipo de Belleza | Deudora | Activo | Sí | Activo no corriente; bienes de uso | GEN/CAT | AP+VE | No confundir con mercancía para vender. |
| 1.2.3 | Equipos de Cómputo | Deudora | Activo | Sí | Activo no corriente; bienes de uso | GEN/CAT | AP+VE | Vidas útiles y depreciación sin validar. |
| 2 | PASIVO | Acreedora | Pasivo | No | Pasivo; agrupador | CAT | AP+VE | Sin imputaciones al agrupador. |
| 2.1 | Pasivo Corriente | Acreedora | Pasivo | No | Pasivo corriente; agrupador | CAT | AP+VE | Exigir detalle de vencimientos. |
| 2.1.1 | Cuentas por Pagar Proveedores | Acreedora | Pasivo | Sí | Pasivo corriente; deuda comercial | Compras/H09 | AP+VE | No confundir anulación con pago. |
| 2.1.2 | Préstamos Bancarios a Corto Plazo | Acreedora | Pasivo | Sí | Pasivo corriente; financiación | GEN/CAT | AP+VE | Plazos y documentos sintéticos explícitos. |
| 2.1.3 | Impuestos por Pagar | Acreedora | Pasivo | Sí | Pasivo corriente; obligaciones fiscales | GEN/CAT | AP+VE | Reserva de catálogo; no autoriza cálculo fiscal nuevo. |
| 2.1.4 | Sueldos y Salarios por Pagar | Acreedora | Pasivo | Sí | Pasivo corriente; remuneración devengada pendiente | GEN/CAT | AP+VE | Nómina actual paga contra fondo; no crear pasivo duplicado. |
| 2.2 | Pasivo No Corriente | Acreedora | Pasivo | No | Pasivo no corriente; agrupador | CAT | AP+VE | No fraccionar saldos por porcentajes. |
| 2.2.1 | Préstamos Bancarios a Largo Plazo | Acreedora | Pasivo | Sí | Pasivo no corriente; financiación | GEN/CAT | AP+VE | Porción corriente requeriría soporte/desglose. |
| 3 | CAPITAL | Acreedora | Patrimonio | No | Patrimonio; agrupador | CAT | AP+VE | No es ingreso del negocio. |
| 3.1 | Capital Social | Acreedora | Patrimonio | Sí | Patrimonio; aportes documentados | GEN/CAT | AP+VE | No registrar capital inicial sin documento. |
| 3.2 | Utilidades Retenidas | Acreedora | Patrimonio | Sí | Patrimonio; resultado trasladado | Cierre/CAT | AP+VE | No sumar otra vez el resultado ya cerrado. |
| 4 | INGRESOS | Acreedora | Ingreso | No | Ingresos; agrupador | CAT | AP+VE | No sumar detalles a subtotales duplicados. |
| 4.1 | Ingresos por Servicios de Peluquería | Acreedora | Ingreso | Sí | Ingresos; servicios | H05/Contabilidad | AP+VE | Motor actual agrega servicios aquí; no reasignar por etiqueta. |
| 4.2 | Ingresos por Servicios de Estética | Acreedora | Ingreso | Sí | Ingresos; servicios de estética | GEN/CAT | AP+VE | Reserva explícita; productor específico no confirmado. |
| 4.3 | Ingresos por Tratamientos | Acreedora | Ingreso | Sí | Ingresos; tratamientos | GEN/CAT | AP+VE | Sin repartir automáticamente ingresos de 4.1. |
| 4.4 | Venta de Productos | Acreedora | Ingreso | Sí | Ingresos; productos | H05 | AP+VE | Mostrar bruto antes de contraingreso. |
| 4.5 | Descuentos sobre Ventas | Deudora | Ingreso | Sí | Ingresos; correctora deudora | H05 | AP+VE | Aporta negativo con H−D, sin segunda inversión. |
| 5 | COSTOS | Deudora | Costo | No | Costos; agrupador | CAT | AP+VE | Margen usa detalles una vez. |
| 5.1 | Costo de Productos Vendidos | Deudora | Costo | Sí | Costos; mercadería vendida | H05/H04 | AP+VE | COGS original del ledger, no precio de venta. |
| 5.2 | Insumos Consumidos | Deudora | Costo | Sí | Costos; consumo de servicios | H03/H05/H04 | AP+VE | Consumo real y cuenta de inventario por artículo. |
| 5.3 | Comisiones de Estilistas | Deudora | Costo | Sí | Costos; remuneración variable del servicio | Comisiones/H06/Nómina | AP+VE | Se adopta costo directo, no gasto genérico; congelado al aplicar. |
| 5.4 | Pago a Modelos | Deudora | Costo | Sí | Costos; participación directa en servicio vendido | GEN/CAT | AP+VE | Solo trabajo atribuible al servicio; promoción nueva usa 6.3. |
| 6 | GASTOS OPERATIVOS | Deudora | Gasto | No | Gastos operativos; agrupador | CAT | AP+VE | Tipo no determina por sí solo el hecho. |
| 6.1 | Gastos de Local (Alquiler) | Deudora | Gasto | Sí | Gastos operativos; ocupación | GEN | AP+VE | Documento y período efectivos. |
| 6.2 | Servicios Básicos | Deudora | Gasto | Sí | Gastos operativos; suministros | GEN | AP+VE | No confundir con servicios vendidos. |
| 6.3 | Publicidad y Marketing | Deudora | Gasto | Sí | Gastos operativos; promoción | GEN | AP+VE | Incluye modelo contratado para publicidad futura, sin reclasificar historia. |
| 6.4 | Mantenimiento y Reparación | Deudora | Gasto | Sí | Gastos operativos; conservación | GEN/AC-04 piloto | AP+VE | Piloto no habilita escritor empresarial. |
| 6.5 | Productos de Limpieza y Papelería | Deudora | Gasto | Sí | Gastos operativos; suministros consumidos | GEN | AP+VE | No duplicar compra de inventario y consumo. |
| 6.6 | Licencias, Permisos y Seguros | Deudora | Gasto | Sí | Gastos operativos; cobertura/licencias | GEN | AP+VE | Devengo/anticipos requieren soporte; no prorrateo automático nuevo. |
| 6.7 | Sueldos y Salarios | Deudora | Gasto | Sí | Gastos operativos; remuneración fija/bono tipado | Nómina | AP+VE | No incluye propinas custodiadas ni comisiones duplicadas. |
| 7 | OTROS EGRESOS | Deudora | Gasto | No | Otros gastos; agrupador | CAT | AP+VE | No representa todos los movimientos de salida de dinero. |
| 7.1 | Reembolso a Clientes | Deudora | Gasto | Sí → no nuevo | Otros gastos; rótulo heredado a conservar | LEG/CAT | AP-H+VE | No usar para devolución de cobro; revisar hecho original sin reclasificarlo. |
| 7.2 | Gastos Personales / Retiros del Dueño | Deudora | Gasto | No | Otros gastos; historia separada | LEG/CAT | AP-H+VE | Inventario la registra inactiva/no imputable; retiro nuevo en 3.3. |
| 7.3 | Otros Gastos Varios | Deudora | Gasto | Sí | Otros gastos; conceptos excepcionales documentados | GEN/Arqueo heredado | AP+VE | Código actual recibe también sobrantes; conservar crédito firmado, no llamarlo ingreso operativo ni corregirlo automáticamente. |
| 7.4 | Pérdidas por Robo o Extravío | Deudora | Gasto | Sí | Otros gastos; pérdida extraordinaria documentada | Arqueo/GEN | AP+VE | Diferencia de caja no prueba robo; exigir causa y documento antes de imputar. |
| 3.3 | Retiros del Propietario | Deudora | Patrimonio | Sí | Patrimonio; correctora de retiros | Retiros | AP+VE | H−D la muestra negativa; no gasto del salón. |
| 1.1.1.1 | Caja Córdobas (NIO) | Deudora | Activo | Sí → no nuevo | Activo corriente; auxiliar NIO de compatibilidad | LEG/Caja | AP-H+VE | No duplicar posición de 1.1.1 ni mover saldos por nombre. |
| 1.1.1.2 | Caja Dólares (USD) | Deudora | Activo | Sí | Activo corriente; efectivo USD | Divisas/Ventas | AP+VE | Libro contable NIO y unidades físicas USD separados. |
| 1.1.1.3 | Propinas en Custodia | Deudora | Activo | Sí | Activo corriente; efectivo restringido | Propinas/Nómina | AP+VE | No disponible como caja libre ni ingreso. |
| 1.1.2.3 | Banco BAC Dólares (USD) | Deudora | Activo | Sí | Activo corriente; banco USD | Bancos/Divisas | AP+VE | Vínculo banco/moneda/cuenta y valoración documentada. |
| 1.1.2.4 | Banco Lafise Dólares (USD) | Deudora | Activo | Sí | Activo corriente; banco USD | Bancos/Divisas | AP+VE | No inferir conversión por código. |
| 1.1.7 | IVA Crédito Fiscal (Compras) | Deudora | Activo | Sí | Activo corriente; crédito fiscal registrado | Compras | AP+VE | Cuenta conservada; deducibilidad y tasas sin validar, no inferir IVA nuevo. |
| 2.1.5 | Retenciones por Pagar (INSS/IR) | Acreedora | Pasivo | Sí | Pasivo corriente; retenciones configuradas | Nómina | AP+VE | Tasas/bases del software no certificadas. |
| 2.1.6 | Propinas por Pagar | Acreedora | Pasivo | Sí | Pasivo corriente; deuda de propinas | Propinas/Nómina | AP+VE | Se extingue al liquidar, no ingreso del negocio. |
| 4.6 | Ganancia por Diferencial de Cambio | Acreedora | Ingreso | Sí | Ingresos; resultado financiero | Mesa de cambio | AP+VE | Conservar valoración a costo libro y diferencial, sin tasa nueva. |
| 4.7 | Ingresos por Intereses y Rendimientos | Acreedora | Ingreso | Sí | Ingresos; rendimiento financiero | Bancos | AP+VE | No ingreso comercial por servicios. |
| 6.8 | Mermas y Desperdicios de Inventario | Deudora | Gasto | Sí | Gastos operativos; merma a costo | Inventario/Mermas | AP+VE | No precio de venta ni pérdida sin documento. |
| 6.9 | Comisiones y Cargos Bancarios | Deudora | Gasto | Sí | Gastos operativos; subgrupo financiero | Bancos/Transferencias/AC-04 | AP+VE | Tipo conservado; subtotal financiero informativo, sin cambiar el cierre. |
| 7.5 | Pérdida por Diferencial de Cambio | Deudora | Gasto | Sí | Otros gastos; resultado financiero | Mesa de cambio | AP+VE | D−H firmado; no netear con 4.6 sin desglose. |
| 6.98425030 | AC04B2B1 SYNTHETIC ACCOUNT | Deudora | Gasto | Sí en test / no negocio | Solo cuenta técnica de ensayo | TEST AC-04 | D-NEG/AP-TEC | No cuenta empresarial ni plantilla automática. |
| 6.HTTPb908a3cf | SYNTHETIC HTTP expense | Deudora | Gasto | Sí en test / no negocio | Solo cuenta técnica de ensayo | TEST HTTP | D-NEG/AP-TEC | Preservar historia; no borrar para depurar catálogo. |
| 1.1.2.HTTPb908a3cf | SYNTHETIC HTTP funds | Deudora | Activo | Sí en test / no negocio | Solo fondo técnico de ensayo | TEST HTTP | D-NEG/AP-TEC | No banco empresarial. |
| 6.HTTPde12dcea | SYNTHETIC HTTP expense | Deudora | Gasto | Sí en test / no negocio | Solo cuenta técnica de ensayo | TEST HTTP | D-NEG/AP-TEC | No incluir en versión económica. |
| 1.1.2.HTTPde12dcea | SYNTHETIC HTTP funds | Deudora | Activo | Sí en test / no negocio | Solo fondo técnico de ensayo | TEST HTTP | D-NEG/AP-TEC | No unir con saldos de bancos del negocio. |

La cuenta 7.2 no se reactiva; la diferencia con el seeder base histórico no se resuelve ejecutándolo. La auxiliar 1.1.1.1 se conserva y su historia se presenta, pero las demostraciones nuevas NIO siguen la cuenta 1.1.1 usada por los servicios. Si un módulo vigente depende de la auxiliar, debe verificarse su vínculo antes de cambiarlo; no renumerar ni fusionar cuentas.

La clasificación 7.3 preserva la contribución firmada de créditos históricos como reducción de ese rubro; no prueba que un sobrante sea ingreso ganado. Para nuevos arqueos, exigir conciliación y documentación de causa; la contabilización de diferencias no identificadas no forma parte de la demostración adoptada. Es una delimitación funcional, no una reclasificación automática.

## 6. Perfiles de presentación adoptados para el prototipo

Estado AP+VE, DEC-02. Siete raíces compatibles con el contrato AC-05: activo D−H, pasivo H−D, patrimonio H−D, ingresos H−D, costos D−H, gastos operativos D−H, otros gastos D−H. Naturaleza informa coherencia; no decide grupo automáticamente. Descuentos 4.5 y retiros 3.3 son correctoras explícitas sin multiplicador adicional. No convertir saldos contrarios en positivos mediante valor absoluto.

- **Universo:** documentos de una corrida/manifiesto sintético identificados por fuentes y referencias, completos por asiento; nunca seleccionar solo una mitad de un asiento. Las cinco cuentas técnicas se presentan en un perfil técnico aparte. Un ensayo que use cuentas base sigue siendo ensayo. Una cuenta/documento no cubierto genera diagnóstico y bloquea la etiqueta de informe completo; no se omite en silencio.
- **Resultados:** intervalo inclusivo por fecha contable del asiento, estado `contabilizado`, origen explícito de productores permitidos por el manifiesto (incluido `manual` identificado), excluyendo `cierre_fiscal`. Originales y reversas contabilizados se incluyen por sus propias fechas aunque la venta quede anulada. No filtrar por estado final de la venta. Origen NULL, estado desconocido o asiento marcado anulado requieren diagnóstico y se excluyen del perfil principal, con conciliación visible al universo; no desaparición silenciosa.
- **Balance:** acumulado hasta fecha de corte, mismo universo documental/control de estados y con cierres incluidos. Si un cierre arrastra fuentes fuera del manifiesto, no puede incluirse parcialmente: bloquear ese informe o usar una corrida aislada con cierre propio. No aplicar mes inicial como si fuera saldo acumulado.
- **Resultado pendiente:** suma firmada de cuentas nominales acumuladas incluyendo su cierre; mostrar residual aún no trasladado en patrimonio como fila calculada, no cuenta ni asiento. Utilidad que ya llegó a 3.2 no se suma otra vez. Conservar nombres y alcance provisionales.
- **Fechas, moneda y centros:** fecha del asiento gobierna reconocimiento; período debe ser compatible y abierto al registrar. Divergencia fecha/período se reporta, no se corrige en lectura. Corte/calendario de demostración en `America/Managua`, conservando timestamps de auditoría UTC; revisar adaptación si la instalación usa otra zona. Total incluye centros asignados y sin asignar, con desglose; subconjunto se rotula parcial. Moneda contable NIO: no convertir otra vez por moneda del documento ni sumar importes físicos USD.
- **Plazo:** para fixtures nuevos declarar vencimientos/uso que correspondan a las cuentas corriente/no corriente de la matriz. Si una cuenta mezcla plazos y faltan datos documentales, mostrar balance por grupos sin desglose de plazo y advertir limitación, no certificar corriente/no corriente ni repartir por porcentajes.
- **Subtotales:** cada ID contribuye una vez; padres con movimientos directos y sus hijos se agregan sin doble conteo. 5.3/5.4 son costo directo según hecho acotado; 6.9 conserva gasto operativo con subgrupo financiero; 4.6/4.7 y 7.5 permiten desglose financiero sin alterar siete raíces. No cambiar escritor de cierre fiscal, sus cuentas o signos por cambiar presentación.

No se publica una versión AC-05 ni se emite un estado financiero formal en esta intervención. El lector futuro debe mostrar versión, perfil, corte, exclusiones, documentos fuente y carácter provisional. Una copia aprobada internamente no rellena campos de aprobación profesional del contrato actual ni reutiliza un borrador `simulation` como `business`.

## 7. Condiciones de revisión y aceptación de esta línea base

La matriz de implementación identifica condiciones por DEC-* y aceptación técnica. Revisión externa pendiente en todas las decisiones económicas: catálogo/presentación, valoración de devoluciones, comisiones/modelos, retenciones/bonos/deducciones, exigibilidad salarial y comprobantes de devolución. No se asignan fechas ficticias de respuesta.

Modificar una decisión si aparece evidencia que rompe un invariante, requisito del propietario incompatible, dictamen profesional recibido, cambio normativo verificado, nueva moneda/modalidad o estructura insuficiente. Antes de producción habrá revisión externa documentada y preflight/seguridad/despliegue propios; ello no detiene el desarrollo sintético bajo AP.

Aceptación de esta fase documental: 68 cuentas cubiertas sin saldos nuevos; decisiones concretas y alternativas descartadas; distinción AP/VE/BT; ruta de implementación por dependencias y criterios medibles; historia preservada. No se declara ninguna implementación o prueba nueva como aprobada por haber adoptado su diseño.
