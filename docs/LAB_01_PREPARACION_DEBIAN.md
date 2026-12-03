# LAB-01 — Preparación segura y verificable de Debian

Fecha: 23 de noviembre de 2026. **Preparación documental; no se creó ni configuró la VM.**

Referencias: [LAB-00](LAB_00_COMPATIBILIDAD_DEBIAN.md), [H06-P1](H06_P1_IMPLEMENTACION_AISLADA.md), [H01-R](H01_R_TRAZABILIDAD_INVENTARIO.md), [R01-C0](R01_C0_CONTENCION_RESTAURACIONES.md), `docs/PRUEBAS_SEGURAS.md` y `AGENTS.md`. Las autorizaciones históricas descritas en estos últimos no habilitan ejecuciones nuevas.

**Resultado:** se entregan una lista positiva con hashes, el inventario individual de las 83 migraciones y un procedimiento manual con puntos de detención. La copia candidata es deliberadamente parcial por privacidad. Todavía no es una distribución lista para iniciar todos los formularios ni un laboratorio certificado.

En LAB-01 solo se leyeron código/documentación y metadatos de archivos; se generaron estos artefactos y se comprobó la lista mediante lectura/hash. No se inició Laravel, PHP del proyecto, PDO, VirtualBox, MySQL, un build o una suite. No se leyeron `.env`, credenciales privadas, libros empresariales ni dumps. No se ejecutaron instalaciones, SQL, migraciones, seeders, respaldos, restauraciones o cambios de Windows/Laragon. LAB-00 ya estaba sin seguimiento al comenzar y se conservó intacto.

## 1. Plataforma exacta y diferencias con Windows

| Componente objetivo | Contrato confirmado / decisión |
| --- | --- |
| Debian | **13, trixie, amd64**, instalación mínima. Elegir revisión estable oficial disponible al aprovisionar y registrar nombre de ISO, hash y firma. No usar una etiqueta móvil como identidad suficiente. |
| PHP | **8.4 CLI**, paquetes Debian. El proyecto exige `^8.3`; el lock examinado admite 8.4. Difiere de PHP 8.3.30 Windows: la compatibilidad funcional requiere regresión. |
| Composer | **2.x**, preferentemente paquete Debian 13 firmado. El lock tiene plugin API 2.9.0 como metadato; los requisitos de runtime API son `^2.2`, no una exigencia automática de Composer 2.9. |
| Laravel / PHPUnit | **13.23.0 / 12.5.33**, según `composer.lock`; no actualizar dependencias. |
| MySQL | **Oracle Community Server 8.4 LTS**, parche y paquete Debian 13 concretos fijados antes de instalar. No MariaDB, SQLite, 9.x ni MySQL de Windows. |
| Node / npm | **Node 24 LTS linux-x64** oficial y npm suministrado con esa distribución; fijar parche y hashes. Vite 8.1.5 y plugin Laravel 3.1.3 exigen `^20.19.0 || >=22.12.0`. |
| Frontend | Lock v3: Tailwind 4.3.3, Alpine 3.15.12, Chart.js 4.4.1; reinstalar bindings nativos Linux. |
| VirtualBox | Versión realmente instalada en el anfitrión, a registrar; no se inspeccionó ni se presupone disponible. La guía de red consultada corresponde a 7.1; comprobar campos/opciones de la versión efectiva. |

Las versiones exactas de parches de sistema quedan **pendientes de selección al aprovisionar**. No se han inventado números de paquetes para convertir esta preparación en una instalación supuestamente reproducida. El acta de adquisición debe fijar versión/origen/SHA-256 o SHA-512, firmas y fecha para que la repetición posterior use los mismos artefactos.

Linux distingue mayúsculas en rutas/clases; comprobar PSR-4 y nombres de archivos tras transferir. No reutilizar ejecutables, rutas `E:/laragon`, `vendor`, `node_modules`, caches o launchers del anfitrión. Conservar zona de aplicación `America/Managua`, moneda base y reglas monetarias existentes. Ninguna recomendación de plataforma cambia fórmulas salariales, políticas AC-05 o valoración.

## 2. Lista positiva de transferencia

Artefacto: [lab01/transfer-manifest.json](lab01/transfer-manifest.json), contrato `LAB-01-transfer-v1`.

- **423 rutas**, **3.535.239 bytes** de contenido candidato, identificadas individualmente por ruta, finalidad, motivo, tamaño, SHA-256 y procedencia versionada/documental explícita.
- Contiene código de aplicación/configuración, fuentes de interfaz, entradas Laravel, ambos locks, 82 migraciones como referencia, contratos técnicos seleccionados, pruebas aisladas candidatas y referencias de tests SQL que necesitan portabilidad.
- **Ningún glob de este informe autoriza copiar otros archivos.** La autorización de transferencia futura se basa en las rutas exactas del JSON y una revisión final del propietario.
- `composer.lock` incluye correos públicos de autores de paquetes. Se clasificaron como metadatos upstream necesarios para conservar el lock, no como identidades empresariales; se mantiene el archivo completo y sin cambios.
- No se incluye un bootstrap empresarial ejecutable, XML histórico de PHPUnit, seeders, factories o fixtures SQL existentes. Las referencias SQL no son pruebas listas para lanzar.
- Los artefactos LAB-01 de control y este informe se entregan aparte con sus propias huellas; el manifiesto no se incluye a sí mismo. El verificador sí está enumerado. No hay ciclo de hashes.

El verificador [lab01/verify-transfer.mjs](lab01/verify-transfer.mjs) solo abre las rutas enumeradas: compara hash/tamaño, rechaza rutas inseguras, colisiones de mayúsculas, enlaces simbólicos/junctions y archivos con múltiples enlaces físicos. Exige el hash del manifiesto obtenido por un canal revisado, no uno recibido ciegamente junto a la copia. No importa PHP, no inicia procesos del ERP, no abre red ni SQL y no copia o elimina archivos.

Ejemplo **futuro** desde la raíz de una copia candidata, como usuario no privilegiado:

```sh
node docs/lab01/verify-transfer.mjs . /ruta/revisada/transfer-manifest.json HASH_SHA256_REVISADO
```

El marcador de hash produce rechazo hasta sustituirlo por el valor revisado de 64 hexadecimales. Resultado esperado: `manifest_integrity=ok`, 423 rutas y salida 0. Cualquier excepción obliga a detenerse. La comprobación no certifica privacidad ni ausencia de archivos extra: antes de importar, el propietario debe cotejar la **lista completa del medio de transferencia** contra la lista positiva y los artefactos documentales de control autorizados. No verificar un ZIP general y luego extraerlo íntegro.

Se ejecutó únicamente esta comprobación de lectura sobre el origen, con su hash calculado localmente: **423 archivos coincidentes, salida 0**. Esto no es una prueba Laravel ni una transferencia realizada. Cambiar cualquier archivo incluido invalida el manifiesto y exige nueva revisión; no actualizar hashes automáticamente ante una discrepancia de una copia.

