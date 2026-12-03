# LAB-02B — Verificación del invitado y preparación de automatización

Fecha: 2 de diciembre de 2026. **Artefactos preparados; diagnóstico Debian NO ejecutado.**

Referencias: [LAB-02A](LAB_02A_RECONOCIMIENTO_VM.md), [LAB-01](LAB_01_PREPARACION_DEBIAN.md), [LAB-00](LAB_00_COMPATIBILIDAD_DEBIAN.md) y `AGENTS.md`.

## 1. Resultado y límites

Se consultó únicamente configuración de VirtualBox y ayuda de su CLI. **El registro global `sharexd` todavía existe**. No se investigaron sus archivos, contenido, historia o utilización; no se comprobó siquiera la existencia de la carpeta del host. No se retiró el registro ni se modificó ninguna VM.

Se prepararon un Bash de lectura, una plantilla sin secretos y la lista de requisitos LAB-03. No se arrancó Debian ni se abrió un canal remoto. PHP, Composer, Node/npm, MySQL, cuentas, espacio, permisos, red y firewall internos continúan **pendientes de salidas reales**. La declaración del propietario de que eliminó el recurso temporal se conserva; la comprobación de VirtualBox distingue la carpeta de su registro.

No se ejecutaron SQL, Artisan, PDO, migraciones, seeders, restauraciones, respaldos, builds, suites, instalaciones, cambios de Windows/Laragon o Git de escritura. H03/H06/R01, migraciones y scripts históricos permanecen intactos.

## 2. Comprobaciones realizadas desde Windows

Identidad consultada: `lab-debian`, UUID `c96090ae-c39e-4601-b481-753ffe8364b5`. La consulta `showvminfo --machinereadable` se filtró para mostrar solo identidad/estado/NIC/canales/comparticiones; no se abrieron discos ni archivos privados de VirtualBox.

| Control | Resultado actual comprobado |
| --- | --- |
| VM | `lab-debian`, UUID esperado |
| Estado | `poweroff` |
| NIC 1–8 | `none` |
| Clipboard / transferencia por clipboard | `disabled` / `off` |
| Arrastrar/soltar / VRDE | `disabled` / `off` |
| Compartición | `SharedFolderNameGlobalMapping1="sharexd"` |
| Sintaxis de retirada | Ayuda local confirma `sharedfolder remove <global | uuid | vmname> --name=...` |

Los 2 vCPU/4 GiB, disco lógico de 26 GiB y dos snapshots son antecedentes LAB-02A; no se repitieron consultas de discos/snapshots en LAB-02B. Ninguna configuración del host acredita por sí sola el estado interno del invitado.

### Registro global pendiente: acción manual mínima

**Comando propuesto, NO ejecutado**, para retirar solamente ese registro:

```powershell
& 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' sharedfolder remove global --name=sharexd
```

El comando no elimina archivos de la carpeta ni modifica las configuraciones particulares de otras VMs. Al tratarse de un registro global, su disponibilidad deja de anunciarse a las VMs que lo heredaban; no sería correcto prometer que ese efecto global no existe. No se proponen modificaciones por VM, borrado de directorios o retirada de otros registros. La instrucción de este alcance es **informar el comando**, no ejecutarlo automáticamente.

Comprobación posterior de lectura para el propietario:

```powershell
$lab02VmInfo = & 'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe' showvminfo 'c96090ae-c39e-4601-b481-753ffe8364b5' --machinereadable
if ($LASTEXITCODE -ne 0) { throw 'Consulta VirtualBox fallida; no se puede cerrar el registro.' }
$lab02VmInfo | Select-String '^SharedFolderNameGlobalMapping[0-9]+="sharexd"$'
```

Con consulta exitosa y sin esa entrada se podrá **cerrar este hallazgo registral**, sin investigar la carpeta. Eso no certifica todavía el resto del aislamiento. Si la entrada permanece, registrar el error; no ampliar la retirada a otras comparticiones o máquinas. No iniciar la VM o restaurar snapshots para resolverlo.

