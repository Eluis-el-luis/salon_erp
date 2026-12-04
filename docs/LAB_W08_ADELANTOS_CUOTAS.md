# LAB-W08 — Integración SQL de adelantos y cuotas vigentes H11

**Completado: 125 aserciones aprobadas, cero fallidas.** Se registraron adelantos mediante el controlador y emisor contable reales; NominaService recuperó una cuota vigente completa y otra hasta el cap, con colillas, referencias y asientos conciliados en MySQL. Se verificaron exclusiones, reprocesos rechazados y rollback posterior a actualización de cuota y asiento. Sin cambios funcionales ni nuevas políticas.

Evidencia: [preflight](lab-w08/preflight.json), [DDL](lab-w08/schema.json), [orígenes y preparación](lab-w08/prepared.json), [resultado/snapshots](lab-w08/result.json). SHA-256 del resultado: `DAF89CE1744B99E85A5BD25D4B0D224181027E2D23BBCF8F42B5D32853FEF0D8`.

## 1. Identidad y aislamiento

| Comprobación | Valor efectivo |
| --- | --- |
| Instancia única | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID / listener | Monitor 12736, hijo 12468; listener único `127.0.0.1:3317` |
| Objetos | Inicio: 37 tablas InnoDB / 56 FK. Final: 39 tablas / 59 FK |
| Conexiones del ensayo | Escritor 87; observador restringido 88, PDO distintos |

Se reutilizaron Assert-LabServer y LabIdentity: hash/rutas sin redirecciones, UUID de disco, proceso/argumentos/configuración, listener y, después, identidad SQL, usuario, esquema, motor, SQL mode estricto y grants exactos. Runtime conserva SELECT/INSERT/UPDATE/DELETE del esquema; observador solo SELECT. Sin DDL ni privilegios globales efectivos para ambos. Provisionador con sus grants anteriores, sin ampliación ni administrador.

