# LAB-W15-P2-R5 — Respuesta y decisión de recuperación

Fecha: 2026-12-06. Corrida **`P2R5-88DA324DBC5C431BAE9DDE9CEDFE9EF4`**.

**La VM alcanzó `poweroff` a las 09:43:36 UTC, antes de enviar teclado.** La guarda de la comprobación interactiva detectó que ya no estaba `running` y omitió la interacción. R5 no envió teclas, credenciales, órdenes de apagado, reset ni corte de energía. No volvió a encender la VM.

**Dictamen: NO-GO para un cierre excepcional: ya no es necesario ni procede sobre una VM apagada.** Queda pendiente una intervención de salud MySQL con autorización independiente. El apagado observado no certifica parada limpia de MySQL, integridad InnoDB ni aptitud para instalar las 178 sentencias.

## 1. Identidad efectiva y preflight

La primera consulta fresca encontró W15 en `running`. Después se verificaron identidad, configuración, procesos actuales y preservación P0–R4. No se reutilizaron PID como autoridad de identidad. [Alcance R5](lab-w15-p2-r5/authorization.json), [estado inicial](lab-w15-p2-r5/vm-before.txt).

| Elemento | Resultado |
| --- | --- |
| VM | `salon-demo-w15-p0` |
| UUID VM | `54302c6b-b278-4411-aa44-07b6283e9a90` |
| UUID VDI conectado | `a0b32a29-412d-4054-ab7f-725b0b3de13b` |
| Configuración | 2 vCPU, 3072 MiB RAM; sin cambios |
| Aislamiento | Ocho NIC `none`, sin ISO, compartidos, puertos publicados, VRDE, USB o portapapeles |
| UART | Configuración existente de R3 conservada, servidor del pipe privado W15; no reconstruido ni retirado |
| Estado final | `poweroff`, confirmado nuevamente a las 09:45:18 UTC |

Se comprobó el hash del ejecutable VirtualBox contra el valor acreditado `8877479703f77434e63985ecb8c76b9b963dcbd02f1dbb397f5ccd36e71f4456`. No se montó, reparó o leyó el contenido del VDI. El UART queda configurado pero la VM está apagada; no se presenta como retirado. [Estado final completo](lab-w15-p2-r5/vm-final.txt).

## 2. Cronología y comprobación interactiva

| Momento UTC | Hecho observado |
| --- | --- |
| 08:51:40.289, R3 | Solicitud anterior `systemctl poweroff --no-block`, con acuse 0 conservado en R3 |
| 09:43:07, R5 | VirtualBox todavía `running`; procesos UUID-bound presentes |
| Antes de la interacción | Captura de pantalla negra con un cursor; sin prompt vivo acreditado |
| 09:43:36 | `VMStateChangeTime` final informa transición a `poweroff` |
| Al entrar al probe | La guarda detectó estado distinto de `running`; devolvió `OMITTED_VM_NOT_RUNNING` |
| 09:45:18 | Segunda confirmación `poweroff`, sin procesos ejecutores UUID-bound |

La pantalla inicial se leyó mediante `screenshotpng`, sin Guest Control, teclado o autenticación. [Captura](lab-w15-p2-r5/screen-for-review.png). Se había seleccionado una pulsación/liberación de Shift izquierdo para despertar una posible consola en blanco, sin introducir texto ni enviar Enter. **No llegó a enviarse**: no se alcanzó la rama de teclado ni se crearon sus marcadores de intención o resultado. El plan offline anterior de Enter tampoco se ejecutó. [Resultado del probe](lab-w15-p2-r5/console-result.json).

No se probó contraseña, no se leyó el archivo de credenciales y no se conectó al canal serie. No puede declararse prueba interactiva aprobada o fallida: fue **omitida correctamente por apagado sobrevenido**. La pantalla negra tampoco demuestra por sí sola un bloqueo del kernel.

Entre la solicitud host registrada en R3 y la transición final transcurrieron aproximadamente **51 min 56 s**. Es correlación temporal, no demostración de que todo ese tiempo correspondiera a la detención de MySQL ni de que la solicitud R3 sea la única causa posible del cambio.

## 3. Procesos y recursos antes del apagado

La selección fresca por UUID identificó esta cadena de `VBoxHeadless.exe`, bajo el usuario Windows `huesi` y el ejecutable Oracle acreditado:

| PID | PPID | Actividad durante la muestra |
| --- | --- | --- |
| 5448 | 700 | Sin CPU apreciable |
| 11200 | 5448 | Sin CPU apreciable |
| 11600 | 11200 | 2,891 s de CPU en 3,080 s: 93,85 % de un CPU lógico |