## 3. Artefactos entregados

| Archivo | Uso |
| --- | --- |
| [lab02b/diagnostico-invitado.sh](lab02b/diagnostico-invitado.sh) | Diagnóstico local de lectura, Bash 4+ y herramientas de Debian, sin elevación automática |
| [lab02b/RESULTADOS_PLANTILLA.md](lab02b/RESULTADOS_PLANTILLA.md) | Registro manual de resultados; Debian comienza como NO EJECUTADO/PENDIENTE |
| [lab02b/LAB03_REQUISITOS_PENDIENTES.md](lab02b/LAB03_REQUISITOS_PENDIENTES.md) | Lista de pendientes y autorizaciones separadas |
| Este informe | Evidencia Windows, operación manual propuesta, límites y plan A/B |

SHA-256 del Bash revisado en esta entrega:

```text
023af51f3fd7e5270b8ceb6b3ebc66580da2c6c46e5e04e7f788415e94e6acb8
```

El propietario debe cotejar ese hash por un canal revisado y leer el archivo antes de ejecutarlo. Una conversión de finales de línea o cualquier edición cambia la huella: detenerse y revisar, no ejecutar ciegamente ni regenerar el hash para ocultar diferencias. El archivo se entrega con saltos LF; no requiere `chmod +x`, se invoca expresamente con Bash.

No se transfirió ninguno de estos archivos a Debian ni se creó ISO/USB/ZIP. Los metadatos LAB-01 no se regeneraron para añadir artefactos: una futura transferencia necesita una lista específica aprobada.

## 4. Seguridad y funcionamiento del diagnóstico

El Bash realiza consultas de metadatos y versiones, conserva salidas intermedias en memoria y escribe exclusivamente su resultado en consola. No crea archivos temporales o informes, cambia permisos, aplica reglas, instala paquetes, monta recursos o modifica servicios. Es idempotente respecto del estado que inspecciona; resultados pueden variar si el sistema cambia.

Controles concretos:

- No contiene llamadas a sudo, su, SSH, curl, wget, ping, nc, Artisan, PDO, conexiones SQL o intérpretes de migraciones/seeders.
- Las cuentas se consultan en registros **locales**, seleccionando únicamente `lab-salon` y `labrunner`, UID/GID y sus membresías. No se usa NSS remoto, se lee shadow o se imprimen miembros de otros usuarios, hogares o archivos de autenticación secretos.
- No imprime el entorno ni historiales. PATH se fija **solo para el proceso** a prefijos del sistema; no modifica perfiles o PATH persistente. Busca PHP/Composer también en `/usr/local/bin` y Node en prefijos de sistema y `/opt/node-*`.
- Los candidatos de herramientas ejecutadas se contrastan por dueño numérico root/administrador local, permisos y ancestros; se rechazan escritura de grupo/otros y setuid/setgid en el ejecutable. Es un control de metadatos, **no una firma criptográfica de los binarios**. La procedencia requiere el acta de adquisición.
- PHP se consulta sin aplicación, con preload CLI y prepend/append desactivados. Se enumeran módulos sin instanciar PDO. Composer se consulta sin plugins/scripts/proyecto y con directorios de configuración/cache anulados, auth vacío y red deshabilitada; no se instala ni se escribe configuración.
- Node se consulta sin `NODE_OPTIONS`/`NODE_PATH`; npm se ejecuta con ese Node absoluto, sin configuración de usuario/global, cache, auditoría o comprobador de actualizaciones. No se invocan scripts npm.
- `mysqld` se invoca únicamente con `--no-defaults --version`; el cliente usa `--no-defaults --no-login-paths --version`. No se conectan, no se leen login paths y no se inicia el servidor.
- Se consultan unidades con `systemctl show` por bus local, campos de estado únicamente, sin logs o argumentos de procesos. Los listeners se imprimen como familia/endpoint numérico local, sin usuarios, procesos o peers.
- Montajes/discos se resumen por tipos/tamaños, sin abrir datos. De `/srv/salon-lab` se consulta solo existencia, enlaces, permisos y propietarios numéricos; no se recorren sus archivos. Ningún respaldo, catálogo o registro empresarial se abre.
- nftables se consulta por netlink local. El JSON no se imprime: si Python 3 está instalado, se resume aislado con cantidades/hook/política, sin comentarios, UID de reglas o contenidos potencialmente sensibles. Sin permiso o parser, queda pendiente; no hay elevación.
- No se envían paquetes/probes de red, ni siquiera al MySQL del invitado. Las consultas de interfaces/rutas/listeners/reglas son locales.

