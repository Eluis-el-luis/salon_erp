# LAB-W15-P2-R7 — Reconciliación del proceso y de la VM

Fecha: 2026-12-06. Corrida **`P2R7-F56459E233E74544B47BE70020A412E2`**.

**Resultado: NO-GO para continuar con SQL o instalación en W15. Recomiendo B: conservar W15 sin cambios y autorizar una prueba específica de la plataforma de virtualización.** No hay evidencia suficiente para declarar sana esta configuración, identificar una causa raíz o justificar todavía reconstruir el destino.

La VM sigue `running` en la lectura final de las **10:30:39 UTC**. El endpoint del canal pertenece al ejecutor esperado, pero no hubo respuesta fiable del huésped. **El PHP de R6 permanece sin reconciliar**: no se acredita ni su terminación ni que siga ejecutándose. No se repitió R6/PROCESS ni se enviaron comandos al huésped, SQL, órdenes de apagado, arranque, reset o KILL.

## 1. Preflight e identidad actual

La primera acción fue consultar VirtualBox. Se verificaron otra vez estado, nombre, UUID, VDI, ejecutable y configuración, y se crearon identidad/evidencia R7 nuevas. La preservación de P0–R6 se comprobó antes de las interacciones.

| Elemento | Resultado real R7 |
| --- | --- |
| VM | `salon-demo-w15-p0` |
| UUID VM | `54302c6b-b278-4411-aa44-07b6283e9a90` |
| UUID VDI conectado | `a0b32a29-412d-4054-ab7f-725b0b3de13b` |
| Estado | `running`, sin nueva transición desde `2026-12-06T10:04:27.056Z` |
| Recursos configurados | 2 vCPU, 3072 MiB RAM; sin cambios |
| Aislamiento | Ocho NIC `none`, sin ISO, compartidos o puertos publicados |
| UART | Backend servidor privado anterior conservado; no reconstruido ni reconfigurado |
| VirtualBox | Ejecutable acreditado por SHA-256 `8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456` |

[Estado inicial](lab-w15-p2-r7/vm-before.txt), [última configuración](lab-w15-p2-r7/vm-final.txt), [alcance y línea base](lab-w15-p2-r7/authorization.json). No se abrió, montó o reparó el VDI ni se observaron discos de otras VMs.

## 2. Ejecutor y recursos observados

La selección fresca por UUID en la línea de comandos identificó la cadena:

| PID | PPID | Ejecutable |
| --- | --- | --- |
| 2716 | 9652 | `VBoxHeadless.exe` |
| 11776 | 2716 | `VBoxHeadless.exe` |
| 11276 | 11776 | `VBoxHeadless.exe`; servidor del pipe |

Los procesos se vincularon nuevamente al UUID, ejecutable, propietario Windows `huesi`, fecha de creación y parentesco. La coincidencia con PID de R6 no se utilizó como autoridad. PID 9652 es un servicio de control `VBoxSVC.exe` potencialmente compartido; no se actuó sobre él. [Procesos](lab-w15-p2-r7/processes.json).

En una muestra de **3,036 s**, PID 11276 acumuló **6,063 s de CPU**, equivalentes a aproximadamente **199,69 % de un CPU lógico**, con 25 hilos y working set cercano a 1000 MiB. Sus padres no acumularon CPU apreciable. Windows informó CPU global **50 %**, cuatro CPU lógicos y **9.135.800 KiB libres**, unos 8,71 GiB. [Recursos](lab-w15-p2-r7/host-resources.json).

La muestra acredita actividad del ejecutor y ocupación equivalente a dos CPU lógicos durante ese intervalo. No demuestra qué hilo o componente del huésped consumía CPU ni un bloqueo total del sistema. `Responding=true` en Windows no acredita respuesta Debian/MySQL. La ausencia de saturación global en esta muestra impide explicar el síntoma actual únicamente por el 100 % de CPU observado en R4; tampoco descarta problemas de planificación o virtualización.

## 3. Canal y proceso pendiente de R6

Se abrió una sola vez el pipe existente. `GetNamedPipeServerProcessId` y CIM acreditaron que pertenecía al PID 11276 vinculado a W15. No se cambiaron backend, servicios o terminal.

Durante **3 s de observación pasiva** llegaron cero caracteres. Después se envió **un único LF vacío**, sin Ctrl-C, texto, autenticación o comandos, y se observaron otros **5 s**: tampoco llegaron caracteres ni un prompt. Se cerró el cliente y se omitieron todas las órdenes del huésped. [Resultado](lab-w15-p2-r7/channel-result.json).

