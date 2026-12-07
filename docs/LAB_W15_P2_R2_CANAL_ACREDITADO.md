# LAB-W15-P2-R2 — Canal acreditado; entorno no habilitado

Fecha: **2026-12-06**. Alcance: consola privada, reconciliación de directorios por lectura y observación SQL opcional. **Canal: GO técnico, con once comprobaciones reales aprobadas. Reanudación estructural: NO-GO**, por observación MySQL no completada y bloqueos del huésped durante el apagado.

La VM terminó en **poweroff**, sin NIC, ISO, compartidos, puertos publicados o UART activo. **Cero DDL, DML, GRANT/REVOKE, ALTER USER o conexiones PDO.** No se transfirió ni ejecutó el instalador ERP, no se habilitaron capacidades y no se inició otra fase.

## 1. Corridas e identidad

Se conservaron dos subcorridas R2, sin sobrescribir P2/R1 ni sus marcadores:

| Subcorrida | Identidad / UTC |
| --- | --- |
| Primera, conservada en la raíz de evidencia R2 | `P2R2-B18085CD4FC14B93ACC11F34A18D4264`; inicio `08:08:43.965`, poweroff `08:25:14` |
| Segunda, `attempt-02` | `P2R2-7BC2929B2A6B4F8786581C6E436C3315`; inicio `08:27:53.261`, poweroff `08:33:08.119` |

Destino comprobado por VirtualBox antes/después: **salon-demo-w15-p0**, UUID **`54302c6b-b278-4411-aa44-07b6283e9a90`**, VDI **`a0b32a29-412d-4054-ab7f-725b0b3de13b`**. Solo se emitieron acciones sobre esa VM. Las demás inscripciones de VM se compararon sin cambios.

El canal verificó PID/parentesco de su servidor de named pipe contra el UUID autorizado. La observación OS real devolvió `salon-w15`, principal **root/UID 0**, PHP **8.3.37** y únicamente interfaz **lo**. [Identidad OS](lab-w15-p2-r2/attempt-02/os-identity.json), [canal y procesos](lab-w15-p2-r2/attempt-02/maintenance-channel.json).

La autorización R2 original y su continuación de solo lectura constan en [authorization.json](lab-w15-p2-r2/authorization.json) y [attempt-02/authorization.json](lab-w15-p2-r2/attempt-02/authorization.json). Ninguna autoriza las 178 sentencias en esta fase.

## 2. Launcher, extractor y preflight

Se verificaron los hashes de las entregas P1/P2/R1 y las fuentes correspondientes. Permanecen intactos:

- Perfil observado: `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91`.
- Manifiesto lógico: `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3`.
- Extractor corregido `W15P2R1Channel.ps1`: **`453bfeb6932f442c6baf72fabeff64bd279b1e7722982e6c37c0a8f2481683dc`**.
- Launcher efectivo de la segunda subcorrida: **`07f9978cfc54000399b7c9030e1d10b610a60276a3e4c5ef717b13f04da1b871`**.

[launch-contract.json](lab-w15-p2-r2/attempt-02/launch-contract.json) sella todas las fuentes permitidas. Se reutilizó exactamente el extractor Base64 preparado tras R1; su prefijo de protocolo sigue siendo `W15R1`, mientras **la identidad correlacionada es la corrida nueva P2R2 y su etiqueta exacta**. No se falseó una identidad anterior.

El launcher R2 permite únicamente tres fuentes PHP de lectura: identidad OS, inspección de los dos directorios y observación SQL cerrada. No contiene transferencia de instalador, migrador o proveedor F1c. El lector SQL solo admite SELECT/SHOW de su catálogo fijo, sin múltiples sentencias. No se carga Laravel, `.env`, TestCase o bootstrap empresarial.

Las pruebas offline aprobaron **69 aserciones iniciales y 71 en la versión final**; no se suman como casos distintos. Ejercitaron el extractor real y las funciones reales de diagnóstico aisladas, con secretos ficticios. La versión final añade comprobaciones del alcance de memoria. [Selftest final](lab-w15-p2-r2/attempt-02/offline-selftest.json), [preflight de fuentes](lab-w15-p2-r2/attempt-02/host-preflight.json).

