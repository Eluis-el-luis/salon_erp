# LAB-02A — Reconocimiento de la VM Debian existente

Fecha: 27 de noviembre de 2026. **Diagnóstico sin modificaciones de la VM.**

Referencias: [LAB-01](LAB_01_PREPARACION_DEBIAN.md), [LAB-00](LAB_00_COMPATIBILIDAD_DEBIAN.md), [H06-P1](H06_P1_IMPLEMENTACION_AISLADA.md), [H01-R](H01_R_TRAZABILIDAD_INVENTARIO.md), [R01-C0](R01_C0_CONTENCION_RESTAURACIONES.md), `docs/PRUEBAS_SEGURAS.md` y `AGENTS.md`.

**Resultado:** la VM `lab-debian` está apagada, con los ocho adaptadores deshabilitados y dos snapshots. Existe una carpeta compartida **global y escribible** hacia Windows; el aislamiento no se considera aceptado. No se ha demostrado un canal de control del invitado. Se recomienda continuar mediante comandos preparados y ejecución manual en consola. Node, MySQL y demás componentes Debian siguen pendientes de comprobación manual.

Leyenda: **comprobado** = consulta realizada desde Windows; **declarado** = información del propietario; **pendiente** = requiere evidencia del invitado. «Instalación hasta fase 8» y el nombre de un snapshot no acreditan versiones, herramientas o permisos.

## 1. Estado comprobado de VirtualBox

Se utilizó el ejecutable existente `C:\Program Files\Oracle\VirtualBox\VBoxManage.exe`, que no fue localizado mediante PATH pero sí por su ruta de instalación. No se modificó PATH.

| Dato | Evidencia comprobada |
| --- | --- |
| Versión | **7.2.6r172322** |
| VM del laboratorio | **`lab-debian`** |
| UUID / hardware UUID | **`c96090ae-c39e-4601-b481-753ffe8364b5`** |
| Estado | **`poweroff` / powered off**; la lista de VMs en ejecución estaba vacía |
| Cambio de estado informado | `2026-11-27T10:18:35.000000000`, valor literal de VirtualBox |
| Tipo de SO configurado | `Debian (64-bit)`; no acredita Debian 13 efectivamente instalado |
| CPU / RAM | **2 vCPU, 4096 MiB**, límite CPU 100 % |
| Firmware / virtualización | BIOS, long mode activo, virtualización hardware activa, proveedor efectivo KVM |
| Configuración y snapshots | Bajo `%USERPROFILE%\VirtualBox VMs\lab-debian`; no se abrió contenido del disco ni logs |
| Disco conectado | SATA, VDI diferencial `b527571e-8ad3-49b7-889c-7a1cb154551d` |
| Padre del disco diferencial | `2bd03549-0a4e-46b7-a896-0f6d69e85d2a` |
| Capacidad lógica | **26624 MBytes = 26 GiB** |
| Tamaño informado del diferencial | 90 MBytes; no es el tamaño de toda la cadena ni el espacio libre del invitado |
| Estado del medio | `created`, formato VDI, Auto-Reset off; sin cifrado VirtualBox informado |
| Unidad óptica | `emptydrive` |
| Arranque automático / VRDE | Ambos deshabilitados |
| USB | OHCI/EHCI habilitados, XHCI off; filtros USB ninguno. No se habilitó ni conectó dispositivo alguno |

Los 2 vCPU/4 GiB coinciden con el mínimo orientativo LAB-01. El disco de 26 GiB está por debajo de los 60–80 GiB propuestos: **riesgo de capacidad**, no prueba de falta de espacio. Antes de adquirir dependencias/builds se necesita `df`/`lsblk` del invitado. No se amplió disco, partición o filesystem; hacerlo requiere otra autorización y preservar la cadena de snapshots.

Consultas realizadas, todas de lectura:

```powershell
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' --version
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' list vms
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' list runningvms
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo 'c96090ae-c39e-4601-b481-753ffe8364b5' --machinereadable
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo 'c96090ae-c39e-4601-b481-753ffe8364b5'
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' snapshot 'c96090ae-c39e-4601-b481-753ffe8364b5' list --machinereadable
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showmediuminfo disk 'b527571e-8ad3-49b7-889c-7a1cb154551d'
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' guestproperty get 'c96090ae-c39e-4601-b481-753ffe8364b5' '/VirtualBox/GuestAdd/Version'
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' guestproperty get 'c96090ae-c39e-4601-b481-753ffe8364b5' '/VirtualBox/GuestInfo/OS/Product'
```

No se enumeraron propiedades arbitrarias del invitado, extradata de autenticación o archivos de instalación desatendida. El informe conserva solo metadatos necesarios; no copia el volcado completo de configuración. No se ejecutaron `startvm`, `controlvm`, `modifyvm`, cambios de snapshots, guestcontrol run, transferencia o configuración de comparticiones.

## 2. Snapshots existentes

| Nombre exacto | UUID | Estado observado |
| --- | --- | --- |
| `S0-DEBIAN-LIMPIO` | `f56872e2-09c9-4b58-bc67-1861710349ca` | Primer nodo listado |
| `Dependencias` | `5e56839e-0961-4b10-a583-377c0e07f24c` | Hijo listado y snapshot actual seleccionado |

La configuración actual usa un disco diferencial posterior al snapshot seleccionado. Eso no prueba que no existan cambios desde `Dependencias`. No se restauró, creó, eliminó o fusionó ningún snapshot; no se inspeccionó su contenido. No se deducen fechas de creación ni versiones instaladas a partir de sus nombres.

Una restauración puede recuperar también configuración de integración previa: habrá que repetir el preflight después de cualquier restauración autorizada. Los snapshots no sustituyen una prueba de rollback SQL ni acreditan aislamiento.

## 3. Herramientas instaladas: evidencia y comprobaciones manuales

| Componente | Situación actual |
| --- | --- |
| VirtualBox Windows | Comprobado: 7.2.6r172322 |
| Debian / arquitectura efectiva | Declarado Debian; pendiente versión 13/trixie y amd64 dentro del invitado |
| PHP / extensiones | Pendiente; objetivo PHP 8.4 CLI y módulos de LAB-01 |
| Composer | Pendiente; objetivo Composer 2 |
| Node / npm | Pendiente diagnóstico específico de §7 |
| MySQL | Pendiente instalación, versión y servicio; no se ejecutó cliente SQL |
| nftables y estado efectivo | Pendiente consulta local |
| Guest Additions / servicio de control | Sin versión ni SO publicados en las dos propiedades consultadas; instalación/capacidad efectiva **no determinada** |

Los bloques siguientes son **comandos propuestos, no ejecutados**. El propietario puede usarlos en consola, cuando decida abrir la VM; Codex no la arranca. Preferir resolver primero la compartición global mediante autorización separada. No usar el arranque de reconocimiento para pruebas, transferencias o SQL mientras el aislamiento siga pendiente.

Ejecutar desde un directorio neutro, no desde el proyecto ni un directorio de credenciales. El propietario revisa resultados antes de compartirlos; omitir contraseñas, tokens y cualquier dato inesperado. Las solicitudes locales de sudo se atienden únicamente en la consola del propietario, sin enviar ni grabar esas entradas.

### Identidad y herramientas — consola del invitado

```sh
cat /etc/os-release
dpkg --print-architecture
uname -m
hostname
php --version
php -m
composer --no-plugins --no-scripts --version
```

Esperado: Debian 13/trixie, `amd64`/`x86_64`, PHP 8.4 CLI y Composer 2. Si un comando no existe o falla, registrar exactamente ese resultado y continuar solo con otras consultas independientes; no instalarlo ni buscar sustitutos automáticamente.

En PHP cotejar PDO/pdo_mysql, BCMath, mbstring, ctype, filter, hash, OpenSSL, session, tokenizer, JSON, fileinfo, DOM/XML/SimpleXML/XMLReader/XMLWriter/libxml, GD, iconv, ZIP, zlib, PCRE y Phar. Algunos módulos son integrados. No arrancar Artisan para comprobarlos, no volcar `phpinfo()` o configuración de la aplicación.

### Paquetes y unidades — solo metadatos