**No hubo nuevas lecturas de Boot ID, uptime, systemd, jobs, procesos Linux o kernel.** El transporte del host disponible no equivale a una consola utilizable. No se volvió a ejecutar el colector ni las lecturas PROCESS de R6, no se interrumpió el foreground pendiente y no se trató el timeout como autorización para terminarlo.

La reconciliación tiene además una limitación del arnés R6: sus registros no incluyen PID Linux del PHP, start ticks, PID del shell propietario o testigo OS exclusivo del intérprete. El run ID contenido en el programa enviado por stdin no equivale a una identidad durable del proceso. Un futuro proceso con nombre `php8.3` sería un **candidato**, no prueba suficiente de pertenencia a R6. El Boot ID de R6 puede ayudar a detectar otro arranque, pero no identifica por sí solo al intérprete.

Por ello el estado es **`UNKNOWN`**, no `TERMINATED`, `RUNNING` ni `KILLED`. Tampoco se puede acreditar que MySQL siga siendo PID 380: ese valor procede exclusivamente del checkpoint histórico R6. No se reutilizó como destino de nuevas lecturas.

## 4. Pantalla y registros posteriores

La captura de solo lectura del framebuffer conserva el login de Debian y el aviso de journald visible alrededor de 82,96 s de boot sobre `.../user-1000.journal` **corrupto o no cerrado limpiamente**. No se introdujo teclado ni se inició Guest Control. Una imagen puede permanecer estática; no acredita un prompt vivo ni demuestra corrupción de InnoDB. [Captura R7](lab-w15-p2-r7/current-frame.png).

Se consultaron únicamente los logs de esta VM y sus rotaciones. El log actual tenía **99.739 bytes**, con última modificación registrada a las **10:06:03.429 UTC**; el extracto final no añadió una terminación o recuperación posterior acreditada. Incluye arranque, fallback a NEM/Windows Hypervisor Platform y mensajes técnicos. La falta de líneas nuevas no prueba inactividad o bloqueo de todos los componentes. [Inventario](lab-w15-p2-r7/log-inventory.json), [extracto final](lab-w15-p2-r7/VBox.log.final-bounded.txt).

La consulta acotada del log System de Windows no encontró eventos de los proveedores de virtualización filtrados. No cubre todos los canales ni descarta fallos. [Eventos](lab-w15-p2-r7/host-virtualization-events.json).

## 5. PROCESS: operaciones exactas y punto no resuelto

La revisión offline del código ejecutado en R6 establece este orden:

1. Interpretar MainPID a partir del resultado systemd previamente capturado.
2. `readlink('/proc/PID/exe')`; si difiere de `/usr/sbin/mysqld`, devolver discrepancia.
3. Lectura limitada de `/proc/PID/cmdline`.
4. Lectura limitada de `/proc/PID/status`.
5. `readlink('/proc/PID/ns/net')`.
6. `readlink('/proc/1/ns/net')`.
7. SHA-256 completo de `/usr/sbin/mysqld`.
8. SHA-256 completo de `/etc/w15/mysql.cnf`.

R6 emitía el checkpoint solo al terminar todo ese conjunto. El último resultado publicado era PIDFILE; no había un BEFORE independiente de PROCESS ni checkpoints por suboperación. En consecuencia **no se puede localizar el bloqueo en cmdline, readlink o un hash concreto**, ni excluir pérdida posterior de transporte. No se afirma que el binario o la configuración se hayan vuelto a verificar.

## 6. Sondas separadas preparadas offline

Se añadieron `w15-p2-r7-probes.php` y sus pruebas. El protocolo ejecuta **una sola sonda por invocación**, mediante un lector inyectado explícito, y emite BEFORE antes de llamar al lector y AFTER únicamente si hay un resultado o error clasificado. No tiene runner nativo, auto-despliegue, SQL o capacidad operativa armada. No se ejecutó en Debian.