PID 700 corresponde al antecesor `VBoxSVC.exe`, potencialmente compartido; no se actuó sobre él. Los PID coincidían con los anteriores, pero su vinculación se volvió a comprobar mediante la línea de comandos con UUID, ejecutable, propietario y parentesco. No se conservaron líneas de comandos de otras VMs. [Procesos](lab-w15-p2-r5/processes.json).

La muestra del host a las 09:43:01 UTC informó CPU **64 %**, cuatro CPU lógicos y **7.627.724 KiB libres**, aproximadamente 7,27 GiB. El proceso principal tenía 25 hilos y un working set cercano a 1033 MiB. Son observaciones puntuales; la diferencia respecto al 100 % observado en R4 no demuestra por qué finalmente progresó el apagado. [Recursos](lab-w15-p2-r5/host-resources.json).

La lectura final encontró **cero procesos `VBoxHeadless.exe`/`VirtualBoxVM.exe` con el UUID W15**. No se mató ningún proceso ni se inició otra VM. [Comprobación final](lab-w15-p2-r5/final-host.json).

## 4. Registros de cierre y límites del diagnóstico

El extracto final del log de esta VM registra:

```text
00:52:54.750633 ACPI: Entering S5 power state (power down)
00:52:54.750785 Changing the VM state from 'RUNNING' to 'POWERING_OFF'
00:52:54.762014 Changing the VM state from 'POWERING_OFF' to 'OFF'
00:52:55.013879 Changing the VM state from 'DESTROYING' to 'TERMINATED'
00:52:55.013908 Console: Machine state changed to 'PoweredOff'
```

Esto acredita entrada S5 y terminación observables en VirtualBox. **R5 no emitió ninguna acción de energía.** La línea interna `Console::powerDown()` del mismo log no es evidencia de que R5 ejecutara un comando de corte. [Log final acotado](lab-w15-p2-r5/VBox.log.final-bounded.txt).

Los antecedentes R2 de RCU stall, soft lockup y timeout `stop-sigterm` de `w15-mysql.service` permanecen documentados, al igual que el aviso journald observado en R4. No se modificaron esas evidencias ni se reinterpretan como logs actuales. La consulta acotada del log System de Windows no encontró eventos de los proveedores de virtualización filtrados; no cubre todos los canales ni descarta problemas. [Eventos](lab-w15-p2-r5/host-virtualization-events.json).

No hubo un prompt fiable disponible antes de que la VM se apagara. Por ello no se consultaron uptime, jobs systemd, `MainPID`, procesos Linux, estado actual de `w15-mysql.service` o logs del kernel/MySQL dentro del huésped. **No se acredita salud MySQL, limpieza del cierre ni causa raíz.** No se atribuyen los retrasos a Hyper-V, NEM, Guest Additions, Debian o MySQL por su mera presencia.

## 5. Riesgos y decisión sobre el cierre excepcional

**No se solicita cortar energía ahora:** la VM está apagada y no existen procesos ejecutores vinculados en la lectura final. Un comando adicional no aportaría una recuperación necesaria. No se propone reset, eliminación de estado guardado, restauración de snapshots o terminación de procesos compartidos.

El último estado SQL acreditado continúa siendo la infraestructura P0: esquema `salon_demo_f1c`, tabla técnica y fila `(1,42)`. No hay DDL ERP enviado ni operaciones comerciales conocidas por estas intervenciones. Eso no equivale a una lectura fresca del datadir ni excluye escrituras internas de MySQL o del sistema de archivos durante los arranques anteriores.

Persisten los riesgos de un cierre MySQL no limpio, recuperación automática pendiente, journal de usuario no cerrado limpiamente o corrupto y comportamiento de arranque/apagado extremadamente lento. No se conoce si esos riesgos se materializaron en InnoDB o el VDI. La entrada S5 no certifica integridad.

Si en una intervención futura reapareciera un bloqueo sin respuesta, una propuesta excepcional tendría que solicitar explícitamente la operación exacta `VBoxManage controlvm 54302c6b-b278-4411-aa44-07b6283e9a90 poweroff`, después de revalidar UUID/VDI/estado y preservar evidencia, sin actuar sobre procesos compartidos o VMs ajenas. **Esa operación no está autorizada ni ejecutada en R5 y no está indicada en el estado final actual.** Implicaría riesgo de interrumpir escrituras de disco/InnoDB y exigiría verificaciones posteriores, no reparación o reinicialización automáticas.

## 6. Plan para un próximo arranque de diagnóstico — no ejecutado