## 3. Once comprobaciones reales del canal

[channel-live-proof.json](lab-w15-p2-r2/attempt-02/channel-live-proof.json) registra el resultado real:

| Prueba | Resultado |
| --- | --- |
| `true` | Acuse único de la corrida/etiqueta correctas, código 0 |
| `stty -g` tipado | Captura Base64 canónica, UTF-8 estricto, 36 campos hexadecimales válidos |
| LF | Terminador LF observado y reconocido |
| CRLF | Terminador CRLF observado y reconocido |
| `false` | Código efectivo **1**, distinguido de éxito |
| Eco similar a respuesta | Rechazado como acuse |
| Otra corrida | Rechazada |
| Respuesta duplicada | Rechazada, tras barrera de finalización que asegura recibir ambas copias |
| Base64 inválido | Rechazado por el decodificador |
| Respuesta incompleta | No aceptada; timeout controlado **2.023 ms** |
| Ausencia deliberada de acuse | Timeout controlado **2.017 ms**; lectura neutral posterior reconocida |

El dato TTY se obtuvo de la salida de `stty -g` capturada por sustitución de comando y codificada antes de imprimirse. No se buscó una línea humana en el buffer completo. Su SHA-256 fue **`639d8a69cf74b2066a246d41b7ca70ee9420216cb66ec68a698ddaf4be1070ac`**, coincidente en ambos arranques. [Captura TTY](lab-w15-p2-r2/attempt-02/tty-capture.json).

`stty -echo -onlcr` se utilizó temporalmente para emitir LF/CRLF controlados. En ambos intentos se reaplicó el estado original con **acuse de salida cero** durante cleanup. La segunda observación reprodujo el hash del estado inicial después del primer apagado. No se modificaron configuraciones persistentes de terminal. La relectura final prevista tras restauración no se alcanzó por el bloqueo de la observación SQL; el cierre definitivo retiró el UART y apagó la VM.

Los negativos son salidas deliberadas de `printf`/`false`, sin escrituras de negocio. Los timeouts no son la única prueba: se verifican los frames concretos, identidad, multiplicidad, terminadores y códigos reales. No se repitieron órdenes de efecto incierto.

## 4. Diagnósticos seguros e incidencia de memoria

Cada comando conserva intención, etiqueta, identidad de corrida, hash del cuerpo, acuse/código o error y diagnóstico limitado **posterior a la autenticación**. El diagnóstico incluye tamaño/hash del buffer y una cola sanitizada: controles representados en hexadecimal, valores sensibles etiquetados y tokens/Base64 largos redactados. No se guardaron contraseñas, PIN, secretos, tokens ni transcripts crudos de autenticación.

La primera subcorrida avanzó correctamente en TTY y pruebas de frames, pero el guard de integridad del código de observación recibió **SHA-256 `e3b0c442…b855`**, correspondiente a contenido vacío. Se identificó la causa en código: el inicializador y los append de la variable de memoria se ejecutaban en subshells separados y no persistían en el shell padre. El guard **rechazó la ejecución antes de invocar PHP de observación o SQL**. [Error inicial](lab-w15-p2-r2/host-error.json), [journal inicial](lab-w15-p2-r2/commands.jsonl).

Se conservaron las fuentes efectivamente utilizadas en [attempt-01-sources](lab-w15-p2-r2/attempt-01-sources/w15-p2-r2-run.ps1) y su contrato original. Se corrigió exclusivamente el alcance de las asignaciones de memoria: init/append permanecen en el shell padre; las lecturas y la ejecución siguen aisladas, con hash de contenido verificado antes de usarlo. Se revalida también el hash de cada fuente antes de cargarla. No se omitió ni relajó el guard.

La segunda subcorrida usa un nonce y evidencia nuevos. Son **79 registros de journal**, **35 acuses reconocidos**, dos timeouts esperados y tres observaciones decodificadas. El primer journal conserva sus 38 registros. [Journal final](lab-w15-p2-r2/attempt-02/commands.jsonl), [resumen](lab-w15-p2-r2/attempt-02/journal-summary.json).