```sh
dpkg-query -W -f='${binary:Package}\t${Version}\t${db:Status-Status}\n' php8.4-cli composer nodejs npm mysql-community-server mysql-server mariadb-server nftables virtualbox-guest-utils
systemctl show mysql.service mariadb.service ssh.service nftables.service vboxadd-service.service virtualbox-guest-utils.service -p Id -p LoadState -p ActiveState -p SubState -p UnitFileState
```

Un paquete desconocido puede producir salida no cero; conservar el resultado, sin reparar. Node instalado desde tar no aparece necesariamente como paquete `nodejs`. Un servicio `not-found` tampoco demuestra por sí solo ausencia de todos los binarios. Consultar estados no inicia, detiene ni habilita servicios; no ejecutar `systemctl status` con logs o comandos completos para evitar recopilar datos innecesarios.

## 4. Componentes pendientes y capacidad del almacenamiento

Pendientes: todos los resultados Debian anteriores, permisos de usuarios, rutas de Node, origen/versionado de MySQL, firewall efectivo, montajes/comparticiones y estructura privada `/srv/salon-lab`. No se presupone que el proyecto haya sido transferido.

Consultas propuestas como `lab-salon`, sin recorrer contenidos de empresa:

```sh
lsblk -o NAME,TYPE,SIZE,FSTYPE,MOUNTPOINTS
df -h / /opt /srv
stat -c '%A %a %U:%G %n' /srv /srv/salon-lab /srv/salon-lab/code /srv/salon-lab/runs /srv/salon-lab/manifests /srv/salon-lab/acquisition
namei -l /srv/salon-lab/code
find /srv/salon-lab -maxdepth 2 -type d -printf '%M %u:%g %p\n'
```

No se leen archivos dentro de esos directorios. Rutas ausentes/permisos denegados se anotan; no ejecutar mkdir/chown/chmod, extracción de tar o copia para completar la consulta. No inspeccionar `storage`, backups, archivos `.env`, configuración privada MySQL o hogares recursivamente. La ausencia de `/srv/salon-lab` bloquea su uso, no autoriza crearlo.

Comprobar espacio libre real antes de proponer ampliación: caches, servidor y snapshots consumen espacio adicional. No usar `du` sobre datos sensibles ni limpiar caches/paquetes como parte del diagnóstico.

## 5. Estado del aislamiento

| Control | Resultado comprobado en Windows | Lo que falta |
| --- | --- | --- |
| NIC 1–8 | **Todos `none` / disabled** | Confirmar interfaces/rutas del invitado cuando el propietario lo arranque |
| NAT y forwards | Sin NIC NAT habilitado ni redirecciones mostradas | Revalidar antes de cada fase; no se configura una red nueva |
| Portapapeles / transferencia por clipboard | Disabled / off | No habilitarlos para copiar comandos o resultados |
| Arrastrar/soltar | Disabled | Conservar |
| VRDE / autostart | Off | No son un canal actualmente habilitado |
| Carpetas compartidas | **`sharexd`, `E:\downloadxd\sharexd`, global mapping, writable** | Bloqueo de aceptación; alcance global y acceso efectivo del invitado requieren revisión |
| Guest Additions | Propiedades sin valor | No equivale a demostrar que estén ausentes |
| Firewall invitado / listeners / USB efectivo | Pendiente | Consulta manual; no tocar firewall Windows |