| Sonda | Operación cerrada prevista | Grupo |
| --- | --- | --- |
| MAINPID | `systemctl show w15-mysql.service -p MainPID --value`; validar entero, sin PID histórico por defecto | Identidad ligera |
| PROC_EXISTS | `lstat` de `/proc/PID`, sin seguir enlaces | Metadata ligera |
| STATUS | Leer como máximo 8192 bytes de `/proc/PID/status` | Metadata ligera |
| CMDLINE | Leer como máximo 2048 bytes de `/proc/PID/cmdline` | Lectura individual posterior |
| EXECUTABLE | Resolver únicamente `/proc/PID/exe` | Lectura individual posterior |
| NAMESPACE | Resolver únicamente `/proc/PID/ns/net` | Lectura individual posterior |
| BASE_NAMESPACE | Resolver únicamente `/proc/1/ns/net`, en invocación separada | Referencia ambiental |
| BINARY_HASH | SHA-256 del archivo fijo completo `/usr/sbin/mysqld` | Diferido; nunca prueba inicial de respuesta |
| CONFIG_HASH | SHA-256 del archivo fijo completo `/etc/w15/mysql.cnf` | Diferido; nunca prueba inicial de respuesta |

BASE_NAMESPACE se preparó como **otra invocación explícita**, no una segunda lectura oculta dentro de NAMESPACE. El protocolo no autoriza rutas arbitrarias, lotes de sondas o reintentos. Las lecturas completas de hash no se sustituyen por hashes de prefijos: si no pueden completarse, la evidencia permanece pendiente.

Los eventos llevan corrida, operación, sonda y PID sujeto. Antes de una ejecución real será necesario vincularlos además al Boot ID actual, procedencia de MainPID y, cuando sea observable, start ticks, para controlar reutilización de PID. Esos metadatos identifican observaciones; no convierten una sonda aislada en autoridad SQL.

Resultados distintos: proceso/archivo desaparecido, permiso denegado, lectura fallida, contenido inválido o incompleto y **BEFORE sin AFTER = resultado incierto**. Ningún plazo implica que el worker terminó o que es seguro repetirlo. No se promete un timeout absoluto ante I/O no interrumpible.

## 7. Pruebas offline

**67 aserciones aprobadas** con PHP 8.3.30 Windows y `-n`. Ejercitaron el protocolo real con dobles explícitos de lectura: los ocho planes requeridos más la referencia namespace base, orden BEFORE/AFTER, MainPID inválido, proceso ausente, permisos, datos truncados/excesivos, ejecutable incompatible, errores de lector, identidad de operación/PID incorrecta, evidencia duplicada y falta simulada de respuesta. También se validó la sintaxis PHP y el AST de los observadores PowerShell.

El bloqueo se simuló en el límite del lector para comprobar que BEFORE queda conservado sin fabricar AFTER. **No demuestra interrupción de una syscall Linux ni ejecución nativa de las sondas.** Se añadieron clasificación de ausencia, negativos y la referencia namespace separada; los 67 corresponden a la versión final, frente a 58/63 de versiones intermedias. [Resultado final](lab-w15-p2-r7/probes-selftest.json), [planes cerrados](lab-w15-p2-r7/split-probes-plan.json).

## 8. Estabilidad acumulada: hechos e hipótesis

| Evidencia | Clasificación y alcance |
| --- | --- |
| R2: RCU stall, soft lockup CPU#1 y timeout de detención de MySQL | Síntomas OS/servicio reales conservados en capturas; causa sin resolver |
| R3/R5: solicitud de apagado seguida de S5 unos 52 minutos después | Demora real; no certifica parada limpia MySQL ni identifica la unidad responsable |
| R3: ctype ausente | Defecto confirmado del arnés, corregido; no prueba de fallo MySQL |
| R6: nueve checkpoints, módulos PHP acreditados, PROCESS sin resultado/acuse en 90 s | Fallo de progreso/observación real; suboperación desconocida |
| R6: PIDFILE ausente con servicio activo según systemd | Resultado válido del lector; no equivale a MySQL detenido o listo |
| R7: ejecutor consume casi dos CPU lógicos, canal sin respuesta | Actividad del host con falta de respuesta fiable del huésped; no prueba por sí sola deadlock global |
| NEM/WHP presentes | Backend observado, no causa raíz demostrada |