Los diagnósticos R2 sí muestran secuencias de presentación de Bash, como `<0x1B>[?2004h/l`. **Eso no prueba que una secuencia concreta causara el fallo R1**, cuya respuesta cruda no se retuvo. El defecto de memoria R2 está confirmado por el hash vacío y el alcance del subshell; no se atribuye a ANSI.

## 5. Reconciliación por lectura

[directories.json](lab-w15-p2-r2/attempt-02/directories.json) acredita:

| Ruta | Resultado |
| --- | --- |
| `/opt/w15/p2-0001` | Existe, directorio, UID/GID **0/0**, modo **0700**, no es enlace; **cero entradas inmediatas** |
| `/opt/w15/p2-r1-0001` | **No existe**, tampoco como enlace colgante |
| Padres `/opt`, `/opt/w15` | Directorios root, modo **0755**, sin enlaces |

No se encontraron archivos parciales, identificadores de corrida o marcadores dentro de esas rutas; por eso no hay hashes de archivos de contenido que enumerar. No se creó, borró, renombró, sobrescribió o limpió ninguno. La creación incierta de P2 queda reconciliada como **directorio vacío existente**, y R1 como **directorio ausente**.

## 6. Observación MySQL opcional: no completada

La observación solo se intentó después de acreditar el canal y reconciliar los directorios. Su fuente se verificó por hash antes de ejecutarse en memoria. No se transfirieron archivos ni se alteraron cuentas o infraestructura.

El adaptador intentó leer `/run/w15-mysql/mysqld.pid`. `file_get_contents` devolvió `false` y se produjo **`TypeError: trim(): Argument #1 ($string) must be of type string, false given`**, **antes de construir PDO**. El frame de error y su código **3** fueron reconocidos correctamente. [sql-observation.json](lab-w15-p2-r2/attempt-02/sql-observation.json).

**No se confirmó por SQL en R2** versión/UUID/datadir, roles/grants, estado bloqueado del provisionador, tabla técnica o ausencia de ERP. No se presentan los valores P0 como lectura actual. El fallo no demuestra que MySQL tenga una versión incorrecta, que el esquema haya cambiado o que exista corrupción; la razón concreta de la indisponibilidad de ese archivo no se determinó.

No se hizo GRANT/REVOKE, ALTER USER, arranque manual de servicios, cambios de configuración o reparación de datadir para superar el error. Se omitió la observación pendiente y se cerró. Ninguna consulta SQL llegó a ejecutarse; los únicos resultados nuevos de lectura son OS/directorios/canal.

Para una observación futura, el lector debe manejar explícitamente la lectura fallida y acreditar el proceso efectivo de `systemctl MainPID`/`/proc` y la disponibilidad del socket, sin asumir que un PID positivo demuestra que MySQL está listo. Esa corrección y su ejecución no se realizan automáticamente en esta entrega.

## 7. Apagado e incidencia de infraestructura

El primer apagado por ACPI no alcanzó poweroff dentro del plazo inicial. El canal serie ya no respondía; se reconectó su backend privado sin red ni cambios de Guest Additions, sin recuperar respuesta. El propietario autorizó posteriormente **VGA solo para cierre**, sin apagado forzado. [Autorización y uso](lab-w15-p2-r2/vga-close-authorization.json).

VGA mostró que systemd ya estaba apagando el huésped y había detenido el getty serie. Se observaron:

- `rcu_preempt self-detected stall on CPU`.
- `soft lockup - CPU#1 stuck for 213s`.
- `w15-mysql.service: State stop-sigterm timed out. Killing.`

[Observaciones y hashes de capturas](lab-w15-p2-r2/kernel-shutdown-observations.json). No se introdujo contraseña por VGA ni se ejecutó allí un comando de shutdown: al comprobar la pantalla, ya no correspondía a un prompt de autenticación operativo. No se modificó kernel, Guest Additions o configuración para producir un resultado favorable.

