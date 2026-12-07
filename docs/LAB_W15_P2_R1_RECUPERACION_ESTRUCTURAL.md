# LAB-W15-P2-R1 — Recuperación detenida en captura TTY

Fecha local: 2026-12-05; registros UTC del 2026-12-06. Corrida **`P2R1-653B9A75AEAC42DC820F4103EA84BB51`**.

**Resultado: NO-GO estructural para P3.** El canal reconoció los primeros acuses reales, pero el arnés falló al extraer el estado TTY de la salida de `stty -g`. Se detuvo antes de inspeccionar el directorio incierto, transferir el instalador o abrir PDO. Se apagó ordenadamente la VM y no se repitió la ejecución.

**DDL enviados/confirmados: 0/178. GRANT/REVOKE: 0. Desbloqueos SQL: 0. Conexiones PDO del instalador: 0. Operaciones comerciales: 0.** No hay SQLSTATE de instalación que pueda declararse aprobado.

## 1. Autorización y contratos

La autorización expresa LAB-W15-P2-R1 se conservó en [authorization.json](lab-w15-p2-r1/authorization.json): recuperación del canal y las mismas 178 sentencias, sin cambios de orden/definición, sin ampliación estructural ni negocio.

| Contrato | Hash recalculado |
| --- | --- |
| Perfil W15-P0 | `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91` |
| Manifiesto lógico P1 | `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3` |
| Paquete R1 preparado, no transferido | `9ed1e16bbe62a24ec6bf6c4e39e5abddb0cc5db666b5eb52e063f1fb177a9fc4` |

Se comprobaron los hashes de entrega P1/P2, compiladores, fuentes de migración, la matriz por verbo y los **178 prefijos virtuales**. [host-review.json](lab-w15-p2-r1/host-review.json). No se sobrescribieron manifiestos, informes, marcadores o fuentes P2. El recibo R1 añade identidad de corrida, sin promover el perfil observado a autorización empresarial.

El contrato de instalación conserva la versión **exacta 8.4.13**, UUID y esquema aprobados, separado de `TargetProfile` comercial 8.4.3, que no se modificó. No se relajó a un rango de versiones ni se registró un proveedor empresarial.

## 2. Identidad efectiva y aislamiento

| Elemento | Acreditación R1 |
| --- | --- |
| VM | `salon-demo-w15-p0`, UUID `54302c6b-b278-4411-aa44-07b6283e9a90` |
| VDI | `a0b32a29-412d-4054-ab7f-725b0b3de13b`, disco propio del destino autorizado |
| Canal privado | Servidor VBoxHeadless PID **10152**, parentesco **12192 → 10012 → VBoxSVC 9504**, vinculado al UUID propio |
| Red / medios | Ocho NIC `none`, ambos slots ISO `none`, sin carpetas compartidas ni puertos publicados |
| Estado final | **poweroff**, todos los UART desactivados; UART de mantenimiento desconectado |
| Otros laboratorios | Registros de las otras VMs comparados sin cambios; no se inició ni modificó otra VM |
| MySQL | UUID esperado `cc899a60-f0a3-11f1-9888-73d7ddcd6aad`, 8.4.13, `/var/lib/w15-mysql/`, `salon_demo_f1c`: **no revalidados por SQL en R1** |

Evidencia: [maintenance-channel.json](lab-w15-p2-r1/maintenance-channel.json), [vm-before.txt](lab-w15-p2-r1/vm-before.txt) y [vm-after.txt](lab-w15-p2-r1/vm-after.txt). Una consulta VirtualBox adicional de solo lectura confirmó el cierre. No se atribuye a R1 una lectura SQL fresca a partir de P0.

## 3. Canal: hechos confirmados y punto de parada

El launcher R1 usó un contrato de marcadores tipado con identidad de corrida, código y terminador LF/CRLF. La validación offline previa aprobó **42 aserciones**: [channel-offline-selftest.json](lab-w15-p2-r1/channel-offline-selftest.json).

En la VM se alcanzó lo siguiente:

1. Autenticación OS de mantenimiento en el canal privado, sin secreto en argumentos, evidencia o transcript.
2. Comando `true`, cuyo acuse `INITIAL` fue reconocido con código cero y la identidad R1.
3. Comando de lectura `stty -g`, cuyo acuse `TTY_STATE` también superó la comprobación de código cero.
4. La extracción del valor TTY desde el buffer no coincidió con el patrón esperado. El arnés lanzó **`R1 TTY state not captured`**, registrado a `2026-12-06T05:53:15.3406278Z`.

Los puntos 2 y 3 se deducen del flujo del launcher: ambos `Invoke-R1` debían devolver código cero para alcanzar esa excepción. **No se conservaron sus respuestas crudas**, ni un informe completo del canal: el buffer privado se descartó conforme al diseño. No se afirma que todos los ensayos reales LF/CRLF, eco, timeout o reconciliación hayan pasado.

No se alcanzó `stty -echo -onlcr`, la inspección del directorio ni ningún comando de transferencia. Solo se enviaron las lecturas/prueba neutral anteriores; no se envió `sudo` de preparación ni PHP de instalación en esta corrida.

[host-error.json](lab-w15-p2-r1/host-error.json) conserva la parada; [execution-started.json](lab-w15-p2-r1/execution-started.json) conserva el inicio. No se borraron ni reutilizaron sus marcadores.

## 4. Diagnóstico y corrección preparada, sin reejecución

**Confirmado:** el fallo fue del extractor del estado TTY, posterior al reconocimiento del acuse. El patrón exigía una línea de texto hexadecimal sin decoración. **No se conoce la representación concreta que devolvió la consola**, porque no se retuvo el buffer; no se atribuye el fallo a una secuencia ANSI específica, a sudo o a MySQL.

Las secuencias de control o la presentación interactiva constituyen hipótesis reproducibles con fixtures, no observaciones de esta respuesta. Se conservó el launcher ejecutado en [failed-launcher.ps1](lab-w15-p2-r1/failed-launcher.ps1), SHA-256 `018c80decd57fa7279ab529c4f55d0ae0da253eed37b489aa9342e8dd0cf3700`, y su biblioteca en [failed-channel-contract.ps1](lab-w15-p2-r1/failed-channel-contract.ps1). [launch-contract.json](lab-w15-p2-r1/launch-contract.json) mantiene los hashes que se utilizaron antes del arranque.

Después de apagar se preparó una corrección **solo offline** en los archivos nuevos R1:

- `Get-W15R1TtyCaptureCommand` obtiene `stty -g`, lo codifica en base64 sin saltos y emite un marcador propio de corrida/tag. El estado deja de extraerse como texto humano de toda la consola.
- `Read-W15R1TtyState` valida marcador único, run/tag, base64 canónico, UTF-8 estricto, caracteres y cantidad/tamaño de campos. Rechaza códigos, saltos finales e identidades ajenas.
- `w15-p2-r1-run.ps1` utiliza ese lector tipado en lugar del regex aplicado a texto crudo.

[tty-offline-selftest.json](lab-w15-p2-r1/tty-offline-selftest.json): **15 aserciones finales aprobadas**, con fixtures LF/CRLF, prefijos de control sintéticos, eco, corrida ajena, formato incompleto e intento de inyección. El primer ensayo detectó que `$` podía aceptar un salto final; se corrigió a `\z` y se conservó el diagnóstico en [tty-test-initial-failure.json](lab-w15-p2-r1/tty-test-initial-failure.json).

**La corrección no se ejecutó contra la VM.** Los hashes del contrato de lanzamiento fallido y su marcador permanecen congelados; no se actualizaron para permitir otro intento ni se elimina la guarda de no repetición.

## 5. Directorio incierto y transferencia

| Objeto / operación | Resultado |
| --- | --- |
| `/opt/w15/p2-0001` | Sigue **sin inspeccionar**. Su posible creación corresponde al comando incierto de P2. R1 no lo borró, renombró, reutilizó ni modificó |
| `/opt/w15/p2-r1-0001` | No se envió su creación |
| Sentinel de reconciliación | Preparado en código; no se creó |
| Paquete y entrypoint | No transferidos ni ejecutados |
| Journal SQL R1 / exportación del huésped | No existen como resultados de instalación; no se fabricaron archivos vacíos para simularlos |