No es un mecanismo para ejecutar código en un SO hostil ni una sandbox para programas comprometidos. Se presupone el Debian de laboratorio con herramientas de procedencia revisada; el script no certifica esa procedencia solo por permisos. No correrlo como root para ocultar denegaciones de acceso del runner.

## 5. Cobertura y criterios de resultado

| Área | Comprobación automática local | Límites / clasificación |
| --- | --- | --- |
| Distribución | ID Debian, VERSION_ID 13 y x86_64 | Diferente perfil: BLOQUEADO |
| Discos/espacio | Tipos/tamaños y bytes libres/uso de `/`, `/opt`, `/srv` | Menos de 5 GiB libres o uso >=90 %: BLOQUEADO como umbral preventivo de laboratorio. No es un requisito económico ni una medición de necesidades; otro espacio sigue pendiente de dimensionamiento |
| PHP | Versión 8.4 y módulos requeridos de LAB-01 | Módulo ausente: BLOQUEADO; consulta imposible: FALLO/PENDIENTE según caso |
| Composer | Versión 2 en consulta aislada | Consulta no concluyente: PENDIENTE, no instalar por suposición |
| Node/npm | Binarios existentes, incluidos `/opt`; versión 24 y npm asociado | Versión distinta: BLOQUEADO. Ausencia en prefijos revisados no prueba ausencia global. Firmas/ACL y PATH original: PENDIENTE |
| MySQL | Binarios, registro de paquetes y unidades | No acredita servidor ejecutándose, identidad SQL, datadir, grants o esquema. MariaDB detectado: BLOQUEADO |
| Cuentas | Presencia local, UID/GID, membresías de las dos cuentas | Identidad runner root/grupo amplio: BLOQUEADO; sudo/ACL/elevación no descartados: PENDIENTE |
| Capabilities | CapEff de la sesión cuando ejecuta labrunner | Otro contexto no acredita las capacidades efectivas del runner |
| Red | Interfaces, rutas IPv4/IPv6 y posibilidad de consultar reglas | Otro enlace/ruta no-loopback: BLOQUEADO. Revisión completa de policy routing: PENDIENTE |
| Montajes | Tipos compartidos/red/FUSE | Detectados: BLOQUEADO; ausencia de tipos conocidos no descarta bind mounts o registro VBox |
| Puertos | Endpoints TCP/UDP locales numéricos | Wildcard/no-loopback/formato no reconocido: BLOQUEADO; no interpreta procesos ni abre puertos |
| nftables | Legibilidad y resumen de hooks inet input/output/forward con DROP | Perfil no acreditado: BLOQUEADO; políticas presentes aún requieren revisión de excepciones/prioridades. No leer reglas no equivale a aprobarlas |
| Directorios | Metadatos y, como runner, prueba de acceso de escritura sin escribir | Manifiestos escribibles: BLOQUEADO; falta/régimen de permisos distinto: PENDIENTE |

`APROBADO` acredita **solo la comprobación nombrada**. Por ejemplo, «paquete instalado» no significa servidor seguro; «paquete opcional ausente» no exige instalarlo. Node/npm desde tar pueden ser válidos sin paquetes homónimos. No se deben interpretar pendientes de paquetes o consultas como una orden de instalación.

