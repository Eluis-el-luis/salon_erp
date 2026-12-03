# LAB-00 — Compatibilidad para laboratorio Debian independiente

Fecha: 21 de noviembre de 2026. Referencia de código inspeccionada: `3e2859c`.

**Resultado:** existe una combinación de plataforma compatible con las restricciones declaradas. La ejecución integrada todavía está bloqueada por el bootstrap ligado a una base protegida, las identidades de H03, la selección del esquema y las autorizaciones de aprovisionamiento. Este documento no certifica instalación, compatibilidad física ni resultados SQL.

Se realizó inspección estática de archivos versionados y documentación. No se inició Laravel, no se leyeron archivos de credenciales, no se abrió PDO ni se ejecutaron SQL, pruebas, builds, instalaciones o copias. Único archivo creado en LAB-00: este documento. No se cambiaron puertas, código funcional ni configuración del anfitrión.

## 1. Requisitos técnicos confirmados

Los manifiestos y sus locks son la autoridad de dependencias; una restricción declarada no es la versión instalada comprobada.

| Componente | Declaración / resolución del lock | Implicación |
| --- | --- | --- |
| PHP | `^8.3` | PHP 8.2 no satisface el proyecto. PHP 8.4 está admitido por las restricciones examinadas, pendiente de regresión funcional. |
| Laravel | `^13.8` / **v13.23.0** | Instalar desde el lock; no actualizar para preparar el laboratorio. |
| Sanctum | `^4.0` / v4.3.3 | Su presencia no demuestra autenticación de cualquier ruta. |
| Excel / PhpSpreadsheet | `^4.0` / 4.0.3; PhpSpreadsheet 5.10.0 | Necesitan extensiones XML, GD y ZIP, entre otras. |
| Exportador SQL | `ifsnop/mysqldump-php` v2.12 | Dependencia existente; instalarla no autoriza ejecutar respaldos o restauraciones. |
| PHPUnit | `^12.5.12` / 12.5.33 | Requiere PHP >=8.3; conservar dependencias de desarrollo para pruebas seleccionadas. |
| Composer | Runtime API `^2.2` en dependencias; lock con `plugin-api-version: 2.9.0` | Usar Composer 2 mantenido. El metadato del lock no establece por sí solo un mínimo obligatorio de Composer 2.9. |
| Vite / plugin Laravel | 8.1.5 / 3.1.3 | Ambos requieren Node `^20.19.0 || >=22.12.0`. |
| Frontend | Tailwind 4.3.3, Alpine 3.15.12, Chart.js 4.4.1 | Reinstalar en Linux; no copiar `node_modules` de Windows. |
| npm | `package-lock.json`, lockfileVersion 3 | Usar una versión que lo interprete, suministrada con el Node elegido; registrar versión efectiva. |
| MySQL | Contratos y guardas requieren MySQL real, InnoDB y funciones de MySQL 8 | MariaDB y SQLite no son sustitutos para esta regresión. |

Huellas SHA-256 leídas del repositorio:

```text
composer.lock     00cd4d6dc0bc2dbd6161d195fdff58458539c14b7c3c392cea212e3f1526a9b0
package-lock.json a6517624bf0f5c22b21db1abccc4b2b4d318935221711f6dff65eb05ac2e41c6
```

Fuentes locales principales: `AGENTS.md`, ambos manifiestos y locks, `vite.config.js`, `config/*.php`, migraciones, `tests/bootstrap.php`, `tests/TestCase.php`, soportes de seguridad y documentos H01/H03/H04/H05/H06/H07/H08/H09/H11 y R01-C0. Los documentos históricos describen resultados anteriores; no se ejecutaron nuevamente en LAB-00.

## 2. Dependencias del sistema

