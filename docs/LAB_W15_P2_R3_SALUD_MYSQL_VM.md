# LAB-W15-P2-R3 — Diagnóstico no destructivo de salud MySQL/VM

Fecha: 2026-12-06. Corrida **`P2R3-7816F10B10E04ABD9740D887962AC16C`**.

**Dictamen: NO-GO para solicitar la reanudación DDL como entorno acreditado.** El canal funcionó, pero el colector abortó por una dependencia PHP no cargada antes de publicar la observación del servicio. No hubo conexión PDO ni lectura SQL fresca. No se puede certificar disponibilidad, integridad ni parada limpia de MySQL.

**Bloqueo de cierre: la VM continuaba `running` al terminar la espera acotada de 600 segundos.** El cliente del canal se cerró; el UART temporal no pudo retirarse mediante el cierre previsto al no alcanzarse `poweroff`. No se realizaron acciones adicionales sobre la VM. El último estado verificado conserva ocho NIC deshabilitadas, ISO ausentes y ausencia de compartidos/publicaciones. Se requiere autorización independiente para otra intervención de cierre.

**DDL: 0/178. DML: 0. GRANT/REVOKE: 0. ALTER USER: 0. Reinicios, arranques manuales o reparaciones de MySQL: 0.** La única solicitud de apagado fue `sudo -n /bin/systemctl poweroff --no-block`, con acuse 0. No se ejecutó el instalador ni se transfirió a la VM.

## 1. Alcance, identidad y preflight

Se aplicó exclusivamente la autorización R3: observación del huésped y lecturas SELECT/SHOW condicionadas a acreditar el proceso y su endpoint. Las autorizaciones DDL anteriores no se reutilizaron. [Alcance registrado](lab-w15-p2-r3/authorization.json).

Se verificaron antes del arranque el UUID y nombre de la VM, el VDI esperado, directorios sin redirecciones, hash de VirtualBox, ocho NIC `none`, ausencia de ISO, compartidos y publicaciones, y estado inicial `poweroff`/UART cerrado. Se acreditó el proceso servidor del pipe y su parentesco VirtualBox con la VM autorizada; no se inició ninguna otra VM. [Estado inicial](lab-w15-p2-r3/vm-before.txt), [canal y procesos](lab-w15-p2-r3/maintenance-channel.json).

| Identidad | Resultado |
| --- | --- |
| VM | `salon-demo-w15-p0` |
| UUID VM | `54302c6b-b278-4411-aa44-07b6283e9a90`, verificado por VirtualBox |
| UUID VDI | `a0b32a29-412d-4054-ab7f-725b0b3de13b`, verificado |
| MySQL esperado | `8.4.13`, UUID `cc899a60-f0a3-11f1-9888-73d7ddcd6aad` |
| Destino SQL esperado | `salon_demo_f1c`, `/var/lib/w15-mysql/`, puerto 3317 en namespace privado |
| Identidad MySQL fresca | **No acreditada en R3** |

Los valores MySQL anteriores son expectativas P0, no resultados nuevos. Tampoco se acreditaron socket, listener, cuenta, roles o grants por SQL en R3.

Se recalcularon sin cambios el perfil observado SHA-256 `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91` y el manifiesto lógico `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3`. [Preflight y fuentes selladas](lab-w15-p2-r3/host-preflight.json), [contrato de lanzamiento](lab-w15-p2-r3/launch-contract.json).

## 2. Lector corregido y pruebas offline

El nuevo `r3PidRead()` distingue `READ_FAILED`, `INVALID_CONTENT` y `PARSED_UNVERIFIED`. Registra ruta y error, comprueba el tipo antes de `trim()`, no fabrica PID y nunca convierte el archivo por sí solo en autoridad. `r3PidCompare()` contrasta el archivo con MainPID/proceso acreditado: un archivo ausente o ilegible no equivale a servicio detenido; una discrepancia se informa como `STALE_OR_DIFFERENT`.