No hay una instalación parcial SQL acreditada. El último estado SQL demostrado sigue siendo P0: tabla técnica única con `(1,42)`. **No se releyó esa fila en R1.** Una futura recuperación tendrá que inspeccionar el directorio antes de repetir preparación y hacer preflight SQL fresco; no asumir ausencia de objetos por el informe anterior.

## 6. Preflight SQL, permisos y estructura

| Verificación requerida | Estado real R1 |
| --- | --- |
| Versión, UUID, datadir, namespace, SQL mode, cuentas/roles/grants frescos | **No alcanzada** |
| Tabla técnica única, fila y ausencia de ERP | No revalidadas por SQL |
| Prueba de concesión/revocación mínima | No ejecutada |
| Provisionador | No se envió ACCOUNT UNLOCK; el último bloqueo verificado continúa siendo el de P0 |
| Restauración de permisos | Sin concesiones que revocar; no se presenta una lectura nueva de grants finales |
| DDL | **0 enviados / 0 confirmados** |
| 35 tablas, 72 FK, 13 CHECK y 79 UNIQUE incluidas PK | **Siguen siendo definiciones esperadas; no instaladas ni comprobadas por R1** |
| Columnas generadas, control durable y claves circulares | Validación SQL pendiente |
| Negativos SQL / negocio | No ejecutados |

Se reejecutó el verificador aislado de estructura con salida **nueva R1**: **910 aserciones y 471.459 comprobaciones de metadata simulada**, cero drivers PDO y cero SQL. [offline-selftest.json](lab-w15-p2-r1/offline-selftest.json). Son pruebas de lógica real del comparador con dobles; no prueban aceptación ni restricciones MySQL.

No se reescribió SQL, no se ejecutaron migraciones generales, `up()`, seeders, backfill o DML comercial. La cuenta administrativa no actuó como ejecutora DDL: no hubo conexión SQL alguna del instalador.

## 7. Cierre y preservación

Se solicitó ACPI y se esperó el apagado ordenado. VirtualBox registra el cambio a `poweroff` en `2026-12-06T05:53:48.365Z`. Se retiró el UART de mantenimiento y se comprobó nuevamente la ausencia de NIC, ISO y publicación de puertos. No se forzó el apagado ni se destruyó disco/directorio alguno.

[verification.json](lab-w15-p2-r1/verification.json): **972 archivos previos preservados por SHA-256**, sin cambios en fuentes financieras, configuración, migraciones, políticas y evidencias anteriores del conjunto sellado. Los hashes del perfil/manifiesto y la entrega P2 permanecen intactos. No se accedió a las bases protegidas, `salon_lab_core`, su datadir, otras VMs o secretos de otros laboratorios.

No se releyeron las 742 filas históricas o W11; sus evidencias se conservaron y no se alteró su diferencia documentada C$37,50. Las escrituras normales de arranque/login/apagado de la VM no se presentan como preservación bit a bit de su disco.

No quedaron conexiones PDO o named locks propios del instalador: nunca se abrió esa etapa. La sesión OS terminó con el apagado; la cuenta estructural no fue intervenida. Las puertas empresariales permanecen sin cambios. No se utilizó Git.

## 8. Dictamen y condición de continuación

**NO-GO para P3: el criterio estructural de R1 no se cumplió.** No se declara recuperado el canal completo ni instalado el esquema.

La sección 4 autorizada exige: «Si el canal falla nuevamente, detenerse sin SQL». Se aplicó esa condición y **no hubo segundo arranque**. La reanudación requiere autorización nueva, preservando P2/R1 y sus marcadores.

La recuperación deberá comprobar primero, mediante frames tipados no sensibles, el estado TTY y los ensayos reales de canal; después inspeccionar `/opt/w15/p2-0001`. Una nueva corrida debe conservar directorios/evidencia anteriores y rechazar contenido inesperado. Solo tras acreditar el canal y el preflight SQL podrá utilizar el mismo manifiesto de 178 sentencias, con permisos temporales y comparación real de cada objeto.

No se inicia P3/P4/P5, H03 o H06. La corrección de captura tipada permanece preparada, sin autorización operativa ni habilitación empresarial F1c.
