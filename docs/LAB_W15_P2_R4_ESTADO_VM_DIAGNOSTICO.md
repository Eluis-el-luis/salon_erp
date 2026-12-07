# LAB-W15-P2-R4 — Estado de la VM y diagnóstico no destructivo

Fecha: 2026-12-06. Corrida **`P2R4-6836A18116524600AADA826A1A188E47`**. Autorización: observación exclusiva de W15, pruebas offline del colector y propuesta de recuperación; ninguna acción de energía, SQL o reparación.

**Resultado: NO-GO.** A las **09:17:49 UTC**, VirtualBox seguía mostrando `running`. El proceso ejecutor existe y consume CPU, pero el canal existente no produjo respuesta y no se acreditó un huésped operativo. La pantalla conserva un aviso de journald sobre un journal de usuario corrupto **o** no cerrado limpiamente. No se puede certificar salud MySQL, integridad del VDI ni una parada limpia.

**R4 no arrancó, apagó, reinició, reseteó ni reconfiguró la VM.** No hubo autenticación en Debian, comandos de shell del huésped, acceso SQL, DDL/DML, cambios de grants ni lectura de secretos. El UART existente permanece configurado y las ocho NIC deshabilitadas. No se inicia una recuperación o instalación automáticamente.

## 1. Preflight, identidad y aislamiento

La primera acción fue `showvminfo` de la VM autorizada. Antes del resto del diagnóstico se verificaron UUID, VDI, configuración y preservación P0–R3; se crearon identidad y rutas R4 nuevas. [Autorización y línea base](lab-w15-p2-r4/authorization.json), [estado inicial registrado](lab-w15-p2-r4/vm-before.txt).

| Elemento | Evidencia real R4 |
| --- | --- |
| VM | `salon-demo-w15-p0` |
| UUID VM | `54302c6b-b278-4411-aa44-07b6283e9a90` |
| VDI conectado | `a0b32a29-412d-4054-ab7f-725b0b3de13b`, `w15-system.vdi` de la carpeta exclusiva W15 |
| Estado | `running`; `VMStateChangeTime=2026-12-06T08:50:44.642Z` |
| Recursos configurados | 2 vCPU, RAM 3072 MiB |
| Red | Ocho slots NIC `none`; sin puertos publicados |
| Otros canales | Sin ISO, carpetas compartidas, VRDE, USB, portapapeles ni arrastre |
| UART | Existente: `0x03f8,4`, servidor `\\.\pipe\salon-w15-54302c6b-maint`; no reconstruido ni retirado |

Se verificó el ejecutable VirtualBox por SHA-256 `8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456`. El VDI se identificó mediante metadata de VirtualBox: **no se montó, abrió para analizar su contenido, copió ni reparó**. Las rutas y configuración observadas pertenecen exclusivamente a W15.

La observación final volvió a consultar el mismo UUID/VDI y confirmó `running` y las ocho NIC `none`. [Última configuración observada](lab-w15-p2-r4/vm-final-observed.txt), [fecha y resultado final](lab-w15-p2-r4/final-host-observation.json).

## 2. Procesos asociados y recursos del host

Se seleccionaron procesos por presencia del UUID W15 en su línea de comandos y se registraron ejecutable, propietario y parentesco. No se conservaron líneas de comandos de otras VMs.

| PID | PPID | Ejecutable / vinculación |
| --- | --- | --- |
| 5448 | 700 | `VBoxHeadless.exe`, UUID W15, creado 08:50:38.323Z |
| 11200 | 5448 | `VBoxHeadless.exe`, UUID W15, creado 08:50:38.535Z |
| 11600 | 11200 | `VBoxHeadless.exe`, UUID W15, creado 08:50:39.536Z; servidor real del pipe |

Los tres pertenecen al usuario Windows `huesi` y al directorio Oracle VirtualBox acreditado. El antecesor PID 700 es `VBoxSVC.exe`, un servicio de control potencialmente compartido: no se presenta como proceso exclusivo ni se actúa sobre él. Esta cadena no significa que haya tres VMs W15.

En una muestra de aproximadamente 3,09 s, PID 11600 acumuló **4,234 s de CPU**, equivalentes a **136,83 % de un CPU lógico** (aproximadamente 34,2 % de los cuatro CPU lógicos del host), con 25 hilos, working set cercano a 963 MiB y memoria privada cercana a 3182 MiB. Los dos procesos padre no acumularon CPU apreciable en esa muestra. `Responding=true` es una propiedad del proceso Windows; no acredita que Debian o MySQL respondan. [Procesos y muestras](lab-w15-p2-r4/processes.json).