Estados y códigos:

| Estado | Significado |
| --- | --- |
| APROBADO | Evidencia obtenida que satisface esa condición local acotada |
| PENDIENTE | Falta permiso/herramienta/contexto o se requiere revisión humana; no se da por cumplido |
| BLOQUEADO | Dato observado incompatible con el perfil previsto o condición esencial no acreditada |
| FALLO | Consulta/interpretación que debía producir evidencia no pudo completarse |

Salida 1 si hay FALLO, 2 si hay BLOQUEADO sin FALLO, 3 si solo quedan PENDIENTE, 64 si recibe argumentos; 0 se reserva a ausencia de esas incidencias. Esta versión deja intencionadamente pendientes la revisión de elevación, aislamiento del host e identidad SQL: **un sistema aparentemente correcto puede terminar con 3 y no es una instalación fallida**. Siempre se conserva la lista completa, aunque el código de salida refleje la prioridad de una categoría.

## 6. Ejecución manual mínima, todavía no realizada

### Colocar el archivo

En este alcance no hay un canal remoto o de transferencia habilitado. No usar `sharexd`, clipboard, Guest Additions, SSH o NAT para ahorrar intervención. El registro global pendiente no se convierte en un medio aprobado.

Propuesta para autorización posterior: un medio offline de solo lectura con **este script y su huella**, revisado y adjuntado manualmente por el propietario, sin datos empresariales. No se creó/adjuntó/montó ningún medio; ese paso también requiere aprobación. Alternativamente, el propietario puede usar un mecanismo ya autorizado que pueda demostrar, sin introducirlo silenciosamente aquí.

### Revisar y ejecutar una vez

Con el archivo local ya entregado por un medio autorizado, el propietario abre su consola y una sesión `labrunner`. Cambiar la ruta de ejemplo por la real revisada; no requiere conocer `LAB_NODE_VERSION`:

```sh
# Propuestos: no ejecutados en Debian por LAB-02B.
sha256sum /ruta/revisada/diagnostico-invitado.sh
less /ruta/revisada/diagnostico-invitado.sh
bash --noprofile --norc -p /ruta/revisada/diagnostico-invitado.sh
printf 'diagnostico_exit=%s\n' "$?"
```

Leer/cotejar antes de ejecutar. Si no existe `less`, usar el lector local ya disponible; no instalarlo para continuar. `-p` impide importar funciones/opciones de shell y BASH_ENV/ENV heredados: **no concede root**. El script no acepta argumentos y no necesita una contraseña. No proponer `chmod`, instalación o ejecución bajo sudo como parte del bloque.

El archivo no guarda un informe: el propietario puede completar la plantilla con la salida no secreta. No habilitar portapapeles ni shares para devolver resultados. No se exige entregar una sesión completa o un historial. Repetir el script con el mismo estado no debe cambiarlo.

Si hay consultas administrativas pendientes, una ejecución opcional en una **sesión administrativa local ya autorizada** puede obtener metadatos adicionales, sin pedir contraseñas al script. Esa salida no sustituye la ejecución como labrunner. Aun como root habrá comprobaciones humanas pendientes; no convertirlas en aprobadas por elevar el contexto.

Para distinguir únicamente resolución interactiva de Node, el propietario puede realizar después, en su sesión normal, `command -v node` y `command -v npm`; no volcar el PATH completo ni modificarlo. Una instalación funcional bajo `/opt` con resolución interactiva ausente es un problema de accesibilidad a estudiar, no prueba de que deba reinstalarse.

## 7. Antecedente Node

LAB-02A documentó dos causas que no equivalen a una instalación fallida: `LAB_NODE_VERSION` no persistida entre sesiones y la ruta de verificación LAB-01 sin sufijo `-linux-x64`. El diagnóstico no depende de esa variable y busca directorios reales `/opt/node-*`, ambos formatos de nombre incluidos.