Verificaciones adicionales de artefactos: el mismo helper rechazó un hash de manifiesto incorrecto con salida 1, antes de abrir las rutas enumeradas; `node --check` aprobó su sintaxis. Se contrastaron las 83 huellas de migraciones con sus archivos, los totales del JSON y las 14 secciones del informe. No se ejecutaron tests PHP/Node del ERP, fixtures ni escenarios de integración.

## 3. Exclusiones y controles de privacidad

Excluir `.env*`, tokens, claves privadas, credenciales de gestores de paquetes, `.git`, herramientas personales, libros XLSX/XLSM, archivos contables empresariales, dumps, backups, datadirs, SQLite, evidencia sensible AC-04/AC-05, sesiones/logs, uploads, caches compiladas, `public/hot`, `public/build`, `vendor` y `node_modules` de Windows. No copiar ninguna fila de las tres bases existentes. Un archivo versionado también puede ser sensible.

El JSON registra exclusiones concretas, sin reproducir sus literales:

| Archivo/grupo pendiente | Motivo y consecuencia |
| --- | --- |
| `ConfigureOwner.php`, migración RBAC `2026_10_26_000001...`, vistas de login, portal y empleados | Identificadores empresariales/no reservados; no se trasladan hasta revisión o redacción autorizada. |
| `EmpleadoController.php` | Literal potencial de credencial no clasificado; no se afirma que sea un secreto vigente. Su exclusión bloquea validación HTTP completa de empleados. |
| `HttpRestoreContainmentTest.php` | Literal de credencial pendiente de confirmar como sintético; no hace falta trasladarlo para mantener la puerta R01 cerrada. |
| `AGENTS.md`, `PRUEBAS_SEGURAS.md` | Instrucciones con identidades y evidencia/procedimientos históricos; se consultaron en origen. Si se necesitan en el invitado, aprobar un extracto redactado nuevo. |
| `CadenaSuministroApTest`, `NominaCorridaTest`, `VentaCicloVidaTest`, `VentaPagosMixtosTest` | Identificadores de correo no clasificados por esta selección conservadora; quedan fuera. Sus contratos se describen mediante los documentos incluidos. |
| Resto de seeders/fixtures/launchers no enumerados | Revisión de contenido y destinos pendiente. No se aprueban por su nombre o por afirmar que son sintéticos. |

No se alteró ningún archivo para hacerlo transferible. El filtro estático es auxiliar, no un detector infalible de secretos: ante contenido dudoso excluir y revisar, nunca copiar para averiguarlo después. La distribución candidata permite preparar dependencias y estudiar casos aislados, **no validar todavía el acceso web completo ni ejecutar la nómina SQL histórica**. La copia operativa requerirá resolver estas exclusiones por autorización posterior; no sustituirlas con archivos del host fuera del manifiesto.

## 4. Guía de creación VirtualBox

Pasos manuales futuros del propietario, sin ejecutar en LAB-01:

1. Verificar VirtualBox, virtualización del CPU y recursos libres. No habilitar características o modificar políticas de Windows automáticamente. Elegir VM nueva `Salon-Lab-Debian`, 4 vCPU, 8 GiB RAM y disco dinámico de 80 GiB si el anfitrión lo permite; mínimo orientativo 2 vCPU/4 GiB/60 GiB. No adjuntar discos existentes.
2. Descargar ISO Debian 13 amd64 desde [Debian Installer](https://www.debian.org/releases/trixie/debian-installer/), seleccionando la revisión real. Verificar hash y firma de los ficheros de sumas conforme a la [guía de autenticidad Debian](https://www.debian.org/CD/verify). No fijar aquí huellas GPG caducables o no verificadas.
3. Instalación mínima, hostname exclusivo `salon-lab-debian`, sin carpetas compartidas, portapapeles, arrastrar/soltar, USB de red ni SSH/servidor web expuesto. No instalar Guest Additions para compartir el proyecto.
4. Administrador **del invitado** `labadmin`, credenciales nuevas; runner distinto `labrunner`, sin sudo ni capacidades administrativas. No reutilizar usuarios/contraseñas del ERP ni del host.
5. Solo durante adquisición: NIC 1 NAT temporal, sin redirecciones; otros NIC deshabilitados. No usar bridge, host-only, NAT Network o túneles. No ejecutar Laravel, pruebas, build o hooks en esta etapa.
6. Snapshot S0 tras Debian mínima, sin datos de empresa. S1 después de adquirir herramientas/dependencias y registrar firmas/hashes. Apagar antes de retirar todos los adaptadores, medios compartidos y canales host/invitado.
7. Comprobar los **ocho** slots de red de VirtualBox: cuatro se muestran en la pantalla principal y los demás requieren inspección adicional. NAT permite llegar al host y no sirve como aislamiento de pruebas; véase [VirtualBox: redes](https://docs.oracle.com/en/virtualization/virtualbox/7.1/user/networkingdetails.html).
8. S2 solo después de acreditar aislamiento offline y configuración local, antes de cualquier fixture SQL. Snapshots siguientes únicamente con contenido sintético revisado. No capturar ni restaurar estados de bases del host.

Un snapshot facilita repetir un entorno, pero no prueba rollback InnoDB. No se propone destrucción automática ni reutilización de una VM ya ocupada.

## 5. Comandos de instalación y verificación

**Todos los comandos de esta sección son propuestas no ejecutadas.** Únicamente dentro del invitado nuevo y después de autorización de construcción. Ejecutar bloques por separado; ante error no continuar. No pegarlos en PowerShell ni sobre un Debian existente con datos.

Los nombres con `PENDIENTE` son puntos de detención, no valores predeterminados válidos. Los comandos administrativos son para `labadmin` mediante sudo del invitado; el runner nunca recibe esos permisos. La instalación de MySQL inicializa internamente su datadir y tablas de sistema: **requiere autorización adicional de esa inicialización**, aunque no cree aún el esquema de ensayo del ERP.

### A. Base del sistema — administrador del invitado

Precondición: VM nueva, ISO autenticada, NAT de adquisición, repositorios Debian oficiales firmados de trixie, sin archivos del ERP ejecutándose. Consultar primero:

```sh
cat /etc/os-release
dpkg --print-architecture
apt-cache policy
```

Esperado: Debian 13/trixie, amd64 y orígenes aprobados. Un sistema distinto, repositorios extraños o firma inválida obliga a detenerse. Posteriormente:

```sh
sudo apt-get update
sudo apt-get -s upgrade
# Revisar la simulación antes de aplicar.
sudo apt-get upgrade
sudo apt-get -s install ca-certificates curl gnupg unzip zip xz-utils git tzdata locales
sudo apt-get install --no-install-recommends ca-certificates curl gnupg unzip zip xz-utils git tzdata locales
```

`update` cambia índices; `upgrade/install` modifican paquetes y pueden reiniciar servicios/requerir reboot. No usar aceptación automática, `--allow-unauthenticated`, repositorios `trusted=yes` o comandos de borrado. Si hay paquetes ausentes, resolver el origen o dejar el paso pendiente, sin sustituir distribución.

### B. PHP y extensiones — administrador del invitado

Debian acredita [php8.4-cli](https://packages.debian.org/trixie/php8.4-cli) y [BCMath](https://packages.debian.org/trixie/php8.4-bcmath). Comprobar candidatos de todos los módulos en el APT efectivo antes de instalar; un nombre listado aquí no acredita su disponibilidad futura en cualquier mirror.

```sh
apt-cache policy php8.4-cli php8.4-common php8.4-mysql php8.4-bcmath php8.4-mbstring php8.4-xml php8.4-gd php8.4-zip php8.4-curl php8.4-opcache
sudo apt-get -s install php8.4-cli php8.4-common php8.4-mysql php8.4-bcmath php8.4-mbstring php8.4-xml php8.4-gd php8.4-zip php8.4-curl php8.4-opcache
sudo apt-get install --no-install-recommends php8.4-cli php8.4-common php8.4-mysql php8.4-bcmath php8.4-mbstring php8.4-xml php8.4-gd php8.4-zip php8.4-curl php8.4-opcache
```

Verificación de solo herramientas, sin Artisan:

```sh
php --version
php --ini
php -m
```

Debe usarse PHP 8.4 CLI. Verificar PDO/pdo_mysql, BCMath, ctype, filter, hash, mbstring, OpenSSL, session, tokenizer, JSON, fileinfo, DOM, GD, iconv, libxml, SimpleXML, XML/XMLReader/XMLWriter, ZIP, zlib, PCRE y Phar, incluidos módulos integrados. BCMath es dependencia del código decimal aunque no aparezca como requisito raíz. `intl` es opcional para el alcance revisado; FPM/Apache/Nginx no son necesarios para el kernel en proceso. No cambiar `update-alternatives` para ocultar un CLI diferente: detenerse y fijar el ejecutable correcto.

### C. Composer — administrador del invitado / operador de adquisición

Preferencia mínima: paquete [Composer de Debian trixie](https://packages.debian.org/trixie/composer), sin script descargado ejecutado como root:

```sh
apt-cache policy composer
sudo apt-get -s install composer
sudo apt-get install --no-install-recommends composer
composer --version
```

Aceptar solo Composer 2 y origen Debian firmado. Registrar versión exacta. El lock no contiene paquetes `composer-plugin`; no instalar plugins globales. La lista `allow-plugins` del proyecto no demuestra que haya plugins requeridos.

Si el candidato Debian no satisface la comprobación de plataforma, **detenerse**: elegir una distribución Composer oficial autenticada en otra revisión del procedimiento. El método upstream exige verificar checksum vigente del instalador; no copiar un hash viejo de esta guía ni ejecutar `curl | php`. Referencia: [instalación verificable de Composer](https://getcomposer.org/doc/faqs/how-to-install-composer-programmatically.md).

### D. Node 24 y npm — adquisición no privilegiada, instalación administrativa

Seleccionar versión **v24.x.y** concreta desde el [archivo oficial de Node 24](https://nodejs.org/dist/latest-v24.x/). Usar la URL de versión fija, no `latest` durante una repetición. Preparar un keyring público revisado conforme a [las claves oficiales de releases](https://github.com/nodejs/release-keys), contrastando firmante/huella por fuentes oficiales; no confiar solo en una clave descargada junto al binario.

Dentro de directorio de adquisición vacío, como `labadmin` sin sudo para descargar:

```sh
LAB_NODE_VERSION='PENDIENTE_VERSION_24_APROBADA'
[[ "$LAB_NODE_VERSION" =~ ^v24\.[0-9]+\.[0-9]+$ ]] || exit 1
LAB_NODE_ARCHIVE="node-${LAB_NODE_VERSION}-linux-x64.tar.xz"
LAB_NODE_BASE="https://nodejs.org/dist/${LAB_NODE_VERSION}"
test ! -e "$LAB_NODE_ARCHIVE" || exit 1
curl --fail --show-error --location --proto '=https' --tlsv1.2 -O "$LAB_NODE_BASE/$LAB_NODE_ARCHIVE"
curl --fail --show-error --location --proto '=https' --tlsv1.2 -O "$LAB_NODE_BASE/SHASUMS256.txt"
curl --fail --show-error --location --proto '=https' --tlsv1.2 -O "$LAB_NODE_BASE/SHASUMS256.txt.sig"
test -f /srv/salon-lab/acquisition/node-release-keys.gpg || exit 1
gpgv --keyring /srv/salon-lab/acquisition/node-release-keys.gpg SHASUMS256.txt.sig SHASUMS256.txt || exit 1
sha256sum --check --ignore-missing SHASUMS256.txt || exit 1
tar -tJf "$LAB_NODE_ARCHIVE"
```

Revisar que el archivo existe, que su suma fue una de las comprobadas y que el tar solo contiene `node-${LAB_NODE_VERSION}/`, sin rutas absolutas, enlaces inesperados o `..`. Firma ausente/no verificable, versión distinta de 24, archive incompleto o miembro extraño: detenerse. La guía usa Bash para la expresión `[[...]]`.

Con aprobación del artefacto y destino nuevo, administrador del invitado:

```sh
test ! -e "/opt/node-${LAB_NODE_VERSION}" || exit 1
sudo tar --no-same-owner --no-same-permissions -xJf "$LAB_NODE_ARCHIVE" -C /opt
/opt/node-${LAB_NODE_VERSION}/bin/node --version
PATH="/opt/node-${LAB_NODE_VERSION}/bin:$PATH" npm --version
```

La extracción escribe binarios en un directorio nuevo; no sobrescribir una instalación ni crear enlaces globales por conveniencia. Fijar el PATH exacto en el futuro perfil del runner, sin reutilizar variables de sistema para otros fines. Registrar versión de npm incluida y hashes del archivo/firmas. No instalar NodeSource, nvm o otra fuente sin una decisión explícita.

### E. Oracle MySQL 8.4 — adquisición y aplicación separadas

Disponibilidad acreditada como **familia**, no como instalación realizada: el [índice oficial trixie/mysql-8.4-lts/amd64](https://repo.mysql.com/apt/debian/dists/trixie/mysql-8.4-lts/binary-amd64/Packages) publica paquetes Community 8.4 para Debian 13. Elegir parche y dependencias exactos al aprovisionar. No se presupone disponibilidad perpetua de 8.4.3.

1. Obtener manualmente el paquete de configuración del [repositorio APT oficial de MySQL](https://dev.mysql.com/downloads/repo/apt/) y sus verificaciones conforme al [manual oficial de instalación](https://dev.mysql.com/doc/refman/8.4/en/linux-installation-apt-repo.html). No se fija aquí un nombre/versionado de `.deb`, URL de clave, huella o KeyID inventado. Guardar procedencia, firma, firmante y SHA-256 aprobado; MD5 por sí solo no acredita autenticidad.
2. Si no se puede autenticar ese paquete o la clave está caducada/no acreditada, detenerse. No importar una clave arbitraria ni desactivar validación de firmas. El administrador del invitado instalará únicamente el `.deb` autenticado seleccionado:

   ```sh
   LAB_MYSQL_APT_DEB='/ruta/local/PENDIENTE_mysql-apt-config_verificado.deb'
   test -f "$LAB_MYSQL_APT_DEB" || exit 1
   dpkg-deb --info "$LAB_MYSQL_APT_DEB"
   # Después de cotejar firma y SHA-256 contra el acta aprobada:
   sudo dpkg -i "$LAB_MYSQL_APT_DEB"
   ```

   Esto **modifica repositorios del invitado**. En el diálogo seleccionar Debian 13/trixie y **MySQL 8.4 LTS**, sin aceptar sustitución por bookworm, MariaDB o Innovation. Si el paquete efectivo no ofrece esa combinación, detenerse aunque exista un índice remoto.

3. Verificar orígenes y candidato antes de adquirir. Estos pasos todavía no instalan el servidor:

   ```sh
   sudo apt-get update
   apt-cache policy mysql-community-server mysql-server mariadb-server
   apt-cache show mysql-community-server
   LAB_MYSQL_DEB_VERSION='PENDIENTE_VERSION_8_4_DEBIAN13'
   [[ "$LAB_MYSQL_DEB_VERSION" =~ ^8\.4\.[0-9]+-.*debian13 ]] || exit 1
   sudo apt-get -s install "mysql-community-server=$LAB_MYSQL_DEB_VERSION"
   sudo apt-get --download-only install "mysql-community-server=$LAB_MYSQL_DEB_VERSION"
   ```

   Revisar todos los paquetes/dependencias y sus versiones/fuentes firmadas. No usar `default-mysql-server` ni aceptar borrado/sustitución de un motor previo. Si ya existe datadir/servidor, abortar: no limpiar ni reutilizarlo.

4. **Después de apagar/desconectar NIC, verificar aislamiento y recibir autorización de inicialización del servidor**, instalar desde lo adquirido:

   ```sh
   sudo apt-get --no-download install "mysql-community-server=$LAB_MYSQL_DEB_VERSION"
   mysqld --version
   ```

   La instalación puede inicializar tablas internas, generar UUID/datadir y arrancar servicio; no es una operación de solo lectura ni se revierte mediante rollback. No crear aún cuentas de ensayo, esquema ERP o fixtures. Mantener la cuenta administrativa exclusivamente en manos del provisionador y fuera de shell/entorno del runner.

5. Configuración manual nueva dentro del invitado, revisada por el administrador, sin sobrescribir un archivo ocupado. Candidato `/etc/mysql/mysql.conf.d/99-salon-lab.cnf`:

   ```ini
   [mysqld]
   bind-address=127.0.0.1
   port=3306
   mysqlx=0
   local-infile=0
   ```

   Confirmar que el paquete carga ese directorio y acepta opciones antes de reiniciar. No mantener X Plugin en un listener externo. Tras revisión, `sudo systemctl restart mysql` y `sudo ss -lntup`: MySQL solo en loopback, sin listeners de red adicionales. Error de configuración/listener/identidad: detenerse, no cambiar de puerto o destino automáticamente. No publicar socket/puerto al host.

### F. Diagnóstico — administrador del invitado

```sh
apt-cache policy iproute2 nftables netcat-openbsd procps lsof libcap2-bin
sudo apt-get -s install iproute2 nftables netcat-openbsd procps lsof libcap2-bin
sudo apt-get install --no-install-recommends iproute2 nftables netcat-openbsd procps lsof libcap2-bin
```

Revisar candidatos; `nftables` está documentado en [Debian trixie](https://packages.debian.org/trixie/nftables). Los demás deben confirmarse en el APT efectivo. Instalar una herramienta no autoriza hacer probes al host. No instalar servicios de túnel, contenedores ni agentes de sincronización.

### G. Usuarios y directorios privados — administrador del invitado

Precondición: comprobar que usuario y raíz no existen; si existen, detenerse sin borrar ni reutilizar. No copiar homes ni credenciales Windows.

```sh
if getent passwd labrunner; then exit 1; fi
test ! -e /srv/salon-lab || exit 1
sudo adduser --disabled-password --gecos '' labrunner
sudo install -d -m 0711 -o root -g root /srv/salon-lab
sudo install -d -m 0700 -o labadmin -g labadmin /srv/salon-lab/acquisition
sudo install -d -m 0750 -o labrunner -g labrunner /srv/salon-lab/code /srv/salon-lab/runs
sudo install -d -m 0750 -o root -g labrunner /srv/salon-lab/manifests
id labrunner
```

Este paso crea cuenta y directorios del invitado, requiere aprobación futura y se coordina antes de usar las rutas de adquisición de D/E. La numeración A–H agrupa responsabilidades; **G precede a las descargas D/E**. El padre 0711 permite atravesar rutas conocidas a ambos usuarios sin enumerar su contenido; cada subdirectorio limita el acceso a su propietario/grupo. No crear la cuenta si el instalador ya creó otra con ese nombre. Su cuenta no pertenece a sudo, adm, docker, disk u otros grupos privilegiados, ni tiene ACL sobre configuración administrativa.

Después de la transferencia aprobada, crear vacíos `storage/app/private`, `storage/app/public`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/framework/views`, `storage/logs`, `bootstrap/cache` y temporales específicos bajo `runs`. Propietario runner, permisos 0700/0750; el código no necesita permisos de escritura durante las pruebas salvo salidas explícitas. Los manifiestos de provisión pertenecen al administrador y el runner solo puede leerlos. No usar 0777, enlaces al anfitrión ni contraseñas en argumentos o archivos incluidos en la transferencia.

### H. Acta final de herramientas — sin arrancar Laravel

Como operador del invitado, registrar resultados no secretos:

```sh
php --version
php -m
composer --version
node --version
npm --version
mysqld --version
dpkg-query -W php8.4-cli composer mysql-community-server
```

El PATH debe resolver los ejecutables elegidos. Cualquier ausencia, versión distinta de familia o paquete inesperado bloquea la instalación; un comando fallido no se reemplaza por una consulta empresarial. Firmas, hashes, versiones y estado de red forman parte del acta, sin claves/contraseñas.

## 6. Estrategia de adquisición y repetición offline

Durante NAT únicamente adquisición de paquetes/código permitido. Reinstalar dependencias Linux con locks y scripts deshabilitados, en home/cache nuevos del invitado; no heredar auth de Composer, npm, Git o SSH. No copiar el repositorio completo y no ejecutar PHP/JS del proyecto para averiguar dependencias.

Comandos futuros, como usuario no privilegiado y en la copia positiva ya verificada:

```sh
composer install --no-scripts --no-plugins --prefer-dist --no-interaction
npm ci --ignore-scripts
```

No usar `composer setup`, `composer test`, `composer dev`, `composer update`, `npm update` o hooks de package discovery: pueden ejecutar Artisan, migraciones, workers o suites. `cloudflared` tiene script de instalación y permanece sin ejecutar; no lanzar túneles. Los módulos nativos opcionales de Linux deben conservarse: no omitirlos indiscriminadamente.

Guardar en el invitado paquetes `.deb` autenticados, artefactos Composer/npm adquiridos y sus hashes, fuentes de frontend necesarias y el acta de versiones. Los instalados son artefactos nuevos de Debian, no copias de dependencias Windows. Documentar qué dependencias necesitan scripts omitidos; cualquier habilitación exige revisión individual y ejecución posterior offline.

Vite configura Instrument Sans mediante Bunny Fonts. Si el build necesita red, preparar antes un recurso/cache autenticado o diseñar una adaptación autorizada; no habilitar NAT para que un build/prueba pase. La dependencia PDF `Barryvdh\DomPDF\Facade\Pdf` referenciada por inventario no figura en Composer: pruebas PDF bloqueadas hasta decisión aparte, sin añadir paquetes en LAB-01.

Para reinstalar posteriormente offline, **no prometer** que un cache parcial basta: ensayar en una copia sintética nueva con red físicamente desconectada y bloquear cualquier falta. npm ofrece `npm ci --offline --ignore-scripts`; Composer debe usar caches completos y, si su versión lo admite, `COMPOSER_DISABLE_NETWORK=1` además del bloqueo del sistema operativo. La falta de un paquete es un bloqueo, no permiso para cambiar locks. Registrar hashes de locks antes/después y comprobar que coincidan.

No se ejecuta build en LAB-01. La recuperación offline de paquetes y los snapshots del entorno no sustituyen restauraciones SQL ni aprobación empresarial.

## 7. Preflight de aislamiento

**Diseño de comprobaciones manuales de solo lectura**, sin probes SQL ni TCP a Windows. No se ejecutaron. Si una herramienta no existe, carece de permiso o su salida no puede interpretarse, el preflight queda **RECHAZADO**, no «parcialmente aprobado».

| Capa / actor | Comprobación futura | Aceptación y parada |
| --- | --- | --- |
| VirtualBox / propietario Windows | `VBoxManage showvminfo "Salon-Lab-Debian" --machinereadable` | Ocho NIC deshabilitados; sin forwards, carpetas compartidas, clipboard/drag-drop o dispositivos de red alternativos. No basta comprobar NIC1. Solo inspección, no configurar Windows mediante esta guía. |
| Interfaces / invitado | `ip -j link show` y `ip -j address show` | Únicamente loopback para el perfil de pruebas; otro enlace, incluso DOWN, requiere revisión y bloquea. |
| Rutas IPv4/IPv6 / invitado | `ip -4 route show table all`, `ip -6 route show table all`, `ip rule show`, `ip -6 rule show` | Solo rutas locales loopback y reglas normales sin rutas externas/túneles/policy routing alternativo. |
| Recursos compartidos / ambos | Configuración VBox y `findmnt -rn -o TARGET,FSTYPE` | Sin vboxsf, CIFS/SMB, NFS, 9p, virtiofs o montajes del host. Ausencia de mount no sustituye la comprobación VBox. |
| Firewall / admin invitado | `sudo nft -j list ruleset` | Política DROP no-loopback para entrada/salida/forward IPv4 e IPv6, sin excepciones externas o reglas inesperadas. El runner no administra nftables. |
| Servicios / admin invitado | `sudo ss -lntup` | MySQL solo 127.0.0.1, sin X Plugin externo, SSH, túneles o HTTP externo. |
| Identidad invitado / admin | `/etc/machine-id`, UUID DMI y UUID de VM en VBox | Nuevos, registrados y concordantes con el manifiesto; no reutilizar una imagen clonada con identidad copiada. |
| Runner / admin y runner | `id labrunner`, `sudo -l -U labrunner`; dentro de su sesión `id`, `getpcaps $$` | Usuario no root, sin sudo, grupos/ACL/capacidades privilegiadas. Una inspección fallida no demuestra ausencia de permisos. |
| MySQL / provisión posterior | Identidad SQL de solo lectura en instancia nueva y manifiesto de provisión | Se pospone hasta autorización SQL: UUID/datadir/versión/esquema/usuario/grants exactos. No se certifica solo por `ss` o `mysqld --version`. |

Pruebas negativas **sin enviar paquetes**, después de retirar los NIC: la consulta local de ruta a destinos externos documentales debe fallar; también al alias anterior de NAT. No se prueban direcciones de servidores históricos:

```sh
# Solo consultas al kernel del invitado; no son probes de conectividad.
if ip -4 route get 192.0.2.1 >/dev/null 2>&1; then exit 1; fi
if ip -6 route get 2001:db8::1 >/dev/null 2>&1; then exit 1; fi
if ip -4 route get 10.0.2.2 >/dev/null 2>&1; then exit 1; fi
```

La ausencia de ruta es evidencia negativa estructural, no una prueba TCP ni de serialización SQL. Si luego se necesita demostrar bloqueo TCP, usar un canario sintético del laboratorio en una fase expresamente autorizada; **no el MySQL de Windows**. La comprobación positiva del MySQL local se realizará con credenciales nuevas y datos de identidad comparados contra provisión independiente.

Configuración candidata nftables a revisar y aplicar manualmente **solo dentro del invitado offline**, por su administrador y con autorización posterior:

```nft
table inet salon_lab_guard {
    chain input { type filter hook input priority -300; policy drop; iifname "lo" accept; }
    chain output { type filter hook output priority -300; policy drop; oifname "lo" accept; }
    chain forward { type filter hook forward priority -300; policy drop; }
}
```

No contiene `flush ruleset` ni sustituye políticas compartidas. Conservarla en un archivo nuevo del invitado revisado; validar con `sudo nft -c -f /ruta/revisada/salon-lab-guard.nft` antes de aplicar con `sudo nft -f ...`. Si la tabla ya existe o hay otras reglas inesperadas, detenerse. Aplicación, persistencia y cualquier cambio de reglas son pasos administrativos futuros; no se ejecutaron ni se entregó un script que los aplique. Tras cada reboot repetir preflight: no suponer que las reglas continúan activas.

La separación acreditará capas distintas: configuración VBox inspeccionada, restricciones del SO efectivamente aplicadas y guardas de aplicación. Mocks/flags no prueban las dos primeras. No hay pruebas mientras una de ellas esté pendiente.

## 8. Plan de MySQL local y credenciales

Endpoint propuesto: `127.0.0.1:3306` **dentro del invitado offline**, sin acceso al host. Esquema base candidato `salon_lab_core`, runtime `salon_lab_runner`; cada run permitirá exactamente un esquema. Perfiles H03/H06 o recuperación podrán usar otros nombres nuevos autorizados, nunca los tres protegidos, ni siquiera dentro de la VM.

El provisionador administrativo genera un manifiesto de solo lectura para el runner: UUID de VM/machine-id, versión exacta del motor, server UUID, datadir, host/puerto, esquema, cuenta efectiva, grants permitidos, huella del DDL y perfil de fixtures. No introducir contraseña en dicho manifiesto. El runtime recibe credencial nueva por canal privado del invitado, sin acceso a la cuenta de provisión.

Futuros permisos runtime: SELECT/INSERT/UPDATE/DELETE únicamente sobre el esquema autorizado y solo según escenarios aprobados; sin CREATE/ALTER/DROP, FILE, GRANT OPTION, administración, roles heredados o privilegios globales. Determinar antes si cada test necesita todos esos permisos. No prometer que `CURRENT_USER()` será `@127.0.0.1` sin comprobar la cuenta efectiva elegida por MySQL; fijarla en provisión y rechazar cualquier distinta.

Antes de DML, conexión de identidad controlada de solo lectura: comparar DATABASE, CURRENT_USER, versión, puerto, UUID, datadir, engine, SQL mode, colación y grants con el manifiesto externo. No consultar ningún servidor histórico. Esta fase SQL de identidad sigue pendiente de autorización; LAB-01 no implementa la conexión.

No depender únicamente de que una contraseña de ensayo sea inválida en producción. La red offline y el perfil de destino cerrado son barreras independientes. Configurar explícitamente mysql; sin URL, socket implícito, prefijo, read/write splitting, fallback SQLite o conexión adicional. Dos conexiones para concurrencia/observación solo podrán apuntar al mismo endpoint/esquema, con comprobación de identidad por proceso.

## 9. Clasificación de las 83 migraciones y secuencia de esquema

Se entregan [resumen individual de migraciones](lab01/migrations-summary.md) y [detalle JSON](lab01/migrations-inventory.json): 83 rutas, hashes, categoría de `up`, banderas de DML/seeder/destrucción, creaciones, tablas referidas, declaraciones de FK/índices/CHECK/DECIMAL con línea, helpers, dependencias literales previas y riesgos de `down`.

| Categoría de `up()` | Total | Interpretación |
| --- | ---: | --- |
| DDL_ESTRUCTURAL | 52 | Declaraciones de estructura sin DML detectado en `up`. No significa reversión segura o instalación aprobada. |
| DDL_CON_PREFLIGHT | 16 | Estructura con comprobaciones, metadatos, guards o helpers; puede leer datos para rechazar una aplicación. |
| DDL_MAS_DATOS | 13 | Inserciones/actualizaciones, backfills o llamadas a seeders. Separar sus efectos del DDL de laboratorio. |
| DDL_DESTRUCTIVO | 2 | Borrado/recreación de ventas y detalles; eliminación de `appointments.stylist_id`. |

Las categorías distinguen `up()` de `down()`. Las declaraciones fuente pueden incluir helpers/down como referencia; no son un DDL final generado ni un parser exhaustivo PHP/SQL. Las relaciones dinámicas/SQL requieren la revisión manual descrita abajo. El inventario no contiene filas empresariales ni permite ejecutar las migraciones.

### Migraciones con datos

| Archivo (fecha/sufijo abreviado; ruta completa en inventario) | Efectos a separar |
| --- | --- |
| `09_03...add_cuentas_faltantes_fase1` | Inserta cuentas contables condicionalmente. |
| `09_17...add_retiros_propietario` | Cuenta patrimonial y actualización de cuenta previa, además de tabla. |
| `09_17...create_mermas_table` | Cuenta de gasto, además de tabla. |
| `09_17...add_payroll_deductions` | Cuenta de retenciones y columnas. |
| `09_17...fase5_avanzada` | Configuración inicial del portal, cuotas y rangos. |
| `09_22...add_is_system_account...` | Marca cuentas existentes. |
| `09_25...add_contador_role...` | Amplía enum e inserta rol. |
| `10_07...ciclo_vida_ventas` | Cambia estados `completada` a `pagada`, además de columnas/vínculos. |
| `10_11...bancario_mesa_cambio...` | Backfills bancarios/divisas y `CuentasComplementariasSeeder`. |
| `10_13_000002...payroll_runs_colillas...` | Backfill employees desde users, asistencia/cuentas y `RrhhBaseSeeder`. |
| `10_13_110001...admin_catalogos_base` | `AdminCatalogoSeeder`. |
| `10_14...scm_ap_corporativo` | `CuentasComplementariasSeeder`, además de compras/ledger. |
| `10_26...seguridad_rbac_aprobaciones` | Rol y cambio de usuario identificado literalmente; archivo excluido de copia. |

Precisión frente a descripciones agrupadas anteriores: `10_13_000001_hr_nucleo_rrhh` es DDL estructural; el backfill de empleados está en **`10_13_000002`**. No ejecutar uno suponiendo que los datos del otro ya existen.

### Destrucción, guards y compatibilidad MySQL 8.4

- `07_31_061430_fix_sales_and_details_schema`: `up` elimina y recrea sales/details. Derivar directamente la definición final de tablas nuevas, sin incluir esas eliminaciones en el aprovisionamiento sintético.
- `08_06_002355_remove_stylist_id...`: elimina FK/columna. No hacer perder esa información a documentos existentes; laboratorio nuevo usa el contrato actual y `appointment_user`.
- H13-D `11_13...point_appointments_to_services`: helper reemplaza FK y exige citas vacías, tipos concretos y tablas InnoDB. El cambio no convierte IDs. Debe completarse antes de fixtures de citas y comprobar FK final hacia `services`.
- `11_16_000003_create_bank_charge_refunds`: fija base/usuario históricos, versión **8.4.3** y testing. **No ejecutar ni falsear esas identidades** en Debian. Contrato AC fuera de H01/H05/nómina/H06: dejarlo fuera del perfil inicial o preparar más adelante una derivación DDL aprobada; no modificar el original.
- MySQL 8.4 debe validar FK referidas a claves únicas completas: conservar índices compuestos padre, tipos/signedness, orden, charset/collation y nulabilidad. No desactivar restricciones de claves no estándar para acomodar una FK defectuosa.
- Preservar CHECK/JSON/REGEXP_LIKE, columnas generadas y unicidad del envase abierto H03, DECIMAL(15,2)/(15,6) y demás precisiones originales. Verificar semántica de CHECK con NULL y constraints compuestas, sin confiar en regex del inventario como prueba física.
- DDL puede hacer commit implícito y dejar instalación parcial. Los guards `withinTransaction=false` y niveles cero deben conservarse. No reintentar, revertir con `down` ni completar silenciosamente una instalación parcial. No copiar AUTO_INCREMENT históricos; no proponer ALTER para restablecerlos.

### Dependencias y secuencia propuesta para una base nueva

No se crea un archivo SQL ejecutable en LAB-01. La futura derivación debe incorporar cada definición final una sola vez y separar los datos mínimos en fixtures aprobados. No invocar `artisan migrate` para atravesar todo el historial.

| Fase DDL futura | Dependencias y orden |
| --- | --- |
| D0: plataforma | MySQL/InnoDB/strict/colación/identidad y esquema vacío autorizados; ningún escritor activo. |
| D1: raíces y catálogos | roles → users; clients/providers/items/services; monedas → tipos_cambio; centros/períodos; cuentas_contables con autorreferencia. Solo estructuras, sin datos personales o seeders. |
| D2: agenda y comercio | appointments con FK final services → appointment_user; sales con vínculos actuales → sale_details; variantes y categorías/impuestos/grupos antes de sus FK; pagos, caja y demás padres necesarios. Índices/columnas finales, sin crear y borrar versiones antiguas. |
| D3: contabilidad/inventario/AP | asientos y detalle tras cuentas/monedas/períodos/usuarios; CxP y pagos proveedor; purchase_invoices → purchase_invoice_lines → vínculo de lotes/CxP; lotes y stock_ledger_entries con sus padres. Sin efectos COM ni saldos creados por DDL. |
| D4: RRHH | estructuras → detalles; employees → turnos/asignaciones/ausencias/tips; payroll_runs → salary_slips → detalles; agregar referencias de fuentes/attendance según definiciones finales. No ejecutar backfill. |
| D5: H03/H04 | Representación versionada → índices padre y stock_ledger_lot_allocations con autorreferencia → snapshot de consumo y FK detalle del ledger → annulment_evidence. |
| D6: optativos separados | Contrato documental de apertura H01-B2A requiere D5, lotes/ledger/asignaciones/asientos; no autoriza escritor físico. Tablas AC-03/04 y reversas bancarias solo en perfil aparte si se aprueban, sin aprobar economía AC-05. |
| D7: candidato H06-P1 | Tras D5 y venta/detalle/cita/usuario/comisión; UNIQUE e identidad de sales/details → service_participations → FK compuesta de comisión → CHECK. No activar contrato aún. |

Existen relaciones autorreferentes y modificaciones entre tablas previamente creadas. El futuro DDL debe revisar el grafo completo del perfil, crear primero columnas/índices padre y agregar después FK cuando corresponda, **sin deshabilitar FOREIGN_KEY_CHECKS**. El JSON enlaza referencias literales previas como apoyo, no certifica un orden topológico final.

Comparar esquema instalado con el DDL revisado (tipos, defaults, FK, índices, CHECK, motores y colaciones) y registrar huella antes de cargar fixtures. Los perfiles AC-05 de 82 migraciones/89–91 tablas se preservan: 83 archivos en código no significa 83 aplicadas ni autoriza alterar esos perfiles.

## 10. Diseño de bootstrap Linux independiente

**No implementado en LAB-01.** El futuro bootstrap y launcher se revisarán como intervención separada, sin importar `tests/bootstrap.php`, `tests/TestCase.php`, `.env`/`.env.testing` del ERP ni configuración cacheada. Los originales permanecen intactos.

Contrato mínimo propuesto:

1. Launcher en raíz nueva verificada; manifiesto de provisión readonly firmado o con hash aprobado externo, run ID y un único esquema permitido. Rechazar expresamente los tres nombres protegidos y variantes de conexión no permitidas antes de resolver DB.
2. Sanear entorno heredado antes de Composer/Laravel: sin DB_URL/socket, read/write, APP_BASE_PATH externo, caches heredadas o credenciales administrativas. Configuración nueva explícita, no defaults empresariales. `SALON_TEST_DB_RESET_ALLOWED=0` permanente.
3. Autoload controlado. `Tests\Lab` y `LabTestCase` propios, extienden PHPUnit, sin heredar `Tests\TestCase`. Selección por archivos exactos; no descubrimiento de todo `tests/Feature`. Bloquear carga accidental de bootstrap/TestCase históricos antes de ejecutar cualquier caso, incluidos procesos hijos. La comprobación debe ensayarse con tests canario que intenten cargarlos.
4. Primero preflight del SO; después único conector de identidad con permiso de lectura contra endpoint local aprobado. Contrastar identidad/grants/esquema y versión antes de habilitar escrituras del caso. Fallar si el esquema está ausente/parcial, el motor difiere o el manifiesto puede modificarlo el runner.
5. Una configuración Laravel mysql. Factory/resolver de conexiones con allowlist efectiva; vigilar llamadas PDO nativas, workers y conexiones de observación. La conexión inicial privilegiada no se comparte con runner. Los límites de cuenta y la red offline protegen también código que eluda el resolver.
6. Objetivo de aislamiento por proceso: usuario no privilegiado, sin capacidades de red/administración ni acceso a secretos del provisionador; directorios y logs del run. Sin scheduler, listeners, correo real, HTTP externo o túneles. Cache/sesión array para casos en proceso; correo array. Cola sync necesita revisión de los jobs ejecutados.
7. Cargas DDL/fixtures fuera del runner y solo después de aprobación. Runner sin DDL; nada de RefreshDatabase, migrate, seed o resets automáticos. Los tests SQL existentes se portarán explícitamente; `DatabaseTransactions` también escribe y no demuestra rollback real por sí solo.
8. Para concurrencia, dos procesos y conexiones validados al mismo esquema; barreras/observador y trazas de transacción. Para atomicidad de negocio, sin transacción exterior automática que oculte commits. Distinguir AUTO_INCREMENT de rollback de filas.

Archivos que necesitarían adaptación posterior: launchers/soportes Windows, las clases base de tests SQL elegidos, workers con rutas/versiones/identidades rígidas y guardas H03/H06 según §11. No «solucionar» el port copiando el nombre de la base protegida o sustituyendo el guard histórico.

## 11. Dependencias H03/H06 y contención R01

H03 `CapturaConsumoService::activa()` exige testing, flag V2 y base/usuario históricos exactos. H06 exige testing, `shared_services.enabled === true`, `sql_verified === true`; emisión física además exige H03. No basta configurar un esquema nuevo en `.env`: la rama seguirá cerrada, como corresponde.

Diseño pendiente de autorización: capacidad experimental **exclusiva del laboratorio**, ligada a manifiesto de instancia/versión/esquema nuevo, run ID, perfil DDL y usuario; inaccesible por HTTP y sin posibilidad de habilitarse en Windows normal. Preservar las condiciones empresariales por defecto. Distinguir una autorización temporal para ensayar de un resultado SQL certificado: no marcar `sql_verified=true` como si la regresión ya estuviera aprobada.

Se debe revisar y autorizar expresamente cómo habilitar el primer ensayo H06 bajo esa capacidad experimental antes de construirla. Sin ese contrato, ejecutar solo rechazo con puerta cerrada y pruebas puras; **emisión H06 bloqueada**. La migración preparada no abre la puerta. No hay fallback legacy para eludir H03 o multiplicar recetas por estilista.

D5 físico y reversión H03/H04 deben validarse antes de aceptación integrada H06. Conservar una línea canónica, N participantes, una receta por ejecución y N comisiones sobre base bruta congelada; no reabrir H07/H08/H11 ni reinterpretar documentos H16.

R01 HTTP continúa cerrado: configuración false y cierre adicional de código. No habilitar restore por cambiar flags, invocar su ejecutor privado o importar un dump para probar el laboratorio. La recuperación sintética será una fase distinta con procedimiento autorizado propio.

## 12. Criterios de aceptación del laboratorio

La construcción futura solo podrá declararse preparada cuando se documenten todos estos puntos:

- ISO/herramientas/paquetes autenticados, versiones exactas fijadas, módulos CLI presentes y locks originales coincidentes; ningún paquete pendiente sustituido sin decisión.
- Copia exacta desde lista positiva aprobada, sin extras/secretos/evidencias, hashes coincidentes y exclusiones funcionales resueltas explícitamente para el alcance de cada escenario.
- VM/UUID/machine-id nuevos; ocho NIC deshabilitados; sin comparticiones o canales al host; rutas IPv4/IPv6 externas ausentes y nftables efectivo; pruebas negativas estructurales y listeners locales acreditados.
- Runner sin privilegios y provisionador separado, sin credenciales de empresa en procesos, entorno, archivos o logs.
- Autorización SQL nueva, DDL sintético revisado, esquema nuevo vacío antes de provisión, identidad/grants comprobados y estructura comparada; nada de perfiles históricos falseados o seeders generales.
- Bootstrap Linux probado contra destinos inválidos y carga accidental del TestCase histórico, sin abrir conexiones no autorizadas.
- H03/H06 cerrados hasta contrato experimental autorizado; R01 permanece cerrado. AC-05 y decisiones de apertura/cuotas/conceptos desconocidos conservan bloqueos.
- Selección de casos y fixtures aprobada por fase. Ninguna afirmación de concurrencia/rollback InnoDB basada únicamente en mocks, snapshots o logs de llamadas a locks.

LAB-01 **no cumple ni certifica todavía estos criterios operativos**: prepara su procedimiento y evidencia estática. No hay VM, servidor, schema ni pruebas integradas nuevos que puedan declararse aprobados.

## 13. Riesgos y puntos de detención

| Condición | Respuesta obligatoria |
| --- | --- |
| Archivo/secretos no clasificados o hash distinto | Excluir/detener; nueva revisión, sin copiar, redactar o regenerar hash silenciosamente. |
| VM, usuario, directorio o datadir previo | Abortar aprovisionamiento; no reutilizar ni borrar. |
| Paquete ausente, repositorio no firmado, clave no acreditada o distro no compatible | Detener ese bloque. No inventar URL/KeyID, cambiar release o ignorar firmas. |
| Red/compartición/listener/privilegio inesperados | Ninguna prueba o escritura hasta corregir y repetir preflight. No hacer probes a históricos. |
| MySQL/UUID/datadir/schema/grants distintos | Cerrar la ejecución, sin fallback a otra conexión, nombre o puerto. |
| DDL parcial, FK/CHECK/índice incompatible | Conservar evidencia; no hacer rollback destructivo, migración correctora o reintento automático. |
| Falta de fuentes/bindings/dependencias offline | Bloquear build/prueba, no reconectar NAT ni cambiar locks. |
| Política económica no definida | Mantener el escenario bloqueado, sin inventar fixtures/aprobaciones AC-05 para obtener verde. |

Riesgos pendientes concretos: distribución parcial por privacidad, PDF sin dependencia declarada, exactitud de versiones y firmas aún no fijada, DDL final no generado/certificado, guard de reversa bancaria incompatible con identidad nueva, bootstrap y capacidad experimental sin implementar. La inspección estática no demuestra legalidad salarial, clasificación contable empresarial, rendimiento, locks o recuperación ante corte de MySQL.

## 14. Acciones que requieren autorización adicional y archivos entregados

Autorizaciones separadas pendientes:

1. Crear VM/disco/usuarios/directorios, adquirir paquetes y modificar exclusivamente configuración del invitado; incluye red temporal, nftables y posterior desconexión. No hay autorización implícita para cambiar Windows o Laragon.
2. Revisar/aprobar la transferencia exacta y resolver archivos excluidos mediante extractos o cambios prospectivos autorizados. No transferir toda la carpeta.
3. Instalar/inicializar el servidor MySQL nuevo (tablas internas/datadir/UUID) y, separadamente, crear esquema, cuentas, grants, DDL y fixtures sintéticos exactos. Solo destino del invitado independiente.
4. Implementar el bootstrap Linux y adaptar tests concretos; autorizar capacidad experimental H03/H06 sin cambiar puertas operativas normales ni R01.
5. Ejecutar selección específica de pruebas, DML y concurrencia/rollback con alcance de fixtures. Recuperación sintética, destrucción de recursos y cualquier despliegue necesitan autorizaciones propias.

Archivos nuevos LAB-01:

| Archivo | Finalidad |
| --- | --- |
| `docs/LAB_01_PREPARACION_DEBIAN.md` | Este procedimiento y diseño; no configuración aplicada. |
| `docs/lab01/transfer-manifest.json` | Lista positiva revisable por ruta/motivo/tamaño/SHA-256. |
| `docs/lab01/verify-transfer.mjs` | Verificación de lectura sin imports del ERP, red o SQL. |
| `docs/lab01/migrations-inventory.json` | Inventario estático de 83 migraciones y declaraciones técnicas. |
| `docs/lab01/migrations-summary.md` | Resumen legible por migración. |
| `docs/lab01/CONTROL_SHA256.txt` | Huellas de los entregables, sin incluirse a sí mismo; contrastar por un canal independiente antes de usarlos. |

No se modificaron código funcional, migraciones, locks, configuración, gates H03/H06/R01, `.env`, perfiles/evidencia AC-04/AC-05 o datos históricos. No se ejecutaron Git de escritura. Se detiene LAB-01 después de preparar y comprobar estos artefactos; el propietario construirá la VM y autorizará SQL/pruebas aparte.