Las **18 aserciones iniciales aprobadas** ejercitaron el lector real con dobles explícitos de lectura/proceso: ausencia, ilegibilidad, contenido inválido, PID obsoleto, coincidencia y servicio acreditado con archivo no utilizable. Una lectura de archivo realmente ausente también se comprobó offline. No son pruebas del sistema de archivos Debian ni de MySQL. El canal/launcher aprobó **71 aserciones offline** adicionales. [Resultados PID](lab-w15-p2-r3/reader-selftest.json), [resultados del canal](lab-w15-p2-r3/offline-selftest.json).

## 3. Ejecución real y defecto del colector

Pasaron **11 comprobaciones reales del canal**: acuses, código 0/1, TTY capturado y validado mediante Base64, LF/CRLF, rechazo de eco, otra corrida, duplicados, Base64 inválido, respuesta incompleta y timeout. Las credenciales se utilizaron exclusivamente en memoria y no se conservaron transcripciones de autenticación. [Pruebas reales](lab-w15-p2-r3/channel-live-proof.json), [TTY](lab-w15-p2-r3/tty-capture.json).

El programa PHP de observación se transfirió únicamente en memoria, con comparación SHA-256 previa a ejecutarlo. La precondición de hostname `salon-w15` y UID efectivo 0 no falló. El colector comenzó a consultar OS, CPU, virtualización, red, almacenamiento y propiedades de systemd, pero abortó al interpretar MainPID:

```text
Error: Call to undefined function ctype_digit()
```

Se ejecutaba `/usr/bin/php8.3 -n -d extension=posix.so`; `ctype` no estaba cargada. Es un **fallo confirmado del arnés**, no un rechazo de MySQL ni evidencia de caída del servidor. La excepción se recibió como resultado tipado `HEALTH_ACK=3`, no como eco o timeout del transporte. [Resultado real](lab-w15-p2-r3/health-start.json), [error del launcher](lab-w15-p2-r3/host-error.json), [journal de comandos](lab-w15-p2-r3/commands.jsonl).

El colector acumulaba las observaciones en memoria y publicó únicamente la excepción al fallar. Los valores parciales anteriores no quedaron acreditados en el resultado; no se reconstruyen ni inventan. No llegó a comprobar el archivo PID real, hashes MySQL/configuración, `/proc` de MySQL, socket, listener o logs. El programa SELECT/SHOW no fue invocado y no se construyó PDO.

## 4. Corrección adicional preparada después de detenerse

Se conservó sin modificar la fuente que realmente se ejecutó y su sello. Se preparó **otro archivo**, `w15-p2-r3-health-candidate.php`, que sustituye `ctype_digit()` por el analizador PCRE estricto `r3SystemdPid()`. No cambia configuración, servicios ni MySQL. [Procedencia y hashes](lab-w15-p2-r3/offline-correction.json).

El candidato aprobó **31 aserciones offline**, incluidas las del lector y MainPID nulo, ausente, falso, inválido, fuera de rango y válido. Para reproducir la ausencia de la función en el PHP Windows se usó `-n -d disable_functions=ctype_digit`: `-n` por sí solo no la elimina en ese binario. La primera ejecución sin esa simulación falló en la comprobación del entorno de prueba; no se presenta como aprobada. No se repitió ningún comando de efecto incierto en el huésped ni se arrancó otra vez la VM para probar el candidato. Su ejecución real permanece pendiente. [Prueba y entorno del candidato](lab-w15-p2-r3/candidate-selftest.json).

## 5. Salud, recursos y logs: qué quedó pendiente

| Verificación solicitada | Estado acreditado en R3 |
| --- | --- |
| Debian/kernel, uptime, carga y memoria | Sin resultado publicado por el colector |
| Estado systemd/MainPID/parentesco MySQL | Sin resultado publicado |
| Ejecutable, datadir y namespace reales | No acreditados |
| Socket y listener autorizado | No acreditados |
| Identidad, grants, roles y SQL mode frescos | No consultados por SQL |
| Tabla técnica y fila `(1,42)` | No revalidadas |
| Ausencia de tablas ERP/F1b/F1c/durable | No revalidada por SQL |
| Journal actual/anterior y runtime log | El colector no alcanzó esa etapa |

Los RCU stalls, soft lockup y timeout de `w15-mysql.service` descritos en R2 conservan su evidencia original. No se deduce su causa ni se atribuyen a Hyper-V, NEM, Guest Additions, Linux o MySQL por asociación. Esta ejecución no produjo una medición de recursos que permita resolver esas hipótesis.

