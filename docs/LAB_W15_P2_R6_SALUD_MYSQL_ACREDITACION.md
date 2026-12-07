# LAB-W15-P2-R6 — Preservación y acreditación de salud MySQL

Fecha: 2026-12-06. Corrida **`P2R6-96112116DAF7436EBA4D3363B4AF3D9D`**.

**Dictamen: NO-GO para solicitar instalación estructural como entorno sano.** Se realizó un único arranque, se acreditaron el canal y las dependencias PHP, y se conservaron nueve checkpoints reales. El colector dejó de publicar al entrar en `PROCESS`; no llegó su acuse final dentro de 90 segundos. No se acreditaron endpoint ni identidad SQL y no se abrió PDO.

**Estado final observado: VM `running`, ocho NIC deshabilitadas, UART anterior conservado.** No se solicitó apagado: había un comando incierto y no se acreditó que el huésped continuara sano y respondiendo. Se cerró el cliente de mantenimiento, sin repetir comandos, reset o fuerza. La terminación del PHP diagnóstico en el huésped queda sin confirmar. Una intervención adicional de recuperación requiere autorización independiente.

**Arranques R6: 1. Órdenes de apagado: 0. DDL: 0/178. DML, GRANT/REVOKE, ALTER USER, reinicios manuales de MySQL y operaciones comerciales: 0.**

## 1. Preservación en frío y preflight

La primera lectura fresca encontró `poweroff`, con transición anterior a las 09:43:36 UTC. Se verificaron UUID VM **`54302c6b-b278-4411-aa44-07b6283e9a90`**, nombre **`salon-demo-w15-p0`**, VDI **`a0b32a29-412d-4054-ab7f-725b0b3de13b`**, rutas sin redirecciones y ausencia de procesos ejecutores vinculados al UUID.

Se confirmaron ocho NIC `none`, sin ISO, compartidos o puertos publicados. Se conservaron 2 vCPU, 3072 MiB RAM y el backend UART existente; R6 no ejecutó `modifyvm`. El ejecutable VirtualBox coincide con SHA-256 `8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456`.

El host tenía **49.274.331.136 bytes libres** en E: —aproximadamente 45,89 GiB— y el VDI medía **2.459.959.296 bytes** —aproximadamente 2,29 GiB—. Se calculó el hash de la configuración original para identificarla; no se copió su archivo. [Preflight real](lab-w15-p2-r6/host-preflight.json), [metadata de la VM](lab-w15-p2-r6/vm-preflight.txt).

**Copia en frío omitida:** no existe autorización específica del propietario para copiar VDI/configuración. R6 no interpretó el permiso de diagnóstico como autorización de copia. No se leyó el VDI completo para calcular un hash, montarlo, repararlo o restaurarlo. La disponibilidad de espacio no sustituye el consentimiento requerido. [Alcance registrado](lab-w15-p2-r6/authorization.json).

Se estableció una línea base de **1.168 archivos anteriores**, incluyendo P0–R5, fuentes financieras, migraciones, configuración y AGENTS. El perfil conserva SHA-256 `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91` y el manifiesto lógico `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3`.

## 2. Colector y pruebas offline

Se crearon archivos R6 nuevos a partir de las fuentes conservadas; no se modificaron los colectores ni evidencias anteriores. El lector R6:

- Comprueba explícitamente versión PHP, POSIX, funciones necesarias, PDO y pdo_mysql; no llama a ctype.
- Maneja PID ausente, ilegible, inválido o truncado; valida MainPID por separado.
- Emite y decodifica checkpoints incrementales, escritos inmediatamente en archivos distintos del host. El resultado final no es la única evidencia.
- Utiliza un catálogo cerrado de lecturas OS/servicio, y un programa SELECT/SHOW separado condicionado a proceso/endpoint acreditados y revisión de salud.
- Conserva límites de tamaño/memoria y presupuestos cooperativos por sonda. No promete interrumpir I/O bloqueado dentro del kernel.
- No añade comandos tras un acuse incierto. SQL y apagado tienen revisiones separadas antes de ejecutar sus respectivas etapas.