A las 09:08:42 UTC, WMI informó CPU del host **100 %**, 4 CPU lógicos y **7.002.984 KiB libres** de 16.639.908 KiB visibles, aproximadamente 6,68 GiB libres. Es una muestra puntual de presión de CPU, no prueba causal de los stalls históricos. No se observó agotamiento global de RAM en esa muestra; no se puede excluir presión de memoria dentro del huésped. [Recursos](lab-w15-p2-r4/host-resources.json).

## 3. Canal existente y clasificación del estado

Se abrió una sola vez el pipe ya configurado, sin cambiar su backend. `GetNamedPipeServerProcessId` acreditó PID 11600 y su UUID W15. Se envió únicamente **un LF vacío** para solicitar un prompt existente, sin Ctrl-C, login, contraseñas o comandos. En **5,09 s no se recibió ningún byte**. Se cerró el cliente y se omitieron las lecturas del huésped. [Resultado del canal](lab-w15-p2-r4/existing-channel.json).

| Clasificación posible | Resultado |
| --- | --- |
| VM apagada o guardada | No coincide con la metadata actual: `running` |
| VirtualBox sin proceso ejecutor acreditado | No observado: PID 11600 y sus padres están presentes |
| Huésped operativo normal | No acreditado |
| Huésped completamente bloqueado | Compatible con la falta de respuesta, pero no demostrado solo por el canal |
| Apagado en progreso o detenido | Solicitud R3 confirmada, finalización no observada; falta estado systemd actual |

La clasificación final es **VM ejecutándose en VirtualBox, con solicitud previa de apagado no completada y estado operativo del huésped desconocido**. No se confunde silencio de consola con caída de MySQL.

## 4. Evidencia R2/R3 y logs nuevos

Se reexaminaron las capturas originales R2 y sus hashes, sin alterarlas. Se observan:

- Detención de `serial-getty@ttyS0.service` cerca de 341 s de uptime.
- `rcu_preempt self-detected stall on CPU`, aproximadamente 433 s; CPU 0, `Comm: boot`.
- `soft lockup - CPU#1 stuck for 213s`, aproximadamente 662 s; `Comm: boot`.
- `w15-mysql.service: State 'stop-sigterm' timed out. Killing.`

La detención del getty precede al stall visible y demuestra que una consola serie puede quedar sin prompt durante un apagado. No demuestra que ese mismo punto se haya alcanzado ahora. La cadena `Comm: boot` tampoco identifica a `mysqld` como causante del stall. [Registro R2](lab-w15-p2-r2/kernel-shutdown-observations.json).

R3 conservó el acuse 0 de una única solicitud de apagado y la espera de 600 s sin `poweroff`. Su colector falló antes de abrir PDO; no publicó logs ni estado MySQL. Se preserva ese resultado, sin convertirlo en una observación SQL válida. [Observación R3](lab-w15-p2-r3/shutdown-observation.json).

R4 leyó únicamente `VBox.log` y sus tres rotaciones en la carpeta de esta VM, con límite de 2 MiB por archivo y extractos técnicos acotados. El log actual medía 99.737 bytes y su última modificación registrada era 08:51:16.789Z. Contiene fallback de VT-x a NEM, uso de Windows Hypervisor Platform, partición creada y transición a `RUNNING`. Los mensajes de imports opcionales ausentes y `VERR_CPUM_RAISE_GP_0` se conservan, pero no se interpretan automáticamente como causa fatal. Las rotaciones contienen finalizaciones anteriores; no prueban apagado de esta ejecución. [Inventario](lab-w15-p2-r4/log-inventory.json), [extracto actual](lab-w15-p2-r4/VBox.log.bounded.txt).

La consulta acotada del log **System** de Windows, desde 08:00 UTC y hasta 1.000 eventos, no produjo eventos de los proveedores filtrados Hyper-V/VirtualBox. No cubre todos los canales operacionales ni demuestra ausencia absoluta de problemas. [Consulta de eventos](lab-w15-p2-r4/host-virtualization-events.json).

## 5. Pantalla virtual: nuevo aviso de journald

Se capturó únicamente el framebuffer mediante `screenshotpng` del UUID W15. No se abrió una sesión interactiva, envió teclado, autenticó usuario ni utilizó Guest Control. [Captura actual](lab-w15-p2-r4/current-framebuffer.png).