Laravel permanece fijado a `lab`, mismo PDO de lectura/escritura y reconexión prohibida; una conexión alternativa fue rechazada. No se cargaron .env o bootstraps históricos, ni se conectó a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`. Secretos DPAPI externos enviados por stdin privado, sin argumentos ni registros. No se reinició MySQL/Laragon ni se creó otra instancia.

## 2. Contrato de recuperación verificado

Referencias: [H11-R](H11_R_ORDEN_CALCULO_Y_CUOTAS.md), [H07-R](H07_R_NOMINA_DUPLICADA.md), [H08-R](H08_R_CONCILIACION_CONCEPTOS_NOMINA.md), NominaService, modelos Adelanto/AdelantoCuota, AdelantoController::store, ConciliacionNomina y ContabilidadService::contabilizarAdelantoCXC/contabilizarColillaNomina. Se revisó la anulación solo para delimitar su contrato, sin ejecutarla.

El alta vigente es **AdelantoController → ContabilidadService**, no un servicio independiente de creación de préstamos. Persiste un `advances.type = debe`, con usuario, fecha, importe y descripción; genera D 1.1.6 / H caja. No genera calendario de cuotas. El arnés declaró seis cuotas nuevas con fechas/importes explícitos mediante el modelo real, todas inicialmente pendientes y sin saldo pagado. Esto es preparación sintética autorizada, no una nueva regla automática de financiación o reprogramación.

NominaService selecciona por usuario del adelanto, vencimiento **entre inicio y fin inclusivos**, y estado pendiente/parcial; ordena por vencimiento/id. Calcula el disponible después de ingresos y deducciones estructurales, aplica `min(remanente, disponible)` y actualiza monto_pagado/estado/fecha_pago. Cada deducción ADELANTOS conserva `referencia_id = cuota.id`. H08 concilia conceptos y vector contable; H07 impide repetir cobertura ordinaria.

**La recuperación vigente no crea un nuevo `haber` en `advances` ni modifica su importe original.** Su movimiento auditable es la actualización de cuota, detalle de colilla y HABER 1.1.6 del asiento NOM. Se verificó esa cadena sin fabricar un movimiento adicional. El saldo demostrado se deriva de cuotas y Mayor; un consumidor que sume exclusivamente `advances.debe-haber` no verá estas amortizaciones. No se afirma conciliación de esa posible presentación legacy ni se modificó su contrato.

## 3. DDL y fixtures nuevos

[w08-schema.sql](../tests/LabWindows/w08-schema.sql), SHA-256 `9019f70ab41014d64d996c3a2a0f7a1412205503c2c2a362f24d3243b18493b3`: solo `CREATE TABLE advances` y `CREATE TABLE adelanto_cuotas`, conforme a las declaraciones versionadas. Importes DECIMAL(10,2) del origen y DECIMAL(15,2) de cuotas, enums y tres FK conservados. Sin ALTER de tablas anteriores, migraciones, seeders, reconstrucciones, resets o desactivación de FK. No se añadieron restricciones o enlaces de anulación inexistentes.

Corrida `LAB-W08-0001`: actor nuevo 8001, empleados nuevos 6/7/8 y usuarios 8002/8003/8004. Una estructura nueva 6, con SAL_BASE, INSS, IR y ADELANTOS; esta última se muestra en orden 0 pero se calcula después de las deducciones estructurales. Salario sintético C$1.000. Se agregó únicamente `1.1.6` Adelantos de Salario (id 19), activo/deudora, del catálogo versionado. Caja, sueldos y retenciones se resolvieron contra cuentas técnicas existentes, sin cambiar sus filas.

Los tres adelantos se registraron por el flujo real con fecha de documento **01/11/2026**, usuario propio y descripción LAB-W08. El emisor creó automáticamente el período contable de noviembre **3**; diciembre 1 permanece intacto. Los asientos de origen fueron:

| Adelanto / empleado | Principal | Asiento real / id | Debe / haber |
| --- | --- | --- | --- |
| 1 / 6 | 700 | CXC-1796264404 / 40 | D 1.1.6: 700 / H 1.1.1: 700 |
| 2 / 7 | 1.200 | CXC-1796264405 / 41 | D 1.1.6: 1.200 / H 1.1.1: 1.200 |
| 3 / 8 | 300 | CXC-1796264406 / 42 | D 1.1.6: 300 / H 1.1.1: 300 |

Reloj de dominio congelado al **31/12/2026 15:00**, America/Managua, para representar el vencimiento dentro del período objetivo **16–31/12**. Los documentos de noviembre y cuotas son íntegramente sintéticos, creados en esta intervención; no se importó historia. Se mantuvieron exactamente los defaults técnicos W07: INSS 7%, IR max(0, base − 100.000) × 15%; sin aprobación fiscal/laboral implícita. IR resultó cero y no se persistió línea cero.

## 4. Cuotas, cálculos y persistencia

Para preparar una cuota pagada sin imponer saldos, NominaService procesó al empleado 6 en **01–15/12**, contiguo al período objetivo: corrida/colilla **3**, asiento **43 / NOM-000003**, recuperación de cuota 2 por 100, INSS 70 y neto 830. No seleccionó la pendiente de noviembre. Cada liquidación utiliza el salario del expediente conforme al motor actual; este montaje no certifica prorrateo salarial o calendario laboral.

| Cuota / adelanto | Vencimiento | Monto | Antes del ensayo principal | Resultado final |
| --- | --- | --- | --- | --- |
| 1 / 1 | 20/11/2026 | 100 | Pendiente, pagado 0 | Idéntica; anterior excluida |
| 2 / 1 | 05/12/2026 | 100 | Pagada realmente, pagado 100 | Idéntica; no segunda recuperación |
| 3 / 1 | 20/12/2026 | 200 | Pendiente, pagado 0 | Pagada 200; remanente 0 |
| 4 / 1 | 20/01/2027 | 300 | Pendiente, pagado 0 | Idéntica; futura excluida |
| 5 / 2 | 20/12/2026 | 1.200 | Pendiente, pagado 0 | Parcial: pagado 930, remanente 270 |
| 6 / 3 | 20/12/2026 | 300 | Pendiente, pagado 0 | Idéntica tras rollback; remanente 300 |

Previews reales sin escrituras: empleado 6 seleccionó exclusivamente cuota 3 por 200; empleado 7, cuota 5 por 930. Disponible: **1.000 − 70 = 930**. Las cuotas de otros empleados no entraron en la selección. H11 conservó el cap correcto aunque ADELANTOS se muestre antes que INSS/SAL_BASE.

| Caso confirmado | Corrida / colilla | Ingreso | INSS | Recuperación | Neto | Asiento |
| --- | --- | --- | --- | --- | --- | --- |
| Cuota vigente completa | 5 / 5 | 1.000 | 70 | 200 | 730 | 45 / NOM-000005 |
| Cap parcial | 6 / 6 | 1.000 | 70 | 930 | 0 | 46 / NOM-000006 |

Colillas pagadas, corridas contabilizadas, fecha de pago 31/12/2026 y método efectivo. Cada colilla tiene tres detalles: ADELANTOS (fuente adelantos y referencia cuota 3/5), INSS (ley) y SAL_BASE (estructura). Se verificaron importes persistidos, dueño, período, origen del asiento y conciliación H08 en centavos. Ninguna otra cuota cambió durante cada confirmación.

| Asiento | Debe | Haber |
| --- | --- | --- |
| NOM-000005 | 6.7: 1.000 | 1.1.1: 730; 1.1.6: 200; 2.1.5: 70 |
| NOM-000006 | 6.7: 1.000 | 1.1.6: 930; 2.1.5: 70 |

Ambos cuadran exactamente a C$1.000 por lado. Neto cero no produjo una línea ficticia de caja. No se crearon pagos bancarios ni validación de disponibilidad de fondos. Los tres `advances` originales permanecen como cargos, sin saldos sobrescritos o nuevos haberes inventados.

## 5. Conciliación independiente y negativos

El observador 88 contrastó origen, cuota, referencias de `salary_slip_details`, colilla y líneas del Mayor mediante SQL real, sin transacción exterior PHPUnit. En estos fixtures existe un adelanto por empleado; la comprobación no es un algoritmo general de reparto entre múltiples adelantos por asiento.

| Adelanto | Principal | Recuperado real acumulado | Remanente de cuotas = saldo 1.1.6 |
| --- | --- | --- | --- |
| 1 | 700 | 100 preparatorio + 200 actual = 300 | 400 |
| 2 | 1.200 | 930 | 270 |
| 3 | 300 | 0 tras rollback | 300 |
| Total | **2.200** | **1.230** | **970** |

Una consulta SQL independiente del Mayor confirmó D−H de 1.1.6 = **970**. No se determinó ese saldo mediante un UPDATE manual. Las referencias de recuperación enlazan cuotas del mismo usuario y asientos reales.

Se comprobaron exclusión de futura, anterior pendiente y de otros empleados, con filas sin cambios. La pagada 2 tampoco se seleccionó ni modificó; **también es anterior al inicio del período objetivo**, por lo que este caso no aísla por sí solo el predicado de estado pagada. No se desplazó su vencimiento ni se saltó cobertura H07 para aparentar esa cobertura aislada.

Los reintentos de las nóminas confirmadas de empleados 6 y 7 fueron rechazados por cobertura ordinaria activa, sin segunda deducción, cambio de cuota, colilla o asiento. Tras cada rechazo se compararon todas las tablas y se comprobó nivel transaccional cero.

## 6. Rollback posterior a actualización de cuota

Se procesó al empleado 8 con cuota 6 mediante NominaService real. Un listener exclusivo del arnés en `TransactionCommitting`, filtrado por conexión y nivel exterior 1, capturó el estado **después** de las escrituras y validaciones: cuota pagada por 300, fecha de pago; corrida/colilla 4; ADELANTOS 300 referenciando cuota 6; INSS 70; salario 1.000; neto 630; asiento **44 / NOM-000004** con D 6.7: 1.000 y H caja: 630, anticipos: 300, retenciones: 70.

El escritor veía esas filas; el observador conservaba íntegro el snapshot anterior. El listener lanzó `LAB_W08_POST_QUOTA_COLILLA_ASIENTO_SENTINEL`. El servicio ejecutó rollback y propagó la excepción. Se comprobó la restitución exacta de las **39 tablas**, desde ambos PDO: cuota pendiente/pagado 0/fecha null, remanente 300; sin corrida, colilla, conceptos o asiento transitorios ni efectos ajenos. Nivel Laravel final cero, PDO sin transacción.

No hubo transacción exterior de prueba ni fallo introducido en el ERP. Los huecos AUTO_INCREMENT de corrida/colilla 4 y asiento 44 no representan filas residuales. Esta prueba acredita rollback transaccional; no una anulación comercial de adelanto o nómina ni todos los puntos posibles de excepción.

## 7. Preservación, errores y límites

El snapshot inicial de las 37 tablas coincidió completamente con W07. Se verificó la cadena de hashes de resultados locales/externos W01–W07 y se conservaron **34 hashes** de sus JSON e informes. Al final, todas las filas anteriores por PK/columnas y esos hashes permanecían idénticos. Durante el ensayo las 33 tablas ajenas a cuotas y los cinco objetos de nómina/contabilidad escritos coincidieron con la preparación W08. El período contable antiguo, empleados, colillas y asientos W01–W07 no cambiaron.

No hubo fallos inesperados ni correcciones empresariales. El centinela y los rechazos H07 son resultados previstos; cero aserciones fallidas. La numeración legacy de adelantos usa `CXC-` + `time()` por segundo: el arnés separó las tres altas por cambios reales de segundo, con espera delimitada de 2,5 s. No fabricó números ni corrigió el servicio. No se ensayó ni se afirma seguridad concurrente de esa numeración.

Archivos nuevos: `tests/LabWindows/W08Support.php`, `bootstrap-w08.php`, `w08-preflight.php/.ps1`, `w08-schema.php/.ps1/.sql`, `w08-prepare.php/.ps1`, `w08-integration.php`, `run-w08.ps1`; este informe y cuatro JSON en `docs/lab-w08/`. Solo se añadieron archivos del arnés/evidencia y archivos propios bajo el laboratorio. Verificación: seis PHP y cuatro PowerShell sin errores de sintaxis; JSON, hashes y conteo de aserciones comprobados. Sin suites generales ni operaciones Git de escritura. Los launchers rechazan repetir esta corrida; no debe vaciarse o reutilizarse para reproducirla.

El remanente parcial de 270 queda sin reprogramar. No se decidió su recuperación posterior, ni la de 100 anterior al período: **H11-B continúa pendiente de política/exigibilidad**. No se infirió una cancelación a partir de descripciones de movimientos contrarios. AC-05, conceptos personalizados y aprobación fiscal/laboral siguen pendientes; no se cambiaron tasas, servicios, migraciones o políticas.

Cobertura de servicio/controlador directo con Laravel/MySQL reales, sin kernel HTTP, middleware, permisos empresariales o interfaz. No se probó una segunda recuperación de una cuota ya parcial en otro período, cuota pagada con fecha dentro del período objetivo de forma aislada, múltiples adelantos por empleado, concurrencia, anulación comercial o continuidad de atrasos. La evidencia no habilita una operación empresarial ni certifica reglas laborales.

Próxima prueba focalizada recomendable, con alcance separado: varias cuotas del mismo período y empleado, insertadas fuera de orden, verificando prioridad vencimiento/id y cap agregado, sin ampliar la selección a atrasos. LAB-W08 se detiene aquí, sin activar otros módulos ni integración bancaria.