Pasaron **71 aserciones offline del canal**, **94 del lector/orquestación/identidad de proceso** y **12 del decodificador incremental real**. Los tests PHP usaron 8.3.30 Windows con ausencia simulada de funciones y dobles explícitos de sondas/reloj; no se presentan como pruebas Linux/MySQL. Se validó también la sintaxis PHP y el AST PowerShell. [Resultados](lab-w15-p2-r6/collector-selftest.json), [canal](lab-w15-p2-r6/offline-selftest.json), [decodificador](lab-w15-p2-r6/frame-selftest.json).

Se sellaron las fuentes efectivas antes del arranque y se comprobó en memoria la huella del programa transferido antes de ejecutarlo. No se transfirió el instalador ERP. [Contrato de lanzamiento](lab-w15-p2-r6/launch-contract.json).

## 3. Arranque y canal reales

Se emitió un único `startvm` headless para el UUID autorizado. VirtualBox registra `running` desde **10:04:27.056 UTC**. No se habilitó red, Guest Control o recursos compartidos.

El servidor del pipe se acreditó nuevamente por PID **11276**, ejecutable y cadena de parentesco **11276 → 11776 → 2716 → 9652**, vinculada a W15; el último proceso es el servicio de control VirtualBox potencialmente compartido. No se reutilizó ningún PID previo como prueba y no se actuó sobre procesos ajenos. [Identidad del canal](lab-w15-p2-r6/maintenance-channel.json).

La autenticación terminó correctamente y pasaron **11 comprobaciones reales del transporte**: TTY/Base64, códigos 0/1, LF/CRLF y rechazos de eco, otra corrida, duplicados, Base64 inválido y respuestas incompletas/ausentes. No se conservaron credenciales ni transcripciones de autenticación. Los timeouts deliberados de esas pruebas no son el fallo posterior del colector. [Pruebas reales](lab-w15-p2-r6/channel-live-proof.json).

El comando PHP efectivo fue:

```text
/usr/bin/php8.3 -n -d extension=posix.so -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so
```

## 4. Evidencia OS y dependencias acreditadas

Llegaron **nueve frames: STARTED y ocho sondas completas**, conservados aun sin resultado final.

| Sonda | Resultado real |
| --- | --- |
| ENV | PHP **8.3.37**, POSIX y funciones requeridas disponibles, PDO/mysqlnd/pdo_mysql cargados |
| Identidad OS | `salon-w15`, UID efectivo **0**, Debian GNU/Linux **12 bookworm** |
| Kernel | `6.1.0-57-amd64`, Debian `6.1.192-3`, PREEMPT_DYNAMIC |
| Boot ID | `91453055-e08e-4718-a51d-50bcc82ccb0f` |
| Uptime de la muestra | **95,19 s** |
| Carga | **3,74 / 1,15 / 0,40** |
| Memoria | Total 3.043.328 KiB; disponible 2.403.512 KiB; swap 0 |
| Red del huésped | Solo `lo`, 127.0.0.1/8 y ::1/128 |
| Almacenamiento observado | `/dev/sda1`, 20 GiB, 1,8 GiB usados, unos 17 GiB libres, raíz al 10 % |

Las sondas CPU y virtualización también quedaron publicadas. Estos resultados no son mediciones posteriores al bloqueo ni una garantía de salud del kernel. [ENV](lab-w15-p2-r6/HEALTH-FRAME2.json), [OS y recursos](lab-w15-p2-r6/HEALTH-FRAME3.json), [CPU](lab-w15-p2-r6/HEALTH-FRAME4.json), [virtualización](lab-w15-p2-r6/HEALTH-FRAME5.json), [red](lab-w15-p2-r6/HEALTH-FRAME6.json), [disco](lab-w15-p2-r6/HEALTH-FRAME7.json).

