# DEMO-06 — Login y navegación operativos

8 de diciembre de 2026. **URL: http://127.0.0.1:8092**. Copia completa en `E:\laragon\www\salon-demo-202612`; servidor local activo, sin workers.

- Runtime acreditado por PDO y Laravel: MySQL 8.4.3, UUID `3204181f-8af1-11f1-91c3-0250ee2ea75b`, `salon_demo_runtime@127.0.0.1`, base `salon_demo_202612`; únicamente SELECT/INSERT/UPDATE/DELETE en esa base y roles SQL NONE. No se utilizó root ni la cuenta estructural.
- Se preservaron contraseña, APP_KEY, `APP_ENV=demo`, `APP_DEBUG=false`, almacenamiento y cookie propios. Se cambió únicamente el puerto centinela a 3306 después del preflight.
- Fallo del verificador: ruta incorrecta `docs/demo-05/check-runtime-secret.php`; corregida a `docs/demo-06/check-runtime-secret.php`, también en su generador. No se repitió la entrada ni se cambió la contraseña válida. La conexión real pasó.
- Inicialización atómica mediante seeders específicos existentes: RoleSeeder, ContabilidadBaseSeeder, CuentasComplementariasSeeder, AdminCatalogoSeeder, RrhhBaseSeeder y UserSeeder configurado en memoria. No DatabaseSeeder/DemoSeeder ni migraciones.
- Datos: 5 roles; 1 propietario sintético `demo.owner@example.test` con rol existente `alvaro` y expediente RRHH; 63 cuentas; monedas NIO/USD; 3 grupos, 5 categorías, 2 plantillas fiscales; 4 ausencias, 3 turnos y estructura salarial con 9 conceptos. Sin saldos ni operaciones comerciales. Los períodos siguen vacíos, pues el servicio los genera cuando corresponde; no fueron necesarios para el Dashboard.
- Contraseña/PIN nuevos en `storage/app/private/demo06-access.json` de la copia, con ACL privada. No se imprimieron ni guardaron en este informe. Se usó el rol propietario porque el RBAC vigente no permite Dashboard al rol admin; no se cambió RBAC.
- HTTP real con cookies y CSRF: GET login 200 → POST login 302 → Dashboard 200; API Dashboard 200 JSON; CSS/JS compilados 200. Inventario/Kárdex, Servicios, Agenda, Caja, POS, Historial, Contabilidad/Mayor/Resultados, Bancos, RRHH/Empleados, Asistencia, Clientes, Proveedores y Reportes devolvieron 200. Cero HTTP 500.
- Límites: comprobación HTTP, sin ejecutar JavaScript de navegador ni probar operaciones financieras. F1c/H03/H04-B/H06 continúan cerradas. No se alteraron bases protegidas, migraciones ni código funcional original.

Evidencia local de la copia: `storage/app/private/demo06-activation.json`, `demo06-http-check.json`, `demo06-server.json`. Launcher propio: `START_DEMO.ps1` (rechaza puerto ocupado; no inicia servicios ajenos).

**GO para iniciar sesión y navegar.** Pendiente para presentar operaciones: cargar productos/servicios/clientes sintéticos y ensayar el recorrido comercial autorizado. No se inició esa fase.
