# DEMO-02 — Preparación funcional

Fecha: 2026-12-06. **Exportación Excel corregida; PDF oculto en modo demo; entorno SQL independiente todavía bloqueado.** No se retomaron W15 ni funciones cerradas.

## Cambios y validación

| Exportación | Resultado |
| --- | --- |
| Excel | Laravel Excel instalado **4.0.3** exige `collection(): Enumerable` y `styles(): ?array`. Se añadió el import/tipo de colección y `styles(): array`, compatible por covarianza. No cambió la consulta, orden, mapeo, valoración o stock. |
| PDF | `barryvdh/laravel-dompdf` y `dompdf/dompdf` no están instalados; la fachada tampoco existe por autoload. Las menciones DomPDF del lock son opcionales de otro paquete. Sin instalar dependencias no hay corrección mínima. El botón PDF se oculta **solo con `APP_ENV=demo` cuando falta la fachada**. La ruta y otros módulos permanecen intactos; el backend PDF sigue pendiente y la URL directa no está corregida. |

Archivos modificados: `app/Exports/KardexExport.php`, `resources/views/inventory/kardex.blade.php`. Nuevo test: `tests/Support/demo02-exports.php`.

Prueba focalizada ejecutada con PHP 8.3.30:

```powershell
& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -d auto_prepend_file= -d auto_append_file= -d zend.exception_ignore_args=1 tests/Support/demo02-exports.php
```

**14 aserciones aprobadas**, salida final sin advertencias: escritor real de Laravel Excel genera XLSX, PhpSpreadsheet lo vuelve a leer, encabezados/celdas monetarias/usuario/estilos correctos y vista Blade real del Kárdex renderizada. Excel permanece visible; PDF desaparece en demo y conserva su comportamiento anterior fuera de demo. También pasó `php -l` del exportador.

Límite: persistencia sustituida por consultas sintéticas en memoria, layout de prueba y sesión/rutas mínimas. El resolver no puede abrir PDO; no se cargaron `.env`, bootstrap empresarial o bootstrap PHPUnit. Temporales propios fuera del almacenamiento empresarial. **No equivale a probar HTTP, autenticación/RBAC, SQL o ausencia de 500 en el recorrido completo.**

## Entorno real y bloqueo

- Aplicación demo: **no creada**. Destino propuesto `E:\laragon\www\salon-demo-202612`, inexistente en la inspección.
- Base/cuenta utilizadas: **ninguna**; cero conexiones SQL, DDL, DML o cambios de grants.
- Propuestas, no creadas: `salon_demo_202612` y `salon_demo_runtime`, con DML únicamente sobre esa base y sin DDL/GRANT OPTION ni acceso a las cuatro bases protegidas.
- Falta confirmar endpoint MySQL y disponer de un canal administrativo autorizado para acreditar versión/UUID/puerto/cuenta/grants y comprobar si los nombres propuestos ya existen. No se intentó root sin contraseña ni se extrajeron credenciales existentes.

La revisión estática focalizada encontró **85 migraciones principales**. Roles precede a usuarios, pero no se autoriza el migrador completo: `2026_07_31_061430_fix_sales_and_details_schema.php::up()` elimina `sales`/`sale_details`; otras migraciones eliminan columnas o invocan seeders. Ejemplos: `2026_10_13_110001_admin_catalogos_base.php` ejecuta `AdminCatalogoSeeder` y la migración bancaria ejecuta `CuentasComplementariasSeeder`. Falta fijar un plan de instalación específico, revisado y sin comandos destructivos/generalistas; no se modificaron migraciones históricas.

## Propuesta ejecutable por etapas, pendiente de autorización

1. Acreditar instancia mediante SELECT/SHOW, sin escribir. Comprobar ausencia de la base/cuenta propuestas; si existen o hay discrepancias, detener. Enumerar y aprobar creación de esos dos recursos y permisos temporales de un provisionador exclusivo antes de cualquier DDL.
2. Crear la copia de aplicación sin `.env*`, secretos, logs, backups, cachés, sesiones o datos históricos. Entorno propio con clave nueva, `APP_ENV=demo`, `APP_DEBUG=false`, conexión exclusiva, almacenamiento propio y sin workers/endpoints externos. La cuenta runtime solo podrá escribir en `salon_demo_202612`; verificar grants e identidad efectiva antes de arrancar Laravel. No copiar configuración cacheada ni modificar el `.env` principal.
3. Aplicar únicamente el plan de esquema aprobado y fixtures sintéticos mínimos; stock mediante compra real a crédito. Ensayar catálogo → inventario/Kárdex/Excel → agenda independiente → apertura de caja → venta NIO → ticket/historial. Contabilidad solo si pasa. No incluir anulación, reembolso, servicios desde citas o consumos pendientes.

Las puertas `shared_services`, `unit_inventory` y `cash_refund` siguen en `false`; no se cambiaron RBAC, políticas o servicios financieros. Las bases `salon_erp`, `salon_erp_test`, `salon_erp_bootstrap_check` y `salon_lab_core` no se utilizaron ni modificaron.

**Dictamen: GO para las correcciones locales verificadas; NO-GO para ensayar todo el recorrido hasta acreditar y preparar el entorno independiente.** Se solicita confirmar la instancia y autorizar específicamente el preflight/recursos nuevos propuestos; no se inicia esa intervención automáticamente.