**Recomendación de plataforma:** Debian **13 (trixie), amd64**, instalación mínima y revisión estable de seguridad vigente al aprovisionar. Debian 13 proporciona PHP 8.4; se recomienda esa combinación nativa para evitar un proveedor PHP adicional. Es una recomendación de laboratorio, no equivalencia exacta con PHP 8.3.30 de Laragon. Véanse las [notas oficiales de Debian 13](https://www.debian.org/releases/trixie/release-notes/whats-new.en.html).

| Grupo | Paquetes/capacidades propuestos | Carácter |
| --- | --- | --- |
| PHP | `php8.4-cli`, `php8.4-common`, `php8.4-mysql`, `php8.4-bcmath`, `php8.4-mbstring`, `php8.4-xml`, `php8.4-gd`, `php8.4-zip` | Requeridos por código, dependencias o pruebas MySQL. Confirmar nombres/disponibilidad al instalar. |
| Complementos PHP | `php8.4-curl`, `php8.4-opcache`; `php8.4-intl` opcional | cURL facilita clientes HTTP y adquisición; OPcache es operativo; no se acreditó intl como requisito obligatorio del flujo financiero. |
| Base Linux | `ca-certificates`, `curl`, `gnupg`, `unzip`, `zip`, `git`, `tzdata`, `locales` | Herramientas recomendadas de instalación/verificación; Git no implica copiar el historial. |
| Diagnóstico/aislamiento | `iproute2`, `nftables`, `netcat-openbsd`, `util-linux`; opcionales `procps`, `lsof` | Inspección de interfaces, sockets, permisos y bloqueo de tráfico. |
| Base de datos | Oracle MySQL Community Server **8.4 LTS**, cliente correspondiente | Repositorio oficial adicional; no instalar `default-mysql-server` como sustitución automática. |
| Web | Ninguno para ejecutar el kernel HTTP en proceso | FPM/Nginx o navegador dentro de Debian solo si una fase posterior los necesita. No publicar servicios al anfitrión. |

Extensiones declaradas por dependencias: ctype, filter, hash, mbstring, OpenSSL, session, tokenizer, JSON, fileinfo, DOM, GD, iconv, libxml, SimpleXML, XML, XMLReader, XMLWriter, ZIP, zlib, PCRE y Phar. Varias vienen integradas en PHP y no tienen paquete Debian independiente. Añadir **PDO/pdo_mysql** para integración y **BCMath** por `InventoryDecimal` y el inventario fraccionable, aunque BCMath no figure como requisito raíz de Composer. Verificar módulos del CLI que ejecutará las pruebas, no solamente del eventual FPM. PCNTL/POSIX pueden ser útiles para herramientas/procesos Linux; no se establecen aquí como requisitos económicos del ERP.

Recursos sugeridos, no medidos: mínimo práctico 2 vCPU, 4 GiB RAM y disco dinámico de 60 GiB; preferible 4 vCPU, 8 GiB y 80 GiB para MySQL, build y procesos concurrentes, dejando margen al anfitrión. Confirmar virtualización disponible y espacio antes de crear la VM; LAB-00 no inspecciona ni modifica esas capacidades.

Directorios privados propuestos: código en `/srv/salon-lab/code`, manifiestos y resultados sintéticos en `/srv/salon-lab/runs`, datos MySQL en su datadir exclusivo del invitado. Deben poder escribirse `storage/`, `bootstrap/cache/`, temporales PHP/Excel, sesiones de ensayo y logs propios. Recrearlos vacíos con propietario de ejecución y permisos mínimos; no usar `chmod 777`, carpetas compartidas ni almacenamiento empresarial. Conservar `America/Managua`, configurado en `config/app.php`, y registrar zona horaria de PHP/MySQL para comparaciones temporales.

## 3. Compatibilidad PHP / MySQL / Node

### PHP y Composer

PHP 8.4 satisface las restricciones PHP examinadas del lock, pero requiere pruebas por cambios de comportamiento respecto de 8.3. Si se exige reproducir exactamente 8.3.30, debe aprobarse por separado su origen, mantenimiento y mecanismo de instalación; no introducir repositorios desconocidos para imitar los launchers Windows.

Instalar dependencias con el lock y sin hooks inicialmente. `composer setup` ejecuta migraciones; `composer test` ejecuta la suite general; `composer dev` inicia servidor, listener de colas y Pail. Los hooks de instalación/autoload llaman a Artisan. **Ninguno es un launcher autorizado para este laboratorio.** La semántica de instalación desde lock está descrita en la [documentación de Composer](https://getcomposer.org/doc/01-basic-usage.md).

El lock no contiene paquetes de tipo `composer-plugin`. La lista `allow-plugins` del manifiesto permite `pestphp/pest-plugin` y `php-http/discovery`, pero no demuestra que estén instalados ni que sean necesarios. No añadir plugins globales para preparar el entorno.

`InventarioController` referencia `Barryvdh\DomPDF\Facade\Pdf`, pero `barryvdh/laravel-dompdf` no está en el lock ni en el manifiesto raíz. La instalación limpia puede descubrir un fallo en exportación PDF. No añadir una dependencia o cambiar el controlador en LAB-00; verificar ese contrato antes de incluir PDF en aceptación.

### MySQL

Usar Oracle MySQL **8.4 LTS**. El repositorio oficial publica una rama `mysql-8.4-lts` para trixie: [índice oficial Debian/MySQL](https://repo.mysql.com/apt/debian/dists/trixie/). Revisar firma y compatibilidad del paquete elegido durante el aprovisionamiento; no se instaló aquí.

El antecedente Laragon fija 8.4.3. Se recomienda evaluar un parche mantenido 8.4.x, registrando versión exacta y divergencias. Una prueba que exige literalmente 8.4.3 debe portarse con autorización o declararse bloqueada: no falsificar versión ni asumir equivalencia. Un cambio a 9.x queda fuera del manifiesto.

El código utiliza `lockForUpdate`, transacciones y savepoints, DECIMAL, JSON y expresiones como `JSON_EXTRACT`, `JSON_CONTAINS`, `JSON_TYPE`, `REGEXP_LIKE`, CHECK, ENUM, modificaciones de columnas, FK compuestas, índices y consultas a `information_schema`/`SHOW CREATE TABLE`. Hay validaciones específicas de MySQL y modo estricto, así como colación `utf8mb4_0900_ai_ci`. La exactitud de importes usa centavos/BCMath; no sustituir por float o SQLite para conseguir resultados positivos. Confirmar InnoDB, precisión, CHECK efectivos, FK, aislamiento y SQL mode en el servidor nuevo antes de fixtures.

Se encontraron **83 archivos de migración versionados**, incluida `2026_11_21_000001_prepare_shared_service_contract.php`, preparada sin ejecutar en H06-P1. Esto no representa un esquema instalado comprobado. Los perfiles históricos AC-05 conservan 82 migraciones y perfiles de 89/91 tablas: no modificarlos para acomodar el laboratorio.

No ejecutar todas las migraciones indiscriminadamente: `2026_07_31_061430_fix_sales_and_details_schema.php` contiene eliminación/recreación de tablas; otras incorporan seeders, backfills de RRHH, usuarios/roles y catálogo. Se necesita elegir y aprobar un DDL de laboratorio revisado. El JSON `tests/Support/fixtures/ac05-schema-v1.json` contiene definiciones técnicas junto con metadatos de identidad/perfiles; no es un dump listo para importar. Si se deriva DDL de él, preparar otro artefacto revisado, sin datos, credenciales, calificadores históricos ni contadores AUTO_INCREMENT heredados, preservando el original.

### Node y frontend

Recomendación: **Node 24 LTS**, versión exacta registrada y verificada al instalar. Node >=22.12 compatible con los engines también es alternativa; no elegir Node 20 solamente porque cumpla el mínimo de Vite. Consultar el [ciclo oficial de Node](https://nodejs.org/en/about/previous-releases).

Reinstalar con `npm ci` desde el lock. Existen bindings Linux de Rolldown, Tailwind Oxide y Lightning CSS: no trasladar binarios Windows ni omitir todas las dependencias opcionales. `cloudflared` tiene script de instalación y no es necesario para publicar un laboratorio aislado; mantener scripts deshabilitados inicialmente y no lanzar túneles. Cualquier script indispensable debe revisarse y autorizarse individualmente.

`vite.config.js` configura Instrument Sans mediante Bunny Fonts. Preparar previamente el recurso/cache autorizado y comprobar que el build pueda completarse sin red; si falta, bloquear ese paso. No reconectar la VM durante una prueba para descargar fuentes. Los scripts disponibles son `vite build` y `vite`; no existe en `package.json` un contrato general de pruebas frontend que pueda suponerse equivalente a las pruebas Node específicas existentes.

## 4. Inventario de copia segura

Preparar posteriormente una **lista positiva por archivo**, revisada por el propietario y asociada al commit elegido, con SHA-256 y clasificación. No ejecutar ahora exportación ni copia. `git archive HEAD` de todo el repositorio no constituye una selección segura: existen documentos empresariales versionados.

| Candidato | Condición de inclusión |
| --- | --- |
| `app/`, `config/`, `bootstrap/app.php`, proveedores y `routes/*.php` vigentes | Código revisado sin valores secretos embebidos; excluir caches, duplicados y `.bak`. |
| `resources/`, entradas públicas y assets fuente | Revisar archivos; reconstruir assets en Debian. No copiar uploads ni enlaces al host. |
| `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, configuración Vite, `artisan` | Preservar hashes; reinstalar dependencias sin scripts inicialmente. `artisan` se copia como código, no se ejecuta automáticamente. |
| Migraciones | Referencia estática revisada, separada del conjunto DDL autorizado. Su inclusión no autoriza su ejecución. |
| Tests y soportes sintéticos seleccionados | Revisar cada fixture, bootstrap, worker y destino. No copiar como ejecutable aprobado todo `tests/Support`. |
| Documentos técnicos necesarios | LAB-00, contratos Hxx pertinentes y procedimientos expresamente revisados sin evidencia sensible. |
| Plantillas de directorios vacíos | Crear estructura Linux nueva; no trasladar sus contenidos del anfitrión. |

Reinstalar `vendor` y `node_modules` dentro de Debian; no actualizar locks. Crear claves y credenciales exclusivamente nuevas dentro de la VM cuando exista autorización. No copiar `.env.example` ciegamente como configuración operativa: redactar un contrato de configuración nuevo a partir de claves permitidas, sin defaults ambiguos de destino.

## 5. Exclusiones obligatorias

- `.env`, `.env.testing` y cualquier archivo de entorno existente, credenciales Composer/npm/SSH, tokens, certificados privados y claves empresariales. Revisar también ejemplos antes de incluirlos como documentación.
- Dumps SQL, backups, archivos comprimidos de origen empresarial, datadirs, discos de bases, `database.sqlite`, capturas y artefactos con registros históricos.
- Contenido real de `storage/`, logs, sesiones, vistas compiladas, exportaciones, cachés y archivos privados/públicos de usuarios; también configuración compilada en `bootstrap/cache` y `public/hot`.
- Evidencia sensible AC-04/AC-05, matrices, CSV/JSON de resultados históricos, borradores sintéticos preparados que formen parte de esa evidencia y archivos de auditoría. Una extensión JSON o la palabra «sintético» no acredita autorización de copia.
- Los libros empresariales versionados `docs/2026 BASE DE DATOS GENERAL - ALVARO RUGAMA MAKE UP STUDIO & BEAUTY SALON.xlsm` y `docs/CONTABILIDAD ALVARO RUGAMA.xlsx`; no se abrió su contenido.
- `vendor`, `node_modules`, `public/build` heredado, perfiles locales de navegadores, `.git` y su historial, herramientas personales `.agents`/`.codex`/`.opencode`, archivos `.bak` y launchers Windows con destinos o rutas históricos no portados.
- Seeders de usuarios/demo/proveedores y cualquier fixture con personas, correos o contraseñas predefinidos sin revisión. No ejecutar `DatabaseSeeder`.

Ni el seguimiento por Git ni una lista de extensiones negativas sustituyen la revisión de contenido de la lista positiva. No copiar nada desde las tres bases protegidas, incluso para completar catálogos faltantes.

## 6. Diseño de red VirtualBox

**Fase de adquisición:** un adaptador NAT temporal, sin redirecciones de puertos, únicamente para paquetes y dependencias revisados. Sin ejecutar ERP, hooks de Composer, pruebas, workers ni código de build del proyecto. Sin carpetas compartidas, portapapeles, arrastrar/soltar, USB de red, VPN o credenciales del anfitrión.

**Fase de ejecución:** apagar la VM y deshabilitar **todos los adaptadores de red**, incluidos los que no aparecen en la pantalla principal. Arrancar y trabajar mediante consola VirtualBox. No usar bridge, host-only, NAT Network ni NAT durante pruebas. El tráfico al MySQL de ensayo se realiza por loopback dentro del invitado.

NAT no cumple el aislamiento solicitado: permite tráfico hacia el anfitrión; host-only también lo comunica. VirtualBox admite hasta ocho adaptadores y el acceso al loopback del host desde NAT puede usar `10.0.2.2`. Estos comportamientos se describen en la [documentación oficial de redes VirtualBox](https://docs.oracle.com/en/virtualization/virtualbox/7.1/user/networkingdetails.html).

Defensa adicional propuesta dentro de Debian: reglas nftables IPv4/IPv6 que permitan loopback y rechacen el resto, aplicadas por el administrador del invitado. El runner no tendrá sudo ni capacidades de administración de red. No se requieren WFP ni cambios al firewall compartido de Windows.

No ofrecer SSH, HTTP ni MySQL a Windows. Si hacen falta pruebas visuales, usar navegador dentro del invitado. Cualquier transferencia posterior será un artefacto revisado, preferentemente medio de solo lectura que se desconecta antes de ejecutar; nunca un montaje persistente del proyecto del anfitrión.

## 7. Reglas de aislamiento y verificación

Los siguientes son requisitos futuros verificables; **no se han aplicado ni probado en LAB-00**.

Los defaults del código son sesión, cache y cola en `database`, correo en `log`, y conexión SQL por defecto `sqlite` si falta `DB_CONNECTION`. No heredarlos implícitamente: además de escrituras adicionales pueden generar logs o destinos distintos de los previstos. `config/queue.php` configura conexiones con `after_commit=false`; revisar jobs concretos y su relación con la transacción antes de declarar atomicidad de sus efectos.

1. Conservar evidencia de configuración VirtualBox: todos los NIC deshabilitados, cero forwards y recursos compartidos ausentes. En Debian: solo loopback operativo, sin rutas externas IPv4/IPv6, listeners locales y reglas de bloqueo verificadas. Abortar si aparece otro adaptador o ruta.
2. Después de comprobar físicamente esa desconexión, realizar pruebas TCP negativas sin SQL ni credenciales a `10.0.2.2` y direcciones de anfitrión previamente identificadas, puertos 3306/3307 y otros destinos externos. Deben fallar localmente por ausencia de ruta/bloqueo. Un timeout aislado no acredita separación. No son intentos SQL al servidor histórico y no se harán mientras exista conectividad al host.
3. Verificación positiva únicamente contra el MySQL recién creado en Debian: identidad de esquema/usuario, versión, puerto, UUID, datadir, InnoDB, grants, modo estricto y colación. Comparar con un manifiesto de provisión independiente, no solamente con valores declarados por el runner. Rechazar cualquier discrepancia antes de DML.
4. Identidades propuestas nuevas: esquema `salon_lab_core`, usuario `salon_lab_runner`; candidatos separados `salon_lab_h03`, `salon_lab_shared` y `salon_lab_recovery` para fases con DDL distinto. Cada ejecución fija **un esquema** autorizado. No crear esquemas llamados `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`, tampoco dentro de la VM.
5. `127.0.0.1:3306` del invitado puede ser el endpoint local; su coincidencia numérica con Windows no sustituye la prueba de aislamiento. Sin `DB_URL`, socket implícito, réplicas read/write, conexiones alternativas o fallback SQLite. Denegar creación de PDO fuera del endpoint y esquema autorizados, incluidos workers y llamadas PDO directas.
6. Una conexión Laravel de negocio y, solo para casos aprobados, conexiones PDO independientes al **mismo** destino para concurrencia/observación. Validar identidad en cada proceso/conexión. Eliminar credenciales administrativas del entorno del runner; runtime sin DDL, privilegios globales, FILE o gestión de cuentas. No poner contraseñas en argumentos, logs o informes.
7. Mantener `SALON_TEST_DB_RESET_ALLOWED=0`. `APP_ENV=testing`, flags y dobles no acreditan aislamiento del sistema operativo. No relajar guardas existentes para «hacer funcionar» el laboratorio.
8. Sesión/cache array o directorios locales de ensayo, correo array y ausencia de SMTP externo. `QUEUE_CONNECTION=sync` ejecuta jobs en el proceso: revisar sus efectos; no iniciar scheduler/listeners. Las notificaciones internas escriben en `notifications`; desactivar correo no elimina ese efecto SQL.
9. Archivos, logs, sesiones, cachés y temporales exclusivos del invitado/run. No reconectar NAT con pruebas activas. Si falta una dependencia, detener y volver a una fase de adquisición separada antes de repetir el preflight completo.

Las credenciales de provisión, DDL, cuentas y reglas del invitado requieren autorización posterior. Conservar el entorno y resultados después de un fallo; no destruir automáticamente la VM o sus esquemas.

## 8. Estrategia de datos sintéticos y esquema

Preparar fixtures revisables con identificador de run, importes deterministas, nombres ficticios, referencias únicas y contenido versionado autorizado. No importar filas de las bases históricas. El catálogo contable mínimo debe derivarse de contratos técnicos existentes y revisados, sin atribuir aprobación empresarial AC-05.

| Dominio | Datos mínimos a preparar |
| --- | --- |
| Acceso/agenda | Usuarios y roles ficticios, empleados/estilistas sintéticos, clientes y citas ajenas de control. |
| Inventario | Producto, insumos unitarios/fraccionables según fase, servicio, variantes válidas/ajenas, receta, lotes y costo de origen documentado. |
| Ventas/fondos | Caja de ensayo, cliente contado/crédito, monedas NIO/USD, tasas y saldos sintéticos; pagos/vuelto según contrato. |
| Compras/CxP | Proveedor ficticio, factura y obligación de origen, estados pagables/anulados y abonos identificables. |
| Nómina | Estructuras y conceptos autorizados, salario/horas, comisiones congeladas, propinas en custodia, adelantos/cuotas y períodos. |
| Contabilidad | Cuentas técnicas existentes pertinentes, período abierto, referencias de asientos; sin nuevas clasificaciones para bonos o decisiones AC-05. |

Distinguir saldo sintético preparado y evento comercial real: un ingreso inicial no se convierte en compra para facilitar el fixture. Las políticas de apertura H01-B aún pendientes deben respetarse. Revisar los fixtures actuales antes de reutilizarlos; sus seeders o guards pueden depender de esquemas históricos.

La provisión DDL y la carga sintética necesitan aprobación explícita. Preferir bases independientes por perfil de esquema y fixtures acotados por escenario, no vaciado global entre casos. Un rollback de filas puede consumir AUTO_INCREMENT: registrar saltos por separado; nunca ajustar contadores para ocultarlos. Snapshots de VM sintética sirven para reproducibilidad, no demuestran rollback transaccional del caso de uso.

## 9. Matriz de pruebas integradas por etapas

**Todas pendientes; ninguna ejecutada en LAB-00.** «DDL» significa únicamente DDL revisado en el laboratorio futuro autorizado. No autoriza migraciones históricas indiscriminadas.

| Orden | Área y verificaciones | Requisitos / límites |
| --- | --- | --- |
| 0 | Pruebas puras PHP y Node seleccionadas: validadores, decimales, permutaciones y puertas cerradas | Bootstrap puro sin PDO; rutas explícitas, no suite general. No demuestra locks ni rollback InnoDB. |
| 1 | H01: alta sin stock, rechazo de escritor directo, apertura según contrato, compra/merma, referencia, costo y libro | DDL base y fixtures sintéticos; respetar bloqueos de valoración H01-B. No reconstruir historia. |
| 2 | H05: 18 escenarios del plan V0, empezando por rechazos; producto/servicio/mixta, variante, precio, descuentos, crédito, borrador, retención/aprobación, pago mixto y fallos | Código real H05, catálogo como autoridad, fixtures SQL aprobados. Separar límite legacy de ceros de la rama H03. No reabrir infraestructura Windows H05-V1. |
| 3 | H07: cobertura, duplicados/solapamientos, empleados distintos, anulación/reproceso y cierre/reapertura de fuentes | DDL nómina y fixtures de empleado/período. Concurrencia real reservada a etapa 9. |
| 4 | H08: conceptos conocidos, desconocidos rechazados, conciliación devengado/deducciones/neto y asiento, reversión original | Cuentas existentes verificables. Clasificación de conceptos sin tratamiento sigue bloqueada; no inventarla. |
| 5 | H09: parcial/total, exceso, estados, fallos intermedios, reenvío y compatibilidad de desembolso/asiento | Fixtures CxP/compra/pagos y mismas reglas de divisas. Serialización real en etapa 9. |
| 6 | H11: permutaciones del orden visual, disponible, cuotas parciales/pagadas/futuras y reversión | Conservar tasas/fórmulas. Recuperación de vencidas antiguas sigue bloqueada por ausencia de política autorizada; no declararla corregida. |
| 7a | H06-P1: contratos puros y rechazo con puerta cerrada; DDL candidato revisado por separado | Migración preparada, no aplicada. No emitir prestación compartida todavía; requiere etapa 8 antes de 7b. |
| 8 | H03/H04: fotografía completa, estándar/real/cero, composición/lotes, costo, correspondencia ledger/asiento y reversión desde originales | DDL y adaptación de identidad H03 autorizados, habilitación solo del perfil sintético. Sin activar esa rama en ERP ni reinterpretar documentos legacy. |
| 7b | H06-P1: uno/dos/tres participantes, una línea/receta, N comisiones brutas, mixta, variantes, cantidad, crédito, edición, retención, reenvío y anulación | Solo tras H03/H04 y autorización de la puerta de laboratorio. Conservar H16 legacy, porcentajes congelados y descuento fuera de base bruta. |
| 9 | Concurrencia/rollback: H01, H05, H07, H09 y H06; doble pago/empleado/cita, anulación concurrente y fallos tras inventario/pagos/comisiones/asiento | Dos procesos y conexiones InnoDB reales, barreras y observador independiente. Acreditar punto alcanzado, transacción final cero y filas/efectos, no solo mocks de locks. |
| 10 | Recuperación sintética separada | Otro perfil/esquema, procedimiento y autorización propios; R01 HTTP continúa cerrado. No invocar ejecutor histórico ni restaurar dumps empresariales. |

Para rollback, capturar efectos observables dentro de la transacción, lanzar excepción centinela y consultar después desde otra conexión; verificar ausencia de huérfanos en venta, detalles, pagos, stock, consumos, comisiones y asientos, y conservación de documentos ajenos. Para concurrencia, comprobar espera/rechazo efectivo y resultados de ambos contendientes, no solamente presencia de `lockForUpdate` en código. No envolver automáticamente cada escenario en una transacción exterior de PHPUnit: impediría comprobar commits y visibilidad reales.

Inventario de `RefreshDatabase` encontrado en `tests/Feature`: `AccesoFinanzasContadorTest`, `AdminClientesServiciosTest`, `AgendaNavigationTest`, `ApiAgendaSecurityTest`, `AppointmentAvailabilityTest`, `AppointmentServicesTest`, `BancosMesaCambioTest`, `CadenaSuministroApTest`, `CatalogoCuentasTest`, `ContabilidadVistasTest`, `DashboardGerencialTest`, `NominaCorridaTest`, `VentaCicloVidaTest`, `VentaPagosMixtosTest` e `IsolationReadOnlyTest`. Este último es una prueba centinela contra la ejecución indebida del trait, no una autorización de reset. No ejecutarlos automáticamente. Otros tests con `DatabaseTransactions` o DDL también escriben: carecer de `RefreshDatabase` no los hace puros.

## 10. Dependencias H03 / H06 y bootstrap

### Bootstrap histórico

`phpunit.xml`, `tests/bootstrap.php`, `tests/TestCase.php` y `TestDatabaseSafety` fijan una identidad histórica (`salon_erp_test` / `salon_erp_tester`, puerto 3306), exigen el archivo local de contraseña y validan la base antes de traits. No permiten trasladar la ejecución cambiando solamente variables de entorno. No copiar ese archivo ni reproducir esos nombres dentro de la VM.

Se necesita, con autorización posterior, **bootstrap, clase base y launcher exclusivos de Debian**, sin cargar `.env` empresarial o `tests/bootstrap.php`, con identidad allowlist y bloqueo de conexiones alternativas. Cada test seleccionado debe portarse o declarar su compatibilidad; heredar del TestCase histórico no se vuelve seguro por pasar otro XML.

Workers y launchers contienen rutas `E:/laragon`, ejecutables Windows, validaciones de PHP 8.3.30, perfiles AC-05 y destinos históricos. `H05DisposableSafety` también fija datadir Windows, puerto 3307 y versión 8.4.3. Son contratos de referencia, no launchers Linux listos para ejecutar. No alterar sus perfiles históricos en esta fase.

### Puertas de aplicación

| Puerta actual | Condición / efecto | Acción pendiente |
| --- | --- | --- |
| H03, `CapturaConsumoService::activa()` | `testing`, flag `inventory_fractional_v2`, base y usuario históricos exactos | Adaptación explícita y autorizada para una identidad de laboratorio nueva, manteniendo producción cerrada. No imitar la base protegida ni cambiar solo APP_ENV. |
| H06, `PrestacionCompartidaService` | `testing`, `shared_services.enabled === true`, `sql_verified === true`; aplicación física exige H03 | Mantener valores por defecto cerrados. Diseñar autorización de verificación controlada dentro del laboratorio sin afirmar previamente que las pruebas SQL ya aprobaron. |
| R01-C0, `HttpRestoreGate` | Configuración false y constante de contrato no implementado false | Un flag no reactiva HTTP. Recuperación sintética exige un procedimiento posterior propio, sin levantar esta contención. |

H03/H06 no se cambian en LAB-00. La dificultad de habilitar el primer ensayo integrado H06 debe resolverse mediante un contrato de laboratorio revisado, no marcando artificialmente una certificación. Mantener lectura legacy y documentos H16 intactos.

## 11. Riesgos y bloqueos

| Bloqueo o riesgo | Resolución necesaria antes de ejecutar |
| --- | --- |
| No hay VM ni aislamiento verificado | Autorizar creación, recursos, adquisición y desconexión; obtener evidencia positiva/negativa. |
| Bootstrap/guards históricos incompatibles con identidad nueva | Autorizar adaptación focalizada para Linux, sin tocar bases ni perfiles históricos. |
| DDL heterogéneo y migraciones con DML/destrucción | Aprobar lista exacta, hash, dependencias FK y fixtures nuevos; separar esquema base y candidato H06. |
| H03/H06 cerrados y certificación SQL pendiente | Aprobar contrato de prueba prospectivo, sin habilitación operativa empresarial. |
| PHP 8.4 y parche MySQL 8.4.x difieren del baseline Windows | Fijar versiones y probar; si se exige reproducción exacta, aprobar origen y soporte adicionales. |
| PDF referencia dependencia ausente del lock | Delimitar escenarios PDF y decidir corrección aparte; no instalar un paquete por suposición. |
| Build depende de fuentes y paquete con install script | Preparar adquisición revisada; bloquear acceso externo y túneles en ejecución. |
| Copia versionada puede contener información empresarial | Lista positiva revisada; exclusión expresa de libros, evidencias, fixtures y perfiles sensibles. |
| AC-05, conceptos sin clasificación, cuotas atrasadas y políticas de apertura pendientes | Conservar bloqueos económicos. Los fixtures no constituyen aprobación contable/laboral. |
| Recuperación DDL no es una transacción de negocio reversible | Procedimiento sintético específico, comprobación posterior y autorización separada; no prometer atomicidad de un dump MySQL. |

No se ha demostrado compatibilidad física de índices/FK, ausencia de deadlocks, atomicidad InnoDB, funcionamiento en Linux ni instalación de las herramientas. Esas son conclusiones de fases futuras, no de la inspección estática.

## 12. Pasos de instalación propuestos

**Procedimiento futuro, no ejecutado.** Cada bloque depende de autorización de la fase correspondiente; no es un script para ejecutar en Windows ni una autorización de DDL/DML.

1. Aprobar versiones exactas, VM, esquema, identidades, DDL y política de fixtures. Revisar lista positiva de exportación y hashes. Crear Debian mínima desde imagen oficial verificada; credenciales nuevas sin privilegios de host.
2. Durante adquisición NAT, instalar paquetes base/PHP, Composer, Node y Oracle MySQL desde orígenes oficiales verificados. No iniciar ERP ni importar tablas. Comprobar herramientas sin cargar la aplicación:

   ```sh
   # Solo dentro del invitado futuro, tras autorización de instalación.
   php --version
   php -m
   composer --version
   node --version
   npm --version
   mysqld --version
   ```

3. Transferir únicamente el artefacto revisado, reinstalar dependencias sin hooks/plugins y preparar recursos de frontend para uso offline. No usar `composer update` o `npm install` para modificar locks:

   ```sh
   # Propuestos; no ejecutados en LAB-00. No arrancan Artisan deliberadamente.
   composer install --no-scripts --no-plugins --prefer-dist --no-interaction
   npm ci --ignore-scripts
   ```

   Revisar scripts omitidos, extensiones efectivas y cualquier plugin necesario antes de autorizarlos. No iniciar `composer setup`, `composer dev`, `composer test` ni hooks globales. La adquisición debe terminar sin pruebas ni credenciales de negocio.

4. Apagar VM, retirar todos los NIC y medios compartidos; arrancar por consola. Aplicar bloqueo de red dentro del invitado y guardar evidencia. Ejemplos de inspección futura:

   ```sh
   # Dentro de Debian, sin consultas SQL.
   ip -br address
   ip -4 route
   ip -6 route
   ss -lntup
   # Requiere administrador del invitado para inspeccionar reglas.
   nft list ruleset
   ```

   Desde Windows, únicamente inspección de la VM futura: `VBoxManage showvminfo "Salon-Lab-Debian" --machinereadable`. Verificar todos los adaptadores y recursos, sin cambiar Laragon/firewall. Pruebas negativas TCP solo después del preflight offline descrito en §7.

5. Con autorización SQL independiente, provisionar MySQL local: esquema(s) vacío(s) nuevos, admin exclusivo de provisión, runtime restringido y DDL aprobado. Registrar UUID/datadir/versiones/huellas/grants; sacar admin del entorno del runner. No importar backups ni ejecutar migraciones/seeders históricos.
6. Preparar bootstrap Linux y configuración exclusiva autorizados; crear APP_KEY y contraseñas nuevas fuera de informes, comprobar ausencia de URLs/credenciales/archivos de Windows y validar identidad local antes de cualquier escritura. Reproducir condiciones de sesión/cache/mail/colas/archivos sin efectos externos. Revisar package discovery y demás acciones Artisan por separado, ya offline.
7. Cargar fixtures sintéticos aprobados; ejecutar etapas de §9 con selección explícita, manifestando esquema, versión y gates de cada run. Build y pruebas frontend solamente offline tras revisar sus entradas. No invocar suites generales ni launchers históricos.
8. Conservar resultados, hashes, registros de bloqueos/fallos y límites; exportar únicamente evidencia sintética revisada. No activar H03/H06 en ERP, no restaurar por HTTP y no destruir automáticamente recursos. La limpieza/destrucción y cualquier despliegue requieren otra autorización.

**Cierre LAB-00:** manifiesto preparado. Quedan pendientes la autorización y creación del laboratorio, el bootstrap independiente, el DDL y los fixtures revisados, la adaptación controlada de identidades H03/H06 y todas las pruebas integradas. Las tres bases existentes y su evidencia no fueron consultadas ni modificadas.