En VirtualBox 7.2 las carpetas compartidas globales se comparten con todas las VMs. Su acceso requiere soporte de Guest Additions; operan como canal host/invitado independiente de las NIC. Véanse [carpetas compartidas](https://docs.oracle.com/en/virtualization/virtualbox/7.2/user/guestadditions.html) y [novedades 7.2](https://docs.oracle.com/en/virtualization/virtualbox/7.2/relnotes/relnotes-rn-features.html).

Por tanto, **ocho NIC deshabilitados no bastan en esta configuración**. No se comprobó que `sharexd` esté montada o haya sido utilizada, ni se inspeccionó su contenido. No se afirma acceso a bases o datos históricos. La escritura potencial hacia esa carpeta y su alcance global impiden certificar el aislamiento exigido por LAB-01. No se retiró la carpeta: modificar un recurso global puede afectar otras VMs y necesita autorización específica con alcance definido.

### Consultas manuales de red, montajes y listeners

Como `lab-salon`, primero lectura ordinaria:

```sh
ip -br link
ip -br address
ip -4 route show table all
ip -6 route show table all
ip rule show
ip -6 rule show
findmnt -rn -o TARGET,FSTYPE
ss -lntu
```

Si tiene los permisos administrativos declarados, consultas adicionales:

```sh
sudo ss -lntup
sudo nft -j list ruleset
```

Criterio futuro: loopback, ausencia de rutas externas IPv4/IPv6, ningún montaje del host (`vboxsf`, CIFS, NFS, 9p, virtiofs), bloqueo efectivo no-loopback y servicios exclusivamente locales. Una regla nft aislada no prueba que todo el ruleset cumpla ese contrato; revisar políticas/excepciones y configuración persistente sin exponer secretos. «Permission denied», salida vacía o comando ausente se reportan como pendiente o fallo, nunca como conformidad.

No ejecutar ping, curl, nc, SSH, mysql o probes contra Windows ni destinos históricos. LAB-02A tampoco propone conectarse al MySQL local para obtener identidad. No cargar/aplicar reglas de firewall, montar/desmontar carpetas o cambiar NIC.

## 6. Usuarios y permisos

**Declarado por el propietario:** `lab-salon` administra Debian; `labrunner` ejecutará pruebas sin privilegios. Se sustituyen las referencias a `labadmin` de LAB-01 por el nombre real **solo en este procedimiento**, sin crear o renombrar usuarios.

Consultas propuestas desde consola, sin `/etc/shadow` ni campos de contraseñas:

```sh
getent passwd lab-salon labrunner | cut -d: -f1,3,4,6,7
id lab-salon
id labrunner
```

Desde la sesión administrativa de `lab-salon`, si sudo está disponible:

```sh
sudo -l -U labrunner
```

El propietario debe revisar si hay permisos efectivos por grupos, sudo, reglas incluidas, capabilities o ACL. No inferir «sin privilegios» solo porque no pertenezca al grupo sudo. Pertenencia a `vboxsf`, docker, disk, lxd u otros grupos de acceso amplio es relevante y debe reportarse sin modificarla.

Desde una sesión **real de `labrunner`** abierta manualmente:

```sh
id
getpcaps $$
test -w /srv/salon-lab/code; printf 'write_code_exit=%s\n' "$?"
test -w /srv/salon-lab/runs; printf 'write_runs_exit=%s\n' "$?"
test -w /srv/salon-lab/manifests; printf 'write_manifests_exit=%s\n' "$?"
```

`test -w` consulta permisos y no escribe; 0 significa escritura permitida, 1 no permitida o ruta ausente, que se distingue con `stat`. Para pruebas futuras, el runner podrá escribir salidas autorizadas, pero no debe poder alterar manifiestos administrativos o recibir privilegios SQL/OS de provisión. `getpcaps` ausente deja la comprobación pendiente. No usar sudo para simular que los permisos de root son los del runner.

## 7. Estado de Node y MySQL

### Node: antecedente y diagnóstico sin instalación

El error de `LAB_NODE_VERSION` no definido describe una variable temporal de shell, **no demuestra que Node falte**. Su ausencia después de cerrar una sesión es normal si nunca se persistió. No hace falta definirla, instalar Node ni modificar PATH para diagnosticar los archivos existentes.

Hay además una inconsistencia estática en LAB-01 §5.D: el tar oficial Linux-x64 usa un directorio con sufijo `-linux-x64`, mientras que el comando posterior de verificación omitía ese sufijo. Esto pudo causar una comprobación de ruta fallida aunque la extracción estuviera bien. Se deja documentado aquí sin editar LAB-01 ni regenerar sus hashes. El [archivo oficial de Node 24](https://nodejs.org/dist/latest-v24.x/) identifica la distribución `node-v24.x.y-linux-x64.tar.xz`; no acredita que esa versión esté en la VM.

Comandos manuales como `lab-salon` y luego como `labrunner`, registrando qué usuario los ejecutó:

```sh
command -v node
command -v npm
type -a node npm
find /opt -mindepth 1 -maxdepth 1 -type d -name 'node-*' -printf '%f\n'
ls -ld /usr/bin/node /usr/local/bin/node /usr/bin/npm /usr/local/bin/npm
```

Los errores por rutas inexistentes son evidencia, no una orden de reparación. No enumerar hogares, `.npmrc`, historial o variables de entorno completas. Cotejar dueño y origen de los candidatos con el acta de adquisición antes de ejecutar un binario no identificado. No se asume el parche ni se usa `latest` como ruta de ejecución.

Si `command -v` resuelve una instalación ya identificada:

```sh
node --version
npm --version
```

Si no resuelve o apunta a otra versión, elegir **manualmente** el directorio real ya autenticado. Este bloque no modifica PATH y rechaza el marcador pendiente:

```sh
LAB_NODE_PREFIX='/opt/PENDIENTE_DIRECTORIO_REAL_VERIFICADO'
test -x "$LAB_NODE_PREFIX/bin/node" || exit 1
test -f "$LAB_NODE_PREFIX/lib/node_modules/npm/bin/npm-cli.js" || exit 1
stat -c '%A %U:%G %n' "$LAB_NODE_PREFIX" "$LAB_NODE_PREFIX/bin/node"
"$LAB_NODE_PREFIX/bin/node" --version
"$LAB_NODE_PREFIX/bin/node" "$LAB_NODE_PREFIX/lib/node_modules/npm/bin/npm-cli.js" --version
```

Invocar el CLI npm con ese Node evita que el shebang `/usr/bin/env node` dependa de un PATH todavía incorrecto. No ejecutar `npm install`, `npm ci`, build, scripts, extracción o enlaces simbólicos en LAB-02A.

| Resultado futuro | Conclusión permitida |
| --- | --- |
| Binario identificado responde v24; npm funciona directamente | Node instalado; si PATH falla, problema de accesibilidad pendiente, no de instalación |
| Responde otra versión | Node presente, pero no satisface la plataforma objetivo; no sustituirlo automáticamente |
| No hay binario en las rutas consultadas | No localizado en ese alcance; aún no prueba ausencia absoluta |
| Binario existe pero no ejecuta, permisos/origen dudosos | Bloqueado; registrar error y procedencia, sin chmod/reinstalación automática |
| Funciona para `lab-salon` y falla para `labrunner` | Diferencia de resolución/permisos entre usuarios; revisar, no copiar credenciales o perfiles completos |

### MySQL: solo binarios, paquetes y servicio

Comandos manuales sin conexión SQL:

```sh
command -v mysqld
command -v mysql
mysqld --version
mysql --no-defaults --version
dpkg-query -W -f='${binary:Package}\t${Version}\t${db:Status-Status}\n' mysql-community-server mysql-community-client mysql-server mariadb-server
systemctl show mysql.service mariadb.service -p Id -p LoadState -p ActiveState -p SubState -p UnitFileState
```

`mysql --no-defaults --version` muestra versión del **cliente**, no valida servidor ni abre una sesión SQL; `mysqld --version` tampoco arranca el servicio. No ejecutar `mysqladmin ping`, clientes sin `--version`, SELECT, `mysqld --initialize`, reinicios o lecturas de archivos privados de autenticación. Si falta un comando, no instalarlo.

La versión objetivo es Oracle MySQL Community 8.4, no MariaDB. Un servicio activo o un puerto local no acreditan UUID/datadir/schema/grants. Esa identidad SQL se pospone a una fase expresamente autorizada contra una instancia sintética nueva; no hay identidad SQL certificada en LAB-02A.

## 8. Métodos disponibles de administración

La presencia de VBoxManage solo acredita consultas al hipervisor. Las propiedades `/VirtualBox/GuestAdd/Version` y `/VirtualBox/GuestInfo/OS/Product` devolvieron **`No value set!`**. Con VM apagada, esto no permite concluir «Guest Additions no instalado». No se intentó autenticación ni `guestcontrol run`.

Guest properties y guest control requieren capacidades del invitado, y algunas operaciones de guest control requieren autenticación. Su disponibilidad debe demostrarse, no deducirse del ejecutable Windows. Referencia: [comandos VirtualBox 7.2](https://docs.oracle.com/en/virtualization/virtualbox/7.2/user/vboxmanage.html).

| Opción | Requisitos y permisos | Efecto en aislamiento / riesgo Windows | Operaciones y evidencia | Desactivación |
| --- | --- | --- | --- | --- |
| **A. Consola manual** | Propietario abre consola y ejecuta bloques; `lab-salon` solo para inspección administrativa, `labrunner` para su contexto. Codex prepara/revisa texto, no recibe contraseñas | No requiere NIC, SSH, GA, clipboard ni share. La carpeta global existente sigue siendo un riesgo independiente a resolver | Actualmente recomendada. En LAB-02A solo lectura; resultados revisados manualmente con usuario/comando/salida. No instalar Codex | Terminar sesión manual y conservar canales deshabilitados; no necesita retirar una infraestructura nueva |
| **B. SSH temporal restringido** | Autorización nueva para red/servicio, autenticación exclusiva y cuenta limitada; verificar origen de servidor/cliente, host key y permisos. No usar cuenta admin como runner | Añade comunicación host/invitado e incumple el perfil offline mientras esté activo. Host-only o NAT con forwards no impiden por sí solos acceso guest→Windows. No tocar firewall host | Solo mantenimiento previamente acotado, sin SQL ni pruebas durante la ventana; sin forwarding de agente/puertos/túneles o copias indiscriminadas. No se habilitó ni se probó | Bajo autorización: cerrar sesiones, retirar acceso temporal y reglas/forwards creados, volver a NIC none, comprobar listeners y repetir preflight. No borrar recursos ajenos |
| **C. Control por VirtualBox** | Guest Additions/servicio compatible ya existente, capacidad/autenticación acreditadas y autorización por operación | Puede funcionar sin red IP, pero crea/usa canal privilegiado host/invitado. No garantiza aislamiento del proceso PHP ni neutraliza shares | **No demostrado disponible.** No instalar GA ni ejecutar procesos/copiar archivos para averiguarlo. No utilizar credenciales en argumentos/password files; si el mecanismo exige ese manejo, no usarlo en este alcance | Cerrar únicamente sesiones autorizadas y verificar estado; cualquier deshabilitación/desinstalación de componente compartido requiere otra autorización |

Las tres opciones describen posibilidades, no sesiones disponibles para Codex ahora. No se descubrió un canal autenticado al invitado y no se ejecutó un solo comando dentro de Debian desde Windows.

## 9. Método recomendado de acceso para Codex

**Opción A: comandos preparados y ejecutados manualmente en consola**, con resultados revisados por el propietario. Permite completar reconocimiento sin crear conectividad IP ni almacenar contraseñas. No presupone que Codex pueda pulsar teclas en esa consola.

Flujo propuesto:

1. Revisar el bloqueo de `sharexd` y su alcance global; autorizar por separado la medida que garantice ausencia de acceso compartido para el laboratorio, sin afectar otras VMs por suposición.
2. El propietario decide el arranque manual de reconocimiento. Mantener ocho NIC none, clipboard/drag-drop off y no montar/acceder al share. No efectuar pruebas ni SQL.
3. Ejecutar únicamente bloques de lectura de §§3–7, primero en contexto `lab-salon` y después en una sesión `labrunner` cuando se indique.
4. Registrar comando, usuario y resultado no secreto. No enviar contraseñas, capturas de prompts, `.env`, configuraciones privadas o historiales. Resultados ausentes permanecen pendientes.
5. Revisar resultados y preparar un alcance concreto LAB-03. No resolver faltantes mediante instalaciones o cambios automáticos.

SSH se considerará solo si el propietario necesita automatización posterior y autoriza una ventana de mantenimiento separada del ensayo SQL. Control por VirtualBox se reconsiderará si la inspección manual demuestra capacidades existentes y un método de autenticación permitido; no se activa como alternativa silenciosa.

## 10. Cambios que requieren autorización

| Cambio potencial | Motivo de autorización separada |
| --- | --- |
| Retirar, limitar o sustituir la carpeta global `sharexd` | Recurso escribible y de alcance global; posible impacto en otras VMs. No se ejecuta una eliminación global para corregir solo este laboratorio |
| Ampliar disco/partición/filesystem o modificar snapshots | Cambia almacenamiento y cadena de snapshots; primero medir espacio y revisar riesgo |
| Instalar/reparar Node, cambiar PATH, permisos o enlaces | Node todavía no diagnosticado; distinguir instalación existente de resolución incorrecta |
| Completar PHP/Composer/MySQL/nftables o directorios | Paquetes/configuración no comprobados; instalar MySQL puede inicializar datadir/tablas internas |
| Habilitar SSH/NIC/forwards/host-only/NAT/GA/clipboard/shares | Abre canales nuevos y cambia el aislamiento; no autorizado en LAB-02A |
| Acceso automatizado autenticado al invitado | No hay canal demostrado ni manejo de credenciales autorizado |
| Crear cuentas/esquemas SQL, grants, DDL, fixtures, migraciones o tests integrados | Otra fase con destino sintético explícito y guardas comprobadas; nunca bases Windows |
| Adaptar bootstrap o capacidades H03/H06 | Código prospectivo posterior revisado. No cambiar flags empresariales, scripts históricos o R01 |

No se solicita una contraseña para completar este informe. Tampoco se afirma que la ausencia de una carpeta montada, un flag testing o el nombre del usuario garantice separación efectiva.

## 11. Plan para preparar LAB-03 y preservación

LAB-03 puede prepararse después de recoger evidencia manual, sin acceder a las bases históricas:

1. Cerrar la ficha real del invitado: Debian/arquitectura, versiones/módulos, Node por usuario, MySQL instalado o pendiente, espacio, usuarios/grupos/capabilities/ACL, interfaces/rutas/listeners/nftables y montajes.
2. Definir y autorizar la resolución del share global. Acreditar aislamiento tanto en VBox como dentro de Debian; no declarar LAB-03 listo mientras subsista ese bloqueo.
3. Elegir acceso A o autorizar una ventana de mantenimiento alternativa. Mantener ensayo SQL offline y cualquier acceso temporal separado de su ejecución.
4. Resolver solo faltantes demostrados con autorizaciones concretas. Conservar snapshots actuales y no restaurarlos para «volver a una base limpia» sin autorización y repetición del preflight.
5. Revisar de nuevo la lista positiva LAB-01 contra el código que se decida transferir; sus 423 archivos son candidatos de otra fecha, con exclusiones de privacidad y hashes que no deben regenerarse ciegamente. No transferir todavía código/dependencias/evidencias por la carpeta global.
6. Diseñar un perfil de provisión SQL independiente, nuevo esquema/cuenta y bootstrap Linux, sin nombres protegidos ni credenciales de Windows. Elegir DDL/fixtures sintéticos revisados; autorización de creación y ejecución SQL vendrá aparte.
7. Mantener H03/H06 prospectivos cerrados, R01 HTTP cerrado y AC-05 sin nuevas decisiones económicas. El diagnóstico de acceso no activa ramas ni autoriza pruebas.

**Archivo creado en LAB-02A:** únicamente `docs/LAB_02A_RECONOCIMIENTO_VM.md`. No se modificaron LAB-00/LAB-01, manifiestos/hashes anteriores, scripts de pruebas, servicios funcionales, configuración del ERP o migraciones. Los archivos documentales previos sin seguimiento se conservaron.

No se inició, detuvo, reinició o restauró la VM; no se habilitaron conexiones, Guest Additions o recursos compartidos. No se solicitaron/almacenaron contraseñas ni se ejecutaron SQL, respaldos, restauraciones, suites, instalaciones, modificaciones de Laragon/firewall Windows o Git de escritura. Las bases `salon_erp`, `salon_erp_test` y `salon_erp_bootstrap_check` no fueron conectadas ni modificadas. Se detiene la intervención tras este reconocimiento y procedimiento manual.