Se conservó un [extracto filtrado de las últimas 160 líneas del log VirtualBox](lab-w15-p2-r3/host-vbox-log-bounded.txt), leído únicamente en la carpeta de esta VM. Registra arranque y mensajes técnicos, incluido `VERR_CPUM_RAISE_GP_0`; no demuestra por sí solo una causa del bloqueo. El primer acceso sin elevación fue denegado; la lectura elevada posterior no cambió permisos ni configuración. Este extracto del host no sustituye `journalctl` o el runtime log MySQL del huésped.

## 6. Apagado y estado final

La solicitud única se registró a `2026-12-06T08:51:40.289Z`; su acuse fue 0. Se restauró el TTY original con acuse antes del apagado. Se mantuvo observación pasiva de consola y estado VirtualBox, sin ACPI adicional, repetición, reset, KILL o apagado forzado.

VirtualBox seguía en **`running` después de 600,038 segundos** de observación. La consola serie no aportó nuevos mensajes de kernel o del servicio durante esa espera; esto no permite descartar stalls ni demostrar una parada limpia. No se observó una terminación concreta de MySQL en R3. La causa del apagado no confirmado permanece desconocida.

Se cerró el cliente pipe y terminó el launcher con error. No se ejecutó la retirada del UART ni la comprobación final de registros de otras VMs, pues ambas estaban condicionadas a alcanzar `poweroff`. No se añadió una segunda orden de cierre para completar artificialmente el criterio. [Observación de apagado](lab-w15-p2-r3/shutdown-observation.json), [último estado de VM](lab-w15-p2-r3/vm-still-running.txt).

El último estado mantiene las ocho NIC `none`, los dos medios ópticos `none` y ningún compartido o puerto publicado. El UART temporal queda configurado en modo servidor; el cliente propio está cerrado. **No se declara cierre seguro completado.** Las acciones sobre la VM quedan detenidas conforme a la condición de R3; un nuevo acceso, apagado adicional o intervención distinta requiere autorización independiente.

## 7. Preservación, límites y dictamen

Se estableció una línea base de **1.068 archivos anteriores**, incluidos informes, evidencia, fuentes funcionales, migraciones y configuración. La [verificación final offline](lab-w15-p2-r3/verification.json) compara sus hashes y las fuentes selladas. No se sobrescribieron P0–R2, sus marcadores, el perfil ni el manifiesto aprobado.

No se accedió a las bases protegidas, `salon_lab_core`, datadirs Windows históricos, otras VMs o credenciales de otros laboratorios. No se utilizó `.env`, bootstrap empresarial, TestCase histórico, migrador ni Git en escritura. No se modificaron kernel, vCPU, Guest Additions, prioridades, servicios, timeouts o configuración MySQL. Los logs y efectos normales del ciclo de arranque/apagado no se presentan como disco inmutable bit a bit.

Las 742 filas históricas y la diferencia W11 C$37,50 no se releyeron; se preservaron sus evidencias. La fila técnica de la VM tampoco tiene nueva verificación SQL. No hubo conexiones PDO, transacciones SQL ni named locks propios que limpiar.

Resultados: **71 aserciones offline del canal y 18 del lector aprobadas; 11 comprobaciones reales del canal aprobadas; dos etapas reales bloqueadas** (colector y cierre). Las **31 aserciones del candidato posterior** se informan por separado, porque incluyen casos repetidos y no acreditan ejecución Debian. Los dos timeouts deliberados del canal son pruebas negativas esperadas. No hay SQLSTATE de instalación o validación MySQL que declarar aprobado.

**NO-GO:** falta resolver primero el estado de la VM, acreditar el colector corregido en Debian, la salud e identidad efectiva de MySQL, el estado técnico inicial y un apagado estable del servicio. Antes de solicitar reanudación DDL hace falta una nueva intervención de diagnóstico expresamente autorizada, con evidencia parcial preservada aunque falle una etapa y sin reinicios o reparaciones implícitas. Las 178 sentencias continúan sin ejecutar. R3 no habilita F1b/F1c, H03/H04-B/H06 ni inicia P3/P4/P5.
