# CLAUDE.md - Salon ERP

@AGENTS.md

Si algo de este archivo contradice a AGENTS.md, gana este archivo.

## Qué es

ERP completo en Laravel para un salón de belleza. Está casi terminado: la tarea actual es auditar, estabilizar y simplificar el código para entregar una versión estable. Entorno: Windows 10, Laragon v8.6.1, PowerShell.

## Carpetas

- Principal (única donde se edita): `E:\laragon\www\salon-erp`
- Demo: `E:\laragon\www\salon-demo-202612`. Solo lectura, para comparar. Está instalada en las computadoras del salón y tiene cambios que aún no están en el principal (ver `docs/pendientes-demo-a-principal.md`).
- `E:\salon-erp-backups`: respaldos. Nunca modificar ni borrar.
- `E:\salon-lab-w01`, `E:\salon-lab-w15`, `E:\salon-pilot-build`: información de pruebas, prototipo y proceso de creación del `.exe` instalador. Solo lectura; preguntar qué contiene cada una antes de asumirlo.
- `E:\laragon\www\salon-demo-202612\installer`: generador del .exe del salón. Solo lectura hasta decidir cómo construirlo desde el principal.


## Fuentes de verdad (en este orden)

1. `docs/`: estado actual (cambios, mejoras, pendientes). Leer solo lo que la tarea necesite, empezando por el índice.
2. El código y las migraciones reales.
3. `AGENTS.md`. Puede estar desactualizado: por ejemplo, dice que `tests/` solo tiene ejemplos, pero ya existen pruebas reales. Verificar antes de afirmar qué está cubierto.

## Restricciones duras

- - El catálogo oficial es docs/Catalogo de cuentas proporcionado por el contador.xlsx (el que usa el salón). El código se alinea a él, no al revés. Los cambios de códigos se hacen solo dentro de la fase de catálogo; fuera de ella, no agregar, renombrar ni reasignar cuentas sin confirmación.
- Las pruebas nunca corren contra la base de datos real. Antes de ejecutarlas, confirmar a qué base apuntan (`phpunit.xml`, `.env.testing`).
- No ejecutar comandos destructivos de base de datos (`migrate:fresh`, `db:wipe`, etc.) sin autorización explícita.
- No editar la demo, los respaldos ni las demás carpetas de `E:\`.
- No hacer push ni merge sin que se pida.

## Cómo trabajar

- Rama `auditoria`. Commits pequeños, un tema por commit.
- Para tareas que toquen más de un par de archivos: primero un plan (modo Plan, Shift+Tab dos veces) y esperar aprobación antes de editar.
- Reglas financieras, inventario o nómina: prueba antes y después del cambio. Nunca relajar una restricción para que un test pase.
- Una tarea por conversación; usar `/clear` al cambiar de tema. El contexto duradero vive aquí y en `docs/`.
- Al terminar cada tarea, reportar: qué cambió, qué pruebas se corrieron y con qué resultado, y qué no se pudo verificar.
- Actualizar `docs/` cuando un cambio altere comportamiento o reglas.

## Herramientas

- La sección 9 de AGENTS.md prohíbe `grep`, `cat`, etc. porque fue escrita para otro agente. Aquí usar las herramientas propias de lectura y búsqueda de Claude Code, y PowerShell para comandos.
- Si `php` o `composer` no se reconocen, avisar: probablemente falta el PATH de Laragon.
- Windows: no editar archivos con python ni heredocs en la shell (se cuelgan); usar la herramienta Edit. Los comandos largos, siempre con timeout.

## Prioridades actuales (borrar esta sección al terminar la auditoría)

1. Seguridad de rutas y API: protección real de `routes/api.php`, alcance del bypass de `admin`, permisos por rol.
2. Cobertura de los flujos financieros: asientos que cuadran, reversiones, caja, divisas, nómina, FIFO.
3. Pasar al principal los cambios de la demo, con pruebas.
4. Mover closures de `routes/web.php` a controladores, sin cambiar comportamiento.
5. Código legacy (`Nomina` antigua, flujo antiguo de CxP): proponer qué se elimina; no borrar sin confirmación.

- Estado y siguiente paso del trabajo: docs/PLAN-ACTIVO.md. Léelo al empezar cada sesión y actualízalo al terminar.