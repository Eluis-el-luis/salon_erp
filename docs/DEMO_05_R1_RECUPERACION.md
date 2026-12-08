# DEMO-05-R1 — Recuperación mínima preparada

**Resultado final: cuatro posiciones 82–85 ejecutadas y confirmadas; 82/82 pasos totales completados.** El prefijo de 86 tablas y las 78 confirmaciones anteriores se validaron antes del DDL; no se repitieron. La cuenta estructural queda pendiente del cierre administrativo obligatorio.

Observador PDO independiente (2026-12-08 06:27:01 UTC): **PASS, 3.157 comprobaciones, cero fallos**. Esquema completo esperado de **93 tablas InnoDB vacías**, 1.067 columnas, 349 índices, 166 FK (249 columnas referenciantes), 32 CHECK enforced, 83 UNIQUE y 93 PK. Las siete tablas pendientes están instaladas; definiciones persistidas comparadas con metadata fresca. Cero datos comerciales y transacciones propias finales. Guardas financieras sin habilitar. Evidencias de la copia: `storage/app/private/demo-schema-recovery-r1.jsonl` y `demo05-r1-schema-observer.json`. No hubo fallos ni reintentos.

**Ejecutar ahora `03-close-schema-account.sql` en HeidiSQL y acreditar bloqueo/revocación.** No se inicia ninguna fase adicional. El texto siguiente conserva la preparación y el alcance aprobados; sus referencias a estado pendiente describen el momento anterior a esta ejecución.

## Causa y adaptación

La fuente de reversión bancaria contiene una guarda exclusiva de `salon_erp_test` / `salon_erp_tester@localhost` / `testing`. En la **nueva copia derivada R1**, únicamente ese método privado cambia a `salon_demo_202612`, `salon_demo_schema@127.0.0.1`, MySQL 8.4.3, entorno demo y raíz fija de la copia. Exige además el `SchemaInstallGuard` existente, ligado al mismo PDO, UUID, datadir, grants y conexión Laravel única. No se cambia la migración histórica ni se elimina su protección.

El AST de toda la clase, excluyendo ese método, coincide con el preparado anterior: **DDL bancario intacto**. Los otros tres pasos son idénticos byte por byte. No se cambian reglas económicas ni guardas de negocio.

## Paquete y alcance

[recovery-manifest.json](demo-05-r1/recovery-manifest.json), hash lógico:

`c7bf196e2ecabe1ddae122589f1ad6798d9512990dc75af9d10229f79c64a62e`

Incluye cuatro fuentes, guarda estructural, recuperador, observador independiente y huellas del prefijo. El ejecutor exige aprobación nueva de este hash y staging en la copia demo. No utiliza el instalador inicial ni su hipótesis de base vacía.

| Posición original | Fuente pendiente | Estado R1 |
| --- | --- | --- |
| 82 | `2026_11_16_000003_create_bank_charge_refunds.php` | Solo guarda estructural adaptada |
| 83 | `2026_11_21_000001_prepare_shared_service_contract.php` | Sin cambios |
| 84 | `2026_12_03_000001_create_unit_inventory_trace.php` | Sin cambios |
| 85 | `2026_12_04_000001_create_cash_refund_trace.php` | Sin cambios |

Los padres de las siete tablas faltantes están identificados en el manifiesto. Los padres existentes quedan cubiertos por las 86 definiciones del prefijo; las referencias entre tablas nuevas se satisfacen en el orden 82→85. Se conservan H03-B2 estructural y la dependencia de F1c respecto de F1b. Esto no habilita H03/H04-B/H06/F1b/F1c.

## Preservación y comprobaciones

Se verificaron el journal original con 78 confirmaciones y STOP en 82, y su coincidencia con la observación SQL de DEMO-05: **86 tablas vacías, 957 columnas, 279 índices, 136 FK y 21 CHECK exigibles**. No se repitieron sus 2.508 comprobaciones SQL. No hay objetos nuevos instalados por R1.

**67 comprobaciones offline aprobadas**: hashes, AST, sintaxis de los ocho PHP ejecutables, padres, prefijo alterado rechazado aunque conserve el número de tablas, rechazo sin aprobación/staging y guarda PDO cerrada. [verification.json](demo-05-r1/verification.json). Cero conexiones SQL y cero DDL en R1; no es una nueva acreditación SQL del estado actual.

Antes del primer DDL, el recuperador hará una comparación SQL fresca de las 86 definiciones completas y ausencia de filas. Cualquier diferencia detiene la recuperación. Revalidará identidad y estado entre pasos; utilizará `demo-schema-recovery-r1.jsonl`, sin modificar el journal anterior. Ante fallo conserva el prefijo y no reintenta ni ejecuta down/DROP/TRUNCATE. El observador preparado verificará después las definiciones, tipos, índices, FK, CHECK y ausencia de datos mediante otro PDO.

## Permisos y decisión

Según confirmación administrativa del desarrollador: cuenta estructural **bloqueada Y y solo USAGE**; runtime conserva SELECT/INSERT/UPDATE/DELETE exclusivamente sobre la base demo. R1 no modificó cuentas ni permisos y no leyó contraseñas.

**Autorización recibida para el hash indicado; NO-GO todavía para datos sintéticos y HTTP.** Se recalculó el hash y verificaron los nueve archivos del paquete ya trasladado a `salon-demo-202612/docs/demo-05-r1`. Journal y observación originales intactos; no se leyeron ni trasladaron secretos. [Evidencia de staging](demo-05-r1-stage.json). Falta restaurar temporalmente los seis permisos estructurales sobre la base demo y desbloquear solo durante la ventana. Al finalizar o fallar, ejecutar nuevamente [03-close-schema-account.sql](demo-05/03-close-schema-account.sql) y acreditar bloqueo/revocación.

No se iniciaron datos, usuarios, login, seeders, W15 o nuevas fases. El siguiente trabajo, una vez completado y cerrado el esquema, será preparar catálogos/usuarios sintéticos y runtime, bajo autorización separada.