Oracle documenta posibles problemas de coexistencia de VirtualBox e Hyper-V. Esto justifica evaluar el backend como hipótesis, **no atribuirle este caso ni desactivar características del host en R7**. [Oracle VirtualBox 7.2: troubleshooting](https://docs.oracle.com/en/virtualization/virtualbox/7.2/user/Troubleshooting.html). El valor `paravirtprovider=kvm` de la VM no demuestra que el host esté ejecutando KVM: es distinto del backend NEM observado.

No se han resuelto los posibles problemas de planificación/temporizadores, kernel, I/O, estado del huésped o servicio MySQL. Los defectos de observabilidad del arnés tampoco explican por sí solos los stalls Linux históricos. No se confirma corrupción del VDI o de InnoDB.

## 9. Recomendación concreta y próxima intervención autorizable

| Alternativa | Dictamen |
| --- | --- |
| A. Continuar con SQL mínimo en W15 | **NO-GO:** sin canal fiable, proceso reconciliado, endpoint o identidad SQL actual |
| B. Conservar W15 y probar específicamente la plataforma | **Seleccionada:** GO condicionado para solicitar una autorización separada de diagnóstico técnico, sin negocio |
| C. Crear un destino nuevo limpio y conservar W15 | Segunda opción si la comparación confirma que el destino actual no es recuperable de forma estable; no crear ni reconstruir ahora |

**No recomiendo otra ejecución integral R6 ni otra lectura PROCESS compuesta.** Tampoco considero que una VM limpia sobre el mismo backend sea automáticamente una solución: podría repetir la inestabilidad y añadir consumo de CPU.

Propuesta B, no ejecutada:

1. Mantener W15 y sus evidencias intactas. Reconciliar por un procedimiento específicamente autorizado su estado antes de modificarla, detenerla o copiarla. R7 no solicita ni ejecuta un cierre excepcional.
2. Definir un control técnico aislado, sin ERP ni datos históricos, con identidad y versiones selladas. La creación/arranque de ese recurso necesita autorización nueva. No montar el VDI W15 ni reutilizar sus credenciales.
3. Medir primero boot, reloj/uptime frente a tiempos del host, respuesta de lecturas ligeras y cierre. Usar checkpoints por operación y recopilar kernel antes de hashes o `/proc` potencialmente bloqueantes. Fijar límites y criterios antes de ejecutar; detener al primer resultado incierto, sin repetirlo.
4. Comparar contra un backend/host de control acreditado cuando esté disponible y autorizado. No cambiar Hyper-V, seguridad Windows, kernel, vCPU o Guest Additions del entorno actual como una prueba improvisada. No ejecutar una comparación de carga sin controlar la interferencia de W15, que en la muestra consumía casi dos CPU lógicos; si no se dispone de un estado controlable o de otro host, registrar ese impedimento.
5. Si el control reproduce fallos equivalentes, no continuar con SQL y diagnosticar plataforma antes de aprovisionar un nuevo ERP. Si el control es estable y el problema queda acotado al estado/configuración de W15, proponer C con VM/disco/UUID/cuentas nuevos y preservación de W15. Una eventual copia en frío sigue requiriendo autorización y estado apagado.
6. Solo después de demostrar respuesta estable y proceso reconciliado, plantear las sondas individuales autorizadas y el catálogo SQL mínimo en una fase independiente. La aprobación de un control técnico no autoriza DDL o habilitación F1c.

La evidencia es suficiente para **rechazar la continuación de SQL bajo la configuración actual no acreditada**, pero no para declarar imposible su uso después de corregir una causa demostrada. La elección B evita destruir el testigo o confundir renovación del huésped con diagnóstico causal.

## 10. Preservación y cierre de R7

Se verificaron **1.221 archivos anteriores sin cambios**, incluidos P0–R6, sus marcadores, exportaciones originales/corregidas, fuentes, migraciones, perfiles y políticas. No se accedió a bases protegidas, `salon_lab_core`, datadirs históricos, secretos, discos o configuraciones de otras VMs. No hubo SQL, DDL/DML, permisos, migraciones, seeders, reparación, copia de discos o Git en escritura.

Se crearon solo observadores, protocolo/pruebas y evidencia R7. Se enviaron **cero comandos del huésped**, un LF vacío de comprobación y ninguna acción de teclado gráfico, energía o reconstrucción del UART. El cliente de pipe quedó cerrado; no hay PDO, transacciones o named locks propios de R7. El PHP de R6 sigue con estado desconocido y no se afirma que no haya procesos diagnósticos pendientes dentro de Debian.

La última observación mantiene `running`, ocho NIC deshabilitadas y configuración anterior conservada. No se levantó otra VM. [Estado final](lab-w15-p2-r7/final-host.json), [verificación y preservación](lab-w15-p2-r7/verification.json).

**R7 termina aquí. NO-GO para SQL/DDL en W15; recomendación B sujeta a autorización independiente.** No se ejecutan nuevos arranques, apagados, reconstrucciones, instalaciones o negocios.