## 5. Servicio MySQL observado y etapa pendiente

La lectura `systemctl show w15-mysql.service` respondió con código 0:

```text
MainPID=380
Result=success
ExecMainStatus=0
User=mysql-w15
PrivateNetwork=yes
ActiveState=active
SubState=running
TimeoutStopUSec=1min 30s
ExecStart=/usr/sbin/mysqld --defaults-file=/etc/w15/mysql.cnf
```

El `ExecStart` registrado indica inicio del proceso a las 10:05:59 UTC. Es evidencia fresca de **propiedades systemd**, no disponibilidad ni identidad completa de MySQL. No se puede equiparar `active/running` con servidor listo. [Checkpoint del servicio](lab-w15-p2-r6/HEALTH-FRAME8.json).

El lector encontró **ausente** `/run/w15-mysql/mysqld.pid`. Informó `READ_FAILED`, `pid=null`, MainPID 380 y `FILE_NOT_USABLE`, sin `trim(false)`, PID inventado o conclusión de servicio detenido. [Checkpoint PID](lab-w15-p2-r6/HEALTH-FRAME9.json).

Después correspondía la sonda **PROCESS**, que agrupa lectura de ejecutable, cmdline/status/namespace de `/proc/380` y hashes del binario/configuración. No se recibió su checkpoint. El último frame no permite determinar qué sublectura quedó pendiente, si el proceso avanzó posteriormente o si el silencio fue causado por el kernel, el worker o el transporte. No se atribuye específicamente a `hash_file`, MySQL o VirtualBox.

Se ejecutó el programa a las **10:06:34.508 UTC**. A las **10:08:04.787 UTC**, tras unos 90 s sin acuse completo, el host registró:

```text
R6 missing/incomplete acknowledgement HEALTH_ACK
```

No se reenvió el programa ni se encolaron nuevos comandos en esa consola. El límite global entre sondas no puede interrumpir una sonda nativa que no retorna; este límite técnico permanece abierto. [Journal de comandos](lab-w15-p2-r6/commands.jsonl), [error principal](lab-w15-p2-r6/host-error.json).

## 6. Logs, journald e InnoDB

La captura de solo lectura durante el arranque volvió a mostrar, aproximadamente a los 82,96 s de uptime, el aviso de journald sobre `.../user-1000.journal` **corrupto o no cerrado limpiamente**, con renombrado/reemplazo automático. No se introdujo teclado ni se reparó ningún archivo en R6. Este aviso no demuestra corrupción de InnoDB. [Captura](lab-w15-p2-r6/boot-observation.png).

Las sondas journal/kernel, advertencias de boot, jobs, estado global systemd, paquetes y runtime log MySQL estaban después de PROCESS y **no se alcanzaron**. Por ello no se acredita ausencia de nuevos RCU stalls, soft lockups, errores de I/O, corrupción, problemas de permisos o recuperación InnoDB. Los antecedentes R2–R5 se preservan como históricos, no como logs de este boot.

El [extracto final de VirtualBox](lab-w15-p2-r6/VBox.log.final-bounded.txt) documenta el arranque y mensajes técnicos; no sustituye el journal Linux ni el error log MySQL. No se atribuye la causa al mensaje `VERR_CPUM_RAISE_GP_0`, NEM, Hyper-V o Guest Additions por su presencia.

## 7. SQL, esquema técnico y grants

**No se abrió PDO.** La puerta SQL no se alcanzó y no se creó decisión de continuación. La carga de la extensión pdo_mysql en ENV no constituye una conexión.

Quedan pendientes: versión/paquete MySQL efectivos, UUID, datadir real, SQL mode, esquema, cuentas/roles/grants, socket/listener, definición y fila `(1,42)` de `w15_technical_probe`, ausencia actual de ERP y diagnóstico InnoDB. Los valores **8.4.13**, **`cc899a60-f0a3-11f1-9888-73d7ddcd6aad`**, **`salon_demo_f1c`** y **`/var/lib/w15-mysql/`** siguen siendo expectativas P0 para esa validación, no resultados SQL nuevos de R6.