1. Obtener autorización nueva, limitada a salud OS/MySQL y un ciclo de mantenimiento. Revalidar `poweroff`, UUID/VDI, aislamiento y huellas. No reutilizar un PID, acuse o identidad SQL anterior como acreditación actual.
2. Evaluar **antes del arranque** una copia técnica en frío del VDI y su configuración, solo con autorización independiente, espacio suficiente y hashes. No se creó copia, snapshot ni restauración en R5. No se asume que el disco está íntegro por poder copiarlo.
3. Sellar y revisar el colector diagnóstico y su launcher: sin dependencias implícitas de ctype, errores PID/MainPID tipados, checkpoints parciales desde el inicio y límites de salida/memoria/tiempo explícitos. El riesgo de espera ante I/O no interrumpible documentado en R4 debe contemplarse en la supervisión; no declarar un timeout absoluto probado en Linux mediante tests Windows.
4. Arrancar una sola vez sin NIC/NAT y sin modificar kernel, vCPU, RAM, Guest Additions, servicios, datadir o timeouts. Recoger desde el principio recursos, uptime, estado systemd y jobs pendientes; journal de boot actual/anterior y error log MySQL acotados. No repetir órdenes de efecto incierto.
5. Acreditar `w15-mysql.service`, `MainPID` real, ejecutable, argumentos/configuración, namespace privado, socket y listener 3317. Un archivo PID ausente no basta para concluir servicio detenido. Si no está disponible o hay errores de identidad/integridad, detener el intento SQL; no arrancar o reiniciar MySQL manualmente para forzar la observación.
6. Solo con proceso y endpoint acreditados, ejecutar un catálogo SELECT/SHOW cerrado por conexión de observación autorizada: versión exacta **8.4.13**, UUID **`cc899a60-f0a3-11f1-9888-73d7ddcd6aad`**, datadir **`/var/lib/w15-mysql/`**, puerto, esquema efectivo, SQL mode, motor, cuenta, roles y grants existentes. No ampliar permisos o cambiar cuentas para conseguir acceso.
7. Consultar metadata únicamente de `salon_demo_f1c`, `SHOW CREATE TABLE w15_technical_probe` y `SELECT id,value FROM w15_technical_probe ORDER BY id`; verificar `(1,42)` y ausencia de objetos ERP/F1b/F1c/durable inesperados. Revisar los logs de recuperación InnoDB; no ejecutar DDL/DML, CHECK/REPAIR, upgrade, RESET, restauración o `innodb_force_recovery` como parte de esas lecturas.
8. Cerrar conexiones propias y ejecutar únicamente el cierre que la **nueva** autorización defina. Registrar tiempos, servicio y kernel hasta `poweroff`, sin repetir una orden incierta. Solo un ciclo estable, identidad correcta y datos técnicos intactos permitirían recomendar solicitar una reanudación estructural independiente. No instalar las 178 sentencias dentro de esa prueba de salud.

## 7. Preservación y resultados

La línea base R5 contiene **1.140 archivos anteriores**, incluidos P0–R4, fuentes funcionales, migraciones, configuración y AGENTS. Se verificaron sus hashes y las entregas anteriores sin cambios. Se mantienen inmutables el perfil observado y el manifiesto estructural aprobado; no se alteró DEC-12 ni se habilitó F1c.

[Verificación final offline](lab-w15-p2-r5/verification.json), [archivos y hashes de entrega](lab-w15-p2-r5/delivery-files.json).

Solo se crearon fuentes de observación/evidencia R5 y este informe. No se accedió a bases protegidas, `salon_lab_core`, datadirs o secretos históricos, discos de otras VMs o credenciales W15. No se ejecutó Git en escritura, SQL, GRANT/REVOKE, ALTER USER, migraciones, seeders, operaciones comerciales o reparación. Las filas históricas y la fila técnica P0 no se releyeron: se conservan sus evidencias, no se inventa una nueva validación SQL.

| Operación R5 | Resultado real |
| --- | --- |
| Identidad/configuración y procesos iniciales | Verificados con lecturas nuevas |
| Captura gráfica privada | Realizada, pantalla negra/cursor |
| Pulsación de teclado / autenticación | 0 / 0; guarda omitió la prueba al detectar que ya no estaba running |
| Comandos Linux / conexiones PDO | 0 / 0 |
| Arranque / apagado / reset / corte forzado | 0 / 0 / 0 / 0 |
| DDL/DML/cambios de privilegios | 0 |
| Estado final | `poweroff`, cero ejecutores UUID-bound, ocho NIC deshabilitadas |
| UART | Configuración anterior conservada e inactiva por VM apagada |

**Decisión final:** NO-GO para autorizar un corte excepcional innecesario y NO-GO para DDL o negocios. Puede solicitarse una **nueva intervención de arranque controlado y salud MySQL**, con el plan y límites anteriores. R5 termina sin iniciar ese arranque, P3/P4/P5, H03 o H06.
