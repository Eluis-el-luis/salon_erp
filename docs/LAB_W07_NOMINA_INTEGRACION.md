# LAB-W07 — Primera integración SQL real de nómina H07/H08

**Completado: 93 aserciones aprobadas, cero fallidas.** NominaService, ConciliacionNomina y ContabilidadService reales sobre MySQL/InnoDB: cálculo, colilla, conceptos, asiento, negativos, rechazo de cobertura duplicada y rollback posterior a escrituras. Sin cambios funcionales ni nuevas reglas laborales, fiscales o contables.

Evidencia: [preflight](lab-w07/preflight.json), [DDL](lab-w07/schema.json), [fixtures](lab-w07/prepared.json), [resultado y snapshots](lab-w07/result.json). SHA-256 del resultado: `B78FFCC4FDC0DAD673D67FF7F5B1E46B6AAD79C0C835D328B96A9FB0F58BD6FE`. Las 93 aserciones se suman a las 630 previas: 723 en los alcances respectivos, sin implicar cobertura empresarial completa.

## 1. Identidad y aislamiento

| Comprobación | Identidad verificada |
| --- | --- |
| Destino | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID / listener | Monitor 12736, hijo 12468; listener único `127.0.0.1:3317` |
| Objetos | Inicio: 26 tablas InnoDB / 42 FK. Final: 37 tablas / 56 FK |
| Conexiones del ensayo | Escritor 80; observador 81, PDO independientes |

Assert-LabServer comprobó binario/configuración, rutas sin redirecciones, UUID de disco, procesos/argumentos/parentesco y listener antes de SQL. LabIdentity verificó versión, puerto, datadir, UUID, esquema, usuario, motor, SQL mode estricto y grants exactos. Runtime mantiene SELECT/INSERT/UPDATE/DELETE exclusivamente del esquema; observador solo SELECT. Ambos sin DDL ni privilegios globales efectivos. El provisionador conservó sus permisos anteriores, sin ampliación ni administrador en esta fase.