La imagen muestra `Debian GNU/Linux 12 salon-w15 tty1`, un prompt de login y, alrededor de 35,74 s de uptime, este mensaje de journald —ruta abreviada—:

```text
File .../user-1000.journal corrupted or uncleanly shut down, renaming and replacing.
```

Es evidencia de un **aviso sobre el journal de usuario**, con dos causas alternativas en el propio texto. No identifica corrupción del datadir, del VDI completo o de InnoDB. El renombrado/reemplazo descrito lo realizó journald durante el arranque visible; R4 no ejecutó esa acción. Una imagen de texto de arranque puede permanecer sin cambios: no acredita un prompt vivo, progreso del shutdown o un reinicio nuevo. Se mantiene NO-GO ante este riesgo adicional.

## 6. Hipótesis y límites causales

| Hipótesis / conclusión | Evaluación |
| --- | --- |
| Canal sin prompt porque el getty fue detenido | Mecanismo demostrado en R2; plausible ahora, sin confirmación actual |
| Presión de CPU contribuye a falta de progreso | Sustentada como hipótesis por la muestra del host y actividad de W15; no prueba causal |
| Bloqueo de kernel, planificación, temporizadores o capa de virtualización | Compatible con RCU/soft lockup históricos; no discriminado |
| MySQL es la causa raíz | No demostrado: timeout de parada es un síntoma; falta proceso/log actual |
| Hyper-V, NEM o Guest Additions son responsables | No demostrado por su presencia o versión |
| El error PHP de R3 demuestra fallo MySQL | Descartado: fue una llamada a función ausente antes de PDO |
| Todo el VDI/InnoDB está corrupto por el aviso journald | No sustentado por esa evidencia |
| Fuga o saturación global de RAM confirmada | No observada en la muestra disponible |