No elige un parche nuevo, descarga tar, crea enlaces o corrige PATH. Si encuentra varias versiones, las informa y marca las incompatibles para revisión. Si los permisos o la procedencia no permiten consultar un candidato con confianza, no lo ejecuta. Si npm no puede consultarse con su Node absoluto, queda pendiente; no activa una reinstalación automática.

LAB-00/LAB-01 no se editaron y no se alteraron sus manifiestos/hashes para incorporar estas observaciones.

## 8. Dos niveles de automatización futura

| Nivel | Diseño | Condiciones y límites |
| --- | --- | --- |
| **A: reconocimiento y preparación** | Diagnóstico revisado, ejecutado manualmente en Debian; después, si se autorizan, scripts de dependencias separados, con versiones/orígenes y efectos revisados | Este Bash solo reconoce; no contiene un modo install/repair. Cualquier adquisición/instalación se realiza en otra ventana aprobada, separada de los ensayos SQL offline. Sin canales remotos nuevos |
| **B: runner SQL exclusivo** | Bootstrap Linux independiente, usuario runtime restringido, destino MySQL local sintético y un esquema permitido por run; pruebas seleccionadas y verificaciones de rollback/concurrencia | Solo después de aislamiento probado y autorización explícita de provisión/DDL/DML/fixtures/pruebas. Sin cuentas de provisión en el runner, bases Windows, credenciales reales o bootstrap histórico |

No se implementó ni ejecutó el runner B. No se instaló Codex en Debian ni se habilitó SSH/Guest Additions/NAT/host-only/clipboard/shares. Las guardas H03/H06 y R01 no se activan para facilitar la automatización.

## 9. Plantilla y requisitos LAB-03

La [plantilla de resultados](lab02b/RESULTADOS_PLANTILLA.md) registra las consultas Windows efectuadas y mantiene **todas** las casillas Debian pendientes. No contiene resultados inventados. Recibir y revisar esa salida es requisito para cualquier afirmación sobre las herramientas o el aislamiento del invitado.

La [lista LAB-03](lab02b/LAB03_REQUISITOS_PENDIENTES.md) incluye: cierre registral de sharexd, entrega autorizada del script, ejecución manual, permisos efectivos, espacio, red/firewall, versiones/procedencia, revisión de transferencia del ERP y diseño de bootstrap/DDL/fixtures sintéticos. Las autorizaciones SQL y de pruebas permanecen separadas de este diagnóstico.

Un código de salida o un resumen de memoria no demuestra serialización InnoDB, atomicidad, identidad SQL o imposibilidad de acceso a Windows por todos los canales. Esas garantías exigen la evidencia de su fase correspondiente.

## 10. Verificaciones de artefactos realizadas y preservación

Se ejecutó únicamente **validación sintáctica Bash `-n` desde el Bash de Git existente en Windows**, con perfiles y arranque de entorno desactivados. No se ejecutó el cuerpo del diagnóstico en Windows ni en la VM. Esta validación comprueba sintaxis; no prueba disponibilidad de herramientas, resultados Debian o ausencia de efectos de binarios externos.

Se revisaron estáticamente las llamadas del archivo y se calculó su SHA-256. No hay pruebas ERP, conexiones o ejecución remota detrás de estos resultados. No se afirma un diagnóstico real del invitado hasta recibir sus salidas.

Archivos nuevos de LAB-02B: este informe y los tres artefactos de `docs/lab02b/` enumerados arriba. Los archivos previos sin seguimiento de LAB-00/01/02A se conservaron. No se alteraron archivos funcionales, migraciones, perfiles de prueba o evidencia AC-04/AC-05. No se accedió a las bases protegidas ni a su SQL; no se solicitaron o almacenaron contraseñas.

**Cierre:** artefactos preparados; registro global aún pendiente de retirada manual y verificación; Debian pendiente de ejecución manual. Se detiene LAB-02B sin iniciar LAB-03 ni aplicar cambios.