Laravel usa exclusivamente la conexión `lab`, con el mismo PDO para lectura/escritura, sin reconexión. Se probó el rechazo de una conexión alternativa. No se leyeron .env, bootstraps empresariales, TestCase o launchers históricos; no se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`. Secretos externos DPAPI por stdin privado; sin credenciales en argumentos, evidencia o repositorio. No se inició/reinició ningún servidor ni Laragon.

## 2. Contratos utilizados y decisiones pendientes

Se inspeccionaron [H07-R](H07_R_NOMINA_DUPLICADA.md), [H08-R](H08_R_CONCILIACION_CONCEPTOS_NOMINA.md), [H11-R](H11_R_ORDEN_CALCULO_Y_CUOTAS.md), NominaService, ConciliacionNomina, contabilizarColillaNomina, modelos y declaraciones de esquema pertinentes. Se eligió nómina ordinaria de un empleado con salario base, INSS e IR, sin comisiones, propinas, horas extra o adelantos.

- **H07:** mutex de empleado y cobertura inclusiva de colillas/legacy. Una nómina pagada impide repetir o solapar sus fechas. Se verificó rechazo secuencial; no concurrencia.
- **H08:** estructura con calculadoras reconocidas/tipos compatibles, sin duplicación; conciliación de conceptos, devengado, deducciones, neto y vector contable en centavos. No se introdujeron BONO, DESCUENTO, `fijo` ni clasificaciones por inferencia.
- **H11-A:** cálculo por dependencias económicas, separado del orden visual. INSS debe usar la base completa aunque se muestre antes del salario.
- **H11-B:** recuperación de cuotas atrasadas sigue fuera del ensayo y pendiente de política/datos de exigibilidad. Tampoco se reprogramaron adelantos.

Los defaults versionados de `config/salon.php` se declararon explícitamente en el bootstrap aislado, sin cargar configuración empresarial: INSS empleado 0.07; empleador 0.185 informativo; IR exento 100000 y tasa 0.15; jornada 8 y días 30. Son parámetros técnicos existentes, **no certificación legal ni aprobación fiscal/laboral del contador**. No se cambiaron para obtener resultados positivos. El caso no valida INSS patronal, escalas legales ni IR positivo.

## 3. Esquema y fixtures nuevos

[w07-schema.sql](../tests/LabWindows/w07-schema.sql), SHA-256 `53b1641f0fe0ab6a01f794b86c8657b1893aa9e52c03b1ef913f6f8b68643cc8`: once CREATE TABLE mediante el provisionador, sin ALTER de las 26 tablas previas:

| Tablas | Dependencia representada |
| --- | --- |
| `salary_structures`, `salary_structure_details` | Configuración; UNIQUE estructura/código y FK de estructura |
| `employees` | Expediente separado de usuario; usuario nullable UNIQUE, código UNIQUE y FK de estructura |
| `payroll_runs`, `salary_slips`, `salary_slip_details` | Período/documentos/conceptos HRMS; importes DECIMAL(12,2) y DECIMAL(10,2), enums, FK e índices declarados |
| `payrolls` | Lectura de cobertura legacy; queda vacía |
| `attendances`, `shifts` | Consultas de asistencia y su dependencia FK; quedan vacías |
| `leave_types`, `leave_applications` | Ausencia sintética utilizada únicamente para el negativo de disponible |

Se conservaron precisiones, unicidad y acciones de FK de las declaraciones pertinentes. `salary_slips.asiento_contable_id`, `salary_structure_details.cuenta_contable_id` y referencias de detalle conservan su representación versionada sin añadir una FK inexistente; el origen del asiento se contrastó explícitamente. No se ejecutaron migraciones, backfill de usuarios históricos, seeders, DROP/TRUNCATE, reconstrucciones o desactivación de FK. No fue necesario alterar grants ni corregir esquema previo.

Corrida de laboratorio `LAB-W07-0001`: actor nuevo 7001; usuarios nuevos 7002–7006 y empleados 1–5, todos sintéticos. Empleado ordinario 1 (`W07-ORDINARY`), usuario 7002, salario C$1.000 y periodicidad mensual. Los otros empleados aíslan estructura inválida, duplicación, insuficiencia y rollback.

Se crearon cinco estructuras y doce detalles: estándar; orden visual invertido; tipo incompatible; calculadora repetida con códigos distintos; salario/INSS/ausencia sin goce. Las inválidas son fixtures negativos, no estructuras autorizadas para pago. La estructura invertida presenta INSS en orden 1, IR en 2 y SAL_BASE en 900. Los parámetros de conceptos son cero cuando la calculadora no los utiliza.

Solo se añadieron cuentas sintéticas faltantes del catálogo versionado: `6.7` Sueldos y Salarios (id 17, gasto/deudora) y `2.1.5` Retenciones por Pagar (id 18, pasivo/acreedora). Se reutilizó caja `1.1.1` y NIO. Las cuentas anteriores no cambiaron. La nómina define su período nuevo del 01 al 31 de diciembre de 2026; el asiento reutiliza el período contable abierto 1, sin modificarlo. Reloj del arnés: `2026-12-02 15:00:00`, America/Managua; no se ensayó política de calendario de pagos.

## 4. Cálculo, persistencia y asiento

| Concepto calculado | Operación vigente | Resultado |
| --- | --- | --- |
| SAL_BASE | Salario del expediente | Ingreso C$1.000,00 |
| INSS | 1.000 × 0,07 | Deducción C$70,00 |
| IR | max(0, 1.000 − 100.000) × 0,15 | C$0; el motor omite la línea cero |
| Neto | 1.000 − 70 | C$930,00 |

Dos previsualizaciones reales, estructura estándar e invertida, devolvieron los mismos totales sin escribir ninguna tabla. El orden visual persistió diferente: estándar SAL_BASE/INSS, invertida INSS/SAL_BASE. La retención siguió siendo C$70: se comprobó que la base ya estaba calculada. No se alteraron fórmulas para simular independencia del orden.

NominaService::procesar confirmó **corrida 2**, estado `contabilizada`, y **colilla 2**, estado `pagada`, empleado 1/usuario 7002, método efectivo y fecha de pago sintética 02/12/2026. Detalles 3/4: INSS (`deduccion`, fuente `ley`, 70, orden 1) y SAL_BASE (`ingreso`, fuente `estructura`, 1.000, orden 900). Coinciden con el preview real. ConciliacionNomina validó nuevamente las líneas persistidas contra totales y asiento.

Asiento **39 / NOM-000002**, módulo `nomina`, referencia colilla 2, usuario 7001, período 1, estado contabilizado:

| Cuenta | Debe | Haber |
| --- | --- | --- |
| 6.7 Sueldos y Salarios | 1.000,00 | 0,00 |
| 2.1.5 Retenciones por Pagar | 0,00 | 70,00 |
| 1.1.1 Caja | 0,00 | 930,00 |
| Total | **1.000,00** | **1.000,00** |

Se comprobó el cuadre con centavos enteros y la referencia colilla↔asiento. El pago aquí es el estado/fecha de la colilla y su contrapartida de caja; no es un movimiento bancario ni una validación de fondos disponibles. El observador 81 confirmó toda la persistencia tras el commit real, sin transacción exterior PHPUnit. Solo quedaron una corrida, una colilla, dos conceptos, un asiento y tres líneas contables nuevos.

## 5. Negativos focalizados

| Caso real | Rechazo observado | Persistencia posterior |
| --- | --- | --- |
| SAL_BASE configurado como deducción | ContabilidadException: tipo incompatible con calculadora | Snapshot completo idéntico |
| Dos calculadoras `salario_base`, códigos distintos | ContabilidadException: conceptos/calculadoras duplicados | Snapshot completo idéntico |
| Código SAL_BASE repetido en la misma estructura | Índice UNIQUE real, SQLSTATE 23000 / MySQL 1062 | Ninguna fila adicional |
| Deducción mayor que disponible | Ausencia aprobada sin goce de los 31 días: deducción 1.000 + INSS 70 > ingreso 1.000; excepción del motor | Sin corrida, colilla o asiento parcial |
| Reintento del período ordinario confirmado | Cobertura activa en colilla 2 | Sin segunda colilla/asiento |
| Período solapado 15–31/12 | Mismo rechazo H07 por cobertura activa | Todas las tablas idénticas |

El negativo de ausencia conserva los fixtures de ausencia/tipo creados en preparación; no altera documentos de otros casos. Usa el prorrateo existente y su rechazo, sin decidir cómo corregir económicamente esa situación. Todos los casos terminaron con nivel transaccional cero; se compararon las 37 tablas desde el observador tras cada rechazo.

## 6. Rollback InnoDB después de escrituras

Antes del positivo, un empleado separado (5, usuario 7006) alcanzó el evento real `TransactionCommitting`, filtrado por conexión y nivel exterior 1. El arnés capturó desde el escritor corrida 1 ya contabilizada, colilla 1 pagada, ambos conceptos y asiento **38 / NOM-000001** con sus tres líneas completas, por los mismos 1.000/70/930. El vínculo de origen ya existía y las validaciones contables del servicio habían terminado.

El observador seguía viendo exactamente el snapshot anterior: ninguna escritura sin confirmar era visible. El arnés lanzó `LAB_W07_POST_SLIP_CONCEPTS_NOM_SENTINEL`; NominaService capturó la excepción y ejecutó su rollback real. Se comprobó la restitución exacta de las **37 tablas**, tanto desde escritor como observador, sin corrida/colilla/conceptos/asiento transitorios ni cambios ajenos. Nivel Laravel final cero; ambos PDO fuera de transacción.

Los identificadores 1 de corrida/colilla y 38 de asiento no persistieron; los huecos AUTO_INCREMENT son esperables. No hubo transacción exterior del test ni modificación de servicio para insertar el fallo. No se probó creación/rollback de un período contable nuevo ni todos los puntos posibles de excepción.

## 7. Preservación, archivos y límites

Al comenzar, las 26 tablas coincidían completamente con el snapshot final W06. Se comprobó la cadena de hashes locales/externos W01–W06 y se registraron **29 hashes** de JSON e informes anteriores. Al finalizar, sus hashes y todas las filas previas por PK/columnas seguían idénticos. Las 32 tablas ajenas a los cinco objetos escritos por el procesamiento coincidieron además con la preparación W07. No se tocaron fixtures W01–W06, servicios, migraciones, Laragon, puertas H03/H06, contratos H04 o políticas AC-05.

Archivos nuevos: `tests/LabWindows/W07Support.php`, `bootstrap-w07.php`, `w07-preflight.php/.ps1`, `w07-schema.php/.ps1/.sql`, `w07-prepare.php/.ps1`, `w07-integration.php`, `run-w07.ps1`; este informe y cuatro JSON en `docs/lab-w07/`. No se modificaron archivos anteriores. Verificación de sintaxis: seis PHP y cuatro PowerShell; JSON, hashes y conteo de aserciones comprobados. No se ejecutaron suites generales ni operaciones Git de escritura.

No hubo fallos inesperados ni correcciones del ERP o del esquema previo. Las excepciones de dominio, SQLSTATE 23000 y centinela son los rechazos previstos y conservados en evidencia; no son aserciones fallidas. Los launchers registran sus etapas y rechazan una repetición de esta corrida; no se debe vaciar/reutilizarla para repetir el ensayo. Una nueva corrida requiere identificadores/fixtures nuevos y revisión del baseline.

El resultado demuestra un flujo de servicio real, **sin cobertura HTTP, autenticación/autorización empresarial o interfaz**. No cubre nómina multiempleado, concurrencia de procesamiento/anulación, reversión, cobertura legacy poblada, comisiones/propinas, horas extra/tardanzas, IR positivo, cuotas o integración bancaria. H07 tiene ahora prueba SQL secuencial de cobertura, no una demostración concurrente; H08 queda validado solo para los conceptos seleccionados; H11-A, para esta dependencia base/INSS.

Siguen pendientes los conceptos personalizados, su clasificación contable y aprobación del contador, AC-05 y recuperación de cuotas anteriores H11-B. No se usaron como permisos las políticas o fixtures de otros labs. Como siguiente escenario separado se propone una cuota del período vigente, con origen documentado, cap y referencia a cuota, sin recuperar atrasos; requeriría añadir únicamente sus dependencias técnicas y verificar el contrato del adelanto. No se ejecutó automáticamente para mantener esta entrega en la nómina básica solicitada.

LAB-W07 termina aquí. No se iniciaron H03/H04/H06 ni integración bancaria y no se declara habilitación empresarial.