La documentación de Linux enumera varias causas de avisos RCU, incluidas falta de progreso de hilos, interrupciones y problemas de planificación/temporizadores. No permite atribuir este caso a un componente sin más datos. [Linux 6.1: RCU stall detector](https://www.kernel.org/doc/html/v6.1/RCU/stallwarn.html).

## 7. Colector diagnóstico: corrección y pruebas offline

Se mantuvo intacto `w15-p2-r3-health-candidate.php` y se reejecutaron sus **31 aserciones offline**, sin escribir evidencia R3. Se prepararon exclusivamente el colector nuevo `w15-p2-r4-collector.php` y sus pruebas: **76 aserciones aprobadas** con PHP Windows 8.3.30, `-n` y ausencia simulada de `ctype_digit`/`posix_geteuid`.

El colector nuevo:

- No depende implícitamente de ctype. Declara y comprueba `posix_geteuid`; si no está disponible, emite bloqueo estructurado antes de las sondas del huésped.
- Diferencia PID ausente/ilegible/inválido/truncado, MainPID inválido y PID obsoleto. Ningún PID autoriza por sí solo un endpoint.
- Emite checkpoints incrementales y conserva los resultados parciales si falla una etapa posterior.
- Usa catálogo cerrado de comandos de lectura; rechaza comandos ajenos. No contiene SQL, reparación o acciones de energía.
- Limita lecturas a 8 KiB, chunks de pipes a 4 KiB, payload por sonda a 32 KiB y memoria del proceso CLI a 32 MiB. Presupuesta 45 s entre sondas, `timeout` cooperativo de 3 s y observación de subprocess de 4 s.

**Límite material:** estos plazos no son una garantía absoluta frente a I/O no interrumpible del kernel. La limpieza de un recurso `proc_open` puede esperar si el worker no termina; antes se emite un checkpoint de incertidumbre. No se usa KILL ni se presenta la prueba con dobles como demostración de terminación Linux. Esto impide acreditar el colector como operativo bajo el estado actual.

Las pruebas ejercitaron el lector, comparación PID, orquestación real con dobles explícitos de sondas/reloj, conservación de parciales, payload excesivo, presupuesto agotado, comandos rechazados y fallo cerrado de dependencia. No se ejecutaron los subprocess Linux reales ni MySQL. El comando exacto Debian `/usr/bin/php8.3 -n -d extension=posix.so` **no se revalidó en el huésped** porque no se acreditó acceso seguro; queda pendiente, sin modificar paquetes o PHP. [Pruebas R4](lab-w15-p2-r4/collector-selftest.json), [revisión del candidato R3](lab-w15-p2-r4/r3-candidate-recheck.json).

El primer intento de lanzar el script host R4 produjo un error de sintaxis PowerShell antes de ejecutar instrucciones. Se corrigió el cierre del bloque, se validó AST offline y después se ejecutó una única recopilación. No se borró ningún marcador ni se repitieron efectos inciertos. [Incidencia del arnés](lab-w15-p2-r4/harness-incidents.json).

## 8. Riesgos y propuesta de recuperación independiente

No se conoce si MySQL sigue vivo, detenido, bloqueado o con actividad de recuperación. No hubo PDO propio en R4 y los antecedentes no registran operaciones comerciales o instalación, pero eso no demuestra que el motor carezca de escrituras internas. La fila técnica `(1,42)`, UUID y ausencia de ERP siguen sin lectura fresca desde P0.

Un corte excepcional podría interrumpir escrituras del sistema de archivos o InnoDB. La recuperación automática de InnoDB en un arranque posterior no sustituye la inspección del error log y la validación de identidad/datos; tampoco justifica usar opciones de recuperación forzada sin diagnóstico. [MySQL 8.4: InnoDB recovery](https://dev.mysql.com/doc/refman/8.4/en/innodb-recovery.html).

Propuesta **no ejecutada**, que requiere autorización independiente:

1. Revalidar UUID/VDI, estado y canales antes de actuar. Si ya está apagada, no encenderla automáticamente.
2. Autorizar, si se desea, una comprobación local de respuesta por consola virtual, con alcance explícito de teclado/autenticación y solo lecturas de systemd/jobs/kernel. La captura de R4 no probó respuesta interactiva. No repetir el apagado pendiente sin conocer su estado.
3. Si responde, identificar la unidad/job que impide finalizar; someter una secuencia concreta de cierre a aprobación. No aumentar timeouts, reiniciar MySQL ni matar procesos por inferencia.
4. Si continúa sin respuesta fiable, valorar una autorización excepcional y explícita de **corte de energía exclusivamente de W15 como último recurso**, aceptando el riesgo de cierre no limpio. No incluir reset, restauración de snapshot, eliminación de estado guardado o terminación de procesos compartidos. **Nada de esto está autorizado o ejecutado en R4.**
5. Una vez apagada por el procedimiento que se autorice, preservar evidencia y evaluar una copia técnica en frío del disco propio antes de un arranque diagnóstico nuevo, sujeto a autorización y espacio disponible. No copiar el VDI vivo como si fuera una imagen consistente.
6. En el siguiente diagnóstico autorizado: recoger resultados parciales desde el principio; inspeccionar journal actual/anterior y el aviso de journald, logs MySQL, proceso real, namespace, socket y listener. Solo después plantear SELECT/SHOW autorizados para UUID/versión/grants/fila técnica/ausencia de ERP. Cualquier discrepancia, nuevo stall o error de integridad detiene el flujo; no se aplica reparación automática.

No se propone cambiar vCPU/RAM, kernel, Hyper-V, Guest Additions, servicios o reglas económicas como una corrección ya justificada. Esas hipótesis requerirían un ensayo separado después de recuperar un estado controlable.

## 9. Preservación y dictamen final

Se verificaron **1.105 archivos anteriores sin cambios**, incluidos la entrega R3, P0–R2, fuentes funcionales, migraciones, configuración y AGENTS. El manifiesto de 178 sentencias y el perfil aprobado permanecen intactos. No se accedió a bases protegidas, `salon_lab_core`, datadirs o secretos históricos, otras VMs o sus discos. No se ejecutó Git en escritura. [Verificación offline](lab-w15-p2-r4/verification.json).

Las modificaciones se limitan a archivos nuevos de diagnóstico/pruebas/evidencia R4 y este documento. No se ejecutaron suites, cambios financieros, SQL, GRANT/REVOKE, ALTER USER, mantenimiento o reparación del huésped. El cliente de pipe R4 quedó cerrado; no existen conexiones PDO o transacciones propias que cerrar. Se conservaron el backend UART y la configuración existente sin intentar retirarlos.

**NO-GO para una ejecución automática de salud MySQL, nuevos arranques o DDL.** Existe información suficiente para solicitar una intervención de recuperación delimitada, pero no para certificar causa raíz o integridad. El siguiente paso necesita autorización independiente sobre el procedimiento elegido. R4 termina con la VM aún `running` en la última lectura, sin acciones correctivas ni apertura de F1c/P3/P4/P5/H03/H06.