No hay SQLSTATE de instalación, consulta o integridad que presentar como aprobado. No se alteraron grants para facilitar acceso y no hubo transacciones PDO o named locks propios que cerrar.

## 8. Cierre y estado final

No se cumplió la condición para solicitar parada ordenada: se desconocía el estado final de una operación diagnóstica y no se acreditó un huésped sano y respondiendo. **No se envió `systemctl poweroff`, ACPI, reset, KILL o corte de energía.** Tampoco se restauró el TTY mediante otro comando en la consola incierta. La modificación temporal de terminal no alteró configuración persistente; su restauración no quedó confirmada.

Se cerró el cliente pipe y terminó el launcher. No se acredita que el PHP de observación del huésped haya finalizado: no hubo acuse. El mensaje secundario genérico del `finally`, “orderly shutdown unconfirmed”, **no significa que se hubiera solicitado apagado**; `single_request_issued=false` conserva el hecho real. [Registro de cierre](lab-w15-p2-r6/shutdown-observation.json).

La observación final a las **10:09:49 UTC** mantiene `running`, ocho NIC `none` y los ejecutores UUID-bound **2716, 11776 y 11276**. Se conservan el VDI y configuración existentes, sin nuevos comandos al huésped. [Estado final](lab-w15-p2-r6/vm-final.txt), [procesos y fecha](lab-w15-p2-r6/final-host.json).

**Nota de medición:** el campo heredado `power_actions_R6=0` de `final-host.json` describe únicamente ese observador final de solo lectura. El total de R6 es **un arranque y cero órdenes de apagado/reset/fuerza**; no se utiliza ese campo como contador global.

## 9. Preservación, bloqueos y dictamen

Se verificaron **1.168 archivos anteriores sin cambios**, incluida la entrega R5. No se modificaron código financiero, migraciones, manifiestos, credenciales, políticas DEC-12, flags o puertas empresariales. Solo se crearon fuentes/evidencias diagnósticas R6 y este documento. No se accedió a las bases protegidas, `salon_lab_core`, datadirs o discos de otros laboratorios, ni se operó Git en escritura.

Los efectos normales del arranque sobre logs/datadir no son preservación bit a bit del VDI. No existe copia en frío R6 por falta de autorización específica. Las filas históricas Windows y W11 C$37,50 no se releyeron; sus evidencias permanecen intactas. [Verificación final](lab-w15-p2-r6/verification.json).

| Criterio | Resultado R6 |
| --- | --- |
| Identidad VM/VDI y aislamiento | Acreditados |
| Dependencias PHP exactas | Acreditadas en Debian, sin ctype implícita |
| Evidencias incrementales | Acreditadas: nueve checkpoints conservados |
| Colector completo | No: PROCESS sin resultado/acuse en 90 s |
| Proceso, endpoint e identidad SQL MySQL | No acreditados completamente |
| Integridad InnoDB y tabla técnica | No comprobadas |
| Ausencia de nuevos stalls graves | No comprobada |
| Cierre estable MySQL/VM | No acreditado; no solicitado ante operación incierta |

**NO-GO.** La dependencia concreta pendiente es recuperar un estado operativo observable y descomponer PROCESS en sondas con checkpoints más finos, recogiendo los logs antes de lecturas susceptibles de bloquear. Esto es propuesta de diagnóstico posterior, no una corrección ejecutada para hacer pasar R6. Hace falta reconciliar el estado del PHP pendiente y del huésped antes de otra observación o cierre; cualquier recuperación excepcional requiere autorización nueva.

No se ejecutan las 178 sentencias, P2 estructural, P3/P4/P5, H03, H04-B o H06. R6 termina aquí, con el fallo y los resultados parciales conservados.