La VM finalmente alcanzó poweroff **sin `VBoxManage poweroff`, reset ni terminación forzada por el agente**. Esto no certifica una parada limpia de MySQL: systemd informó de timeout y terminación de su servicio. No se afirma integridad SQL a partir de que la VM haya apagado.

En la segunda subcorrida se solicitó `sudo -n systemctl poweroff --no-block` con la consola aún conectada y se recibió código **0**. Se mantuvo una espera acotada ampliada, sin repetir la orden incierta, hasta observar poweroff a `08:33:08.119Z`. Se desactivó/desconectó el UART y se comprobaron otra vez los ocho slots NIC `none`, ISO ausentes y ausencia de compartidos/publicaciones. [Estado final](lab-w15-p2-r2/attempt-02/vm-after.txt).

La causa de los stalls y de la demora no se determinó. No se atribuye automáticamente a una versión de Guest Additions, Hyper-V, VirtualBox o MySQL.

## 8. Preservación y límites

[verification.json](lab-w15-p2-r2/attempt-02/verification.json) comprueba **999 archivos previos sin cambios**, los sellos actuales y las versiones archivadas de las fuentes del primer intento. Se preservaron P2/R1, sus informes, contratos y marcadores. No se accedió a las bases protegidas, `salon_lab_core`, datadirs Windows históricos o discos de otras VMs. No se operó Git.

Las 742 filas históricas y W11 C$37,50 no se releyeron; sus evidencias permanecen intactas. La fila técnica P0 `(1,42)` tampoco se revalidó por SQL: no se afirma preservación física nueva, aunque R2 no emitió DML. Los arranques/apagados y logs normales del huésped no se presentan como preservación bit a bit de su disco.

No hubo conexiones PDO, transacciones o named locks SQL propios que limpiar. Los helpers PHP de lectura terminaron con acuse antes del cierre. Las sesiones de mantenimiento y procesos de la VM terminaron con poweroff; no se detuvo ningún proceso ajeno. La consola VGA se utilizó únicamente dentro de la ampliación de cierre; no se habilitó Guest Control, red o recursos compartidos.

## 9. Archivos y reproducibilidad

Archivos nuevos principales: `w15-p2-r2-run.ps1`, `w15-p2-r2-selftest.ps1`, `w15-p2-r2-prepare.py`, `w15-p2-r2-verify.py`, `w15-p2-r2-close.ps1` y tres programas PHP de lectura OS/directorios/observación. Solo el arnés R2 se corrigió; el extractor R1, código financiero, migraciones, manifiestos y políticas anteriores no cambiaron.

Las fuentes y evidencias se enumeran por hash en `delivery-files.json` de esta fase. El verificador offline puede ejecutarse con `python tests/LabWindows/w15-p2-r2-verify.py attempt-02`; no inicia VM ni SQL. **No volver a lanzar los scripts de ejecución o cierre para reproducir el informe.** Los marcadores impiden repetir una corrida; otra ejecución necesita su autorización y evidencia propias.

## 10. Dictamen

**GO técnico del canal y la reconciliación:** once comprobaciones reales, TTY tipado validado, respuestas/errores/eco/duplicados diferenciados, dos rutas inspeccionadas sin cambios y diagnóstico seguro por comando. La corrección offline ya no es la única evidencia.

**NO-GO para solicitar una reanudación estructural como entorno listo:** faltan una observación MySQL válida y una explicación/verificación del arranque y apagado ante los stalls y el timeout del servicio. No se debe convertir este GO de transporte en aprobación del estado de MySQL o de seguridad financiera.

Antes de plantear una autorización DDL independiente: inspección no destructiva de disponibilidad del proceso/socket y logs técnicos permitidos, resolución explícita del fallo del lector, lectura fresca de identidad/grants/tabla técnica/ausencia de ERP y comprobación de cierre estable. Cualquier cambio de kernel, Guest Additions, configuración o reparación requiere su alcance específico; no está implícito en R2.

Los hashes originales del perfil y manifiesto se conservan. **No se ejecutaron las 178 sentencias, ni se habilitó F1b/F1c o H03/H04-B/H06. R2 termina aquí; no se inicia instalación, P3/P4/P5 ni otro módulo.**
