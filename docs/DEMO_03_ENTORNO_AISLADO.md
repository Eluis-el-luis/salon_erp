# DEMO-03 — Entorno independiente

Fecha: 7 de diciembre de 2026. **Preparación de archivos; SQL y recorrido HTTP pendientes.**

## Aplicación y configuración

Destino: `E:\laragon\www\salon-demo-202612`. La copia conserva `app`, `routes`, `resources`, `config`, bootstrap, migraciones/seeders/factories, dependencias Composer/npm y recursos compilados. Se comparan hashes de origen y copia; no se modificó código funcional del proyecto original. No se redujeron módulos: Dashboard, catálogos, inventario, agenda, POS, Caja, finanzas, contabilidad, RRHH, asistencia, administración, reportes y demás componentes conservan sus fuentes.

**Copia finalizada: 14.654 archivos / 133.830.746 bytes; todos los hashes coinciden.**

Se excluyen `.env*` originales, `.git`, almacenamiento empresarial, cachés, sesiones, logs, bases, respaldos, documentación/evidencia histórica y archivos de autenticación de dependencias. No se transfieren uploads históricos. Se crean almacenamiento vacío y `.env` propio con clave aleatoria nueva, contraseña nueva reservada para la futura cuenta demo, cookie y caché independientes, `APP_ENV=demo`, `APP_DEBUG=false`, correo en memoria y sin lanzamiento de workers/scheduler. El `.env` nuevo tiene ACL limitada al usuario de preparación, SYSTEM y administradores.

La configuración SQL está **sin acreditar**, con puerto centinela `1`; no representa un servidor autorizado. `DEMO_PENDING.json` documenta ese estado y `START_DEMO.ps1` rechaza el arranque. No ejecutar directamente Artisan, servidor HTTP o Composer setup hasta completar el preflight y el esquema. Esto no altera rutas, permisos ni módulos.

Se conserva Excel corregido y la condición de PDF de DEMO-02. PDF continúa pendiente en backend y se oculta únicamente en demo cuando falta DomPDF. Las puertas financieras existentes se copian sin habilitarlas; no se registran autoridades nuevas.

La búsqueda focalizada de conexiones encontró lectores de laboratorio con DSN fijo a `salon_erp_test` (`PilotDemoReadOnly`, `SyntheticFinancialPresentationDraftReader` y `AccountingCatalogueInventoryReader`). Sus guardas exigen bootstrap/constantes de pruebas y entorno `testing`; no se ejecutaron ni se transfieren esos launchers. Se conservan las guardas originales. La futura cuenta exclusiva deberá impedir acceso a esas bases también por grants; la copia PHP por sí sola no acredita esa exclusión.

## SQL: bloqueo efectivo

El preflight del host no encontró proceso MySQL bajo `E:\laragon\bin\mysql` ni listener en 3306. Esto no excluye una instancia en otra ubicación/puerto. No se arrancó ningún servicio ni se probaron contraseñas. Falta endpoint y canal administrativo autorizado para acreditar versión, UUID, grants y ausencia de los nombres propuestos.

**Base `salon_demo_202612` y cuenta `salon_demo_runtime`: no creadas ni utilizadas.** Su ausencia en el servidor tampoco se comprobó. Cero conexiones SQL, DDL, DML o cambios de permisos; las cuatro bases protegidas no se accedieron. El aislamiento de archivos está preparado; el aislamiento SQL aún no está acreditado.

## Esquema completo: identificado y pendiente

El inventario estático [schema-inventory.json](demo-03/schema-inventory.json) registra 85 migraciones principales, sus hashes, referencias FK explícitas, modelos y seeders. Los 93 nombres encontrados en instrucciones CREATE **no son una cifra certificada de tablas finales**. No se utilizó el esquema reducido W15.

| Módulos | Dependencias identificadas, entre otras |
| --- | --- |
| Acceso/administración/notificaciones | `roles`, `users`, tokens, `notifications`, sesiones/colas/caché |
| Catálogo/agenda/clientes | `items`, `services`, variantes, categorías, fórmulas, grupos, `clients`, `appointments`, `appointment_user` |
| Inventario/compras/proveedores | `lotes`, `stock_ledger_entries`, compras/líneas, CxP, pagos de proveedor, mermas, aperturas |
| POS/Caja | `sales`, `sale_details`, consumos, `pagos`, `cash_sessions`, caja chica y movimientos |
| Contabilidad/Dashboard/finanzas | cuentas, períodos, asientos/detalles, políticas, metas, bancos/conciliación, divisas/transferencias/retiros |
| RRHH/asistencia/portal | empleados, turnos, ausencias, asistencia, comisiones, propinas, estructuras, corridas/colillas, adelantos/cuotas y portal |
| Trazabilidad cerrada | tablas y constraints F1b/F1c presentes en las fuentes; control durable de laboratorio separado, sin autoridad operativa |

Falta consolidar las definiciones finales, orden de FK/índices y modificaciones históricas en un instalador completo no destructivo. No se preparó ni ejecutó un manifiesto DDL cerrado: requeriría trabajo adicional. Señales concretas: `2026_07_31_061430_fix_sales_and_details_schema.php::up()` elimina y recrea ventas/detalles; otra migración elimina una columna de agenda; cuatro invocan seeders. No ejecutar `php artisan migrate` ni `composer setup` como atajo.

Los modelos con tabla explícita se contrastaron con CREATE; las dos excepciones técnicas son `cash_demo_runs` y `cash_demo_operations`, pertenecientes al protocolo de laboratorio, no motivo para activar sus puertas. El análisis no certifica columnas, consultas dinámicas ni cobertura de modelos con nombre implícito.

La secuencia base de seeders identificada es roles → catálogo contable base → cuentas complementarias → catálogos administrativos → RRHH. **No se ejecutó.** Monedas, usuarios demo y demás datos mínimos deberán fijarse explícitamente con las fuentes actuales y credenciales nuevas, sin copiar registros históricos.

## Verificación y siguiente paso

Evidencia: [host-preflight.json](demo-03/host-preflight.json), [copy-manifest.json](demo-03/copy-manifest.json) y [verification.json](demo-03/verification.json). La comprobación focalizada carga el autoload Composer real de la copia y contrasta fuentes/configuración/almacenamiento sin bootstrap Laravel, PDO o HTTP. No acredita login, exportaciones HTTP ni operaciones de negocio.

Resultado final: **437 comprobaciones aprobadas, cero fallidas**; clases de controladores/servicios y exportador cargadas desde la copia, fuentes activas coincidentes, configuración nueva y almacenamiento vacío. Las 14 comprobaciones de exportación de DEMO-02 no se repitieron.

Incidencia de preparación: el primer script falló al sumar hashtables mediante `Measure-Object` en PowerShell, antes de crear el destino. Se corrigió únicamente el script de copia. No se repitieron escrituras de efecto incierto.

El verificador inicialmente exigió un `.bak` excluido; se alineó con las exclusiones registradas. La lectura del `.env` nuevo fue denegada desde el sandbox y se verificó bajo la cuenta de preparación con permiso explícito, sin ampliar su ACL ni imprimir secretos. Ningún fallo requirió tocar código funcional o datos.

**GO para conservar la copia preparada; NO-GO para arrancar o ensayar el ERP.** Dos dependencias concretas restantes: acreditar la instancia y canal administrativo, y aprobar el instalador final de todos los módulos. Después podrán crearse base/cuentas con permisos exclusivos, instalarse el esquema y datos sintéticos bajo autorización posterior y verificarse primero el recorrido prioritario, sin ocultar los módulos restantes. DEMO-04 no se inicia automáticamente.
