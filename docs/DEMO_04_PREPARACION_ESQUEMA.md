# DEMO-04 — Instalación completa preparada, sin ejecutar

Destino único: `E:\laragon\www\salon-demo-202612` / `salon_demo_202612`. Fecha: 7 de diciembre de 2026.

**Ruta elegida:** instalación estructural derivada de las migraciones actuales. No se encontró un SQL completo, vigente y sin datos entre `database`, soportes y artefactos no históricos revisados. El bootstrap anterior de 74 migraciones no representa las 85 actuales. No se examinaron dumps empresariales ni se retomó W15.

## Paquete preparado

- [schema-plan.json](demo-04/schema-plan.json): 85 fuentes fijadas por SHA-256; 82 pasos derivados, en orden, y tres sustituidos explícitamente. Hash lógico: `a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c`.
- [prepared](demo-04/prepared): definiciones estructurales de todos los módulos. No se reconstruyeron tablas manualmente ni se modificaron migraciones originales.
- [prepare-schema.php](demo-04/prepare-schema.php): derivación offline con el parser PHP instalado; nunca ejecuta los métodos de migración. Rechaza cambios en las fuentes y sobrescritura de la preparación.
- [install-prepared.php](demo-04/install-prepared.php) y [SchemaInstallGuard.php](demo-04/SchemaInstallGuard.php): ejecutor específico, cerrado por defecto. Sin `--execute`, no abre SQL. Requiere perfil aprobado independiente, entorno estructural privado y conexión acreditada; no usa el migrador general ni inventa registros en `migrations`.
- [installation-profile.pending.json](demo-04/installation-profile.pending.json): propuesta **no aprobada**, sin UUID/datadir supuestos ni contraseñas.

Las dos creaciones iniciales de ventas/detalles se sustituyen por su definición completa posterior: se omiten sus dos DROP. La columna obsoleta `appointments.stylist_id` se omite desde CREATE y no se ejecuta su posterior eliminación; se conserva el pivot y la corrección H13 de la FK hacia servicios. No se alteran las reglas de agenda.

Se retiraron 24 bloques: tres correspondientes a esa consolidación y 21 de datos/seeders/backfills. Las definiciones restantes de Schema y sentencias DDL originales se contrastaron mediante AST; se mantienen columnas, índices, constraints y módulos. Se conservaron los **93 nombres distintos de tablas CREATE encontrados**, lo que no equivale a certificar el número final ni la aceptación de todas las FK en MySQL. Las restricciones estructurales F1b/F1c se conservan; su instalación no habilita funciones cerradas. El protocolo durable exclusivo de laboratorio no se incorpora como módulo empresarial.

## Procedimiento mínimo para autorizar

1. Obtener por HeidiSQL identidad fresca (`@@server_uuid`, `@@datadir`, versión/puerto), grants y comprobar que la base demo está completamente vacía. La existencia de la base y runtime fue comunicada por el desarrollador; no se extrajeron credenciales ni se abrió PDO en esta fase.
2. Autorizar el hash anterior y crear una cuenta temporal separada `salon_demo_schema@127.0.0.1`, exclusivamente sobre `salon_demo_202612`, con `SELECT, INSERT, CREATE, ALTER, INDEX, REFERENCES`, sin permisos globales/roles/GRANT OPTION. No ampliar el runtime. `INSERT` es un requisito técnico de ALTER TABLE en MySQL 8.4; el ejecutor rechaza INSERT/UPDATE/DELETE de aplicación. [Referencia MySQL](https://dev.mysql.com/doc/refman/8.4/en/alter-table.html).
3. Preparar **solo en la copia demo** `.env.schema` privado: entorno demo, host `127.0.0.1`, puerto `3306`, base demo, usuario estructural y contraseña nueva. Sin DB_URL/socket alternativos ni configuración cacheada. No se utiliza el `.env` original. Sellar un archivo nuevo `installation-approval.json` con UUID/datadir observados, `approved=true` y hash del plan; el archivo pending permanece intacto.
4. Ejecutar, únicamente después de esa autorización, el ejecutor específico con `--execute`. Exige la misma identidad/PDO, bloquea reconexión, verifica hashes de las fuentes de la copia y preparados, exige esquema vacío y reserva un marcador exclusivo. No ejecuta seeders ni DML de negocio; no llama a `down()` ni al migrador general.
5. Registrar intención/confirmación por paso y SHOW CREATE persistido en `storage/app/private/demo-schema-installation.jsonl` de la copia. Si falla, detener sin repetir ni limpiar; preservar prefijo y solicitar recuperación concreta. Revocar permisos temporales y bloquear la cuenta estructural también ante fallo. Comprobar después columnas/FK/CHECK/índices reales y tablas vacías, sin deducir integridad solo por cantidades.

No se incluye ejecución automática de GRANT/REVOKE. La administración hará esas operaciones únicamente bajo autorización posterior. El ejecutor no amplía privilegios ni reanuda una instalación parcial.

## Validación y límites

[verification.json](demo-04/verification.json): **515 comprobaciones offline aprobadas**: hashes de fuentes/preparados, preservación AST de las definiciones, sintaxis PHP de los 82 pasos, exclusión de mutaciones/seeders y rechazos de la guarda. Se comprobó también el modo predeterminado sin SQL del ejecutor. No son pruebas MySQL de las FK o de los cambios históricos. El generador rechazó inicialmente una diferencia de cobertura antes de producir el paquete; se corrigió la selección del nodo de columna, sin tocar fuentes.

**Cero conexiones SQL y cero DDL/DML/grants en esta intervención.** No se cambiaron el puerto centinela, launcher, credenciales runtime, módulos, reglas económicas o puertas de la copia. Bases protegidas y proyecto funcional original intactos.

**GO para solicitar instalación controlada; todavía no para arrancar el ERP.** Bloqueos concretos: UUID/datadir y esquema vacío pendientes de lectura verificable; cuenta/credencial estructural temporal y autorización del paquete. Después de instalar y verificar, faltarán exclusivamente los catálogos base seleccionados y usuarios/datos sintéticos autorizados para poder iniciar sesión y ensayar; no se ejecutará un seeder general como atajo.
