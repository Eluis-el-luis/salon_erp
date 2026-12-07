# LAB-W15-P2 — Instalación estructural: parada anterior a SQL

Fecha local: 2026-12-05; ejecución registrada en UTC el 2026-12-06. **Estado: DETENIDO ANTES DEL PREFLIGHT SQL. No se instaló el esquema.** Se arrancó y autenticó únicamente la VM autorizada, pero el arnés no reconoció el acuse del primer comando de preparación del directorio. Se apagó ordenadamente la VM, sin repetir el intento.

**DDL enviados/confirmados: 0/178. GRANT/REVOKE enviados: 0. ALTER USER enviados: 0. Operaciones comerciales: 0.** No existen resultados SQLSTATE de instalación que puedan declararse aprobados.

## 1. Autorización y artefactos aprobados

El propietario autorizó expresamente en esta conversación el contenido del perfil, las 178 sentencias del manifiesto P1, mantenimiento sin red, permisos temporales, verificación y cierre seguro. [Recibo técnico de alcance](lab-w15-p2/authorization.json); no representa aprobación contable ni autorización comercial.

- Perfil observado: `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91`.
- Manifiesto lógico: `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3`.
- Destino: `salon_demo_f1c`, VM `salon-demo-w15-p0`, UUID VM `54302c6b-b278-4411-aa44-07b6283e9a90`; UUID MySQL aprobado `cc899a60-f0a3-11f1-9888-73d7ddcd6aad`, versión exacta `8.4.13`, datadir `/var/lib/w15-mysql/`.

Se recalcularon ambos hashes, los hashes de entrega P1, compiladores, fuentes de migración y el inventario. Los 178 prefijos se reprodujeron offline contra el estado esperado, incluida la relación H13 hacia `services`. La matriz de privilegios coincide por sentencia. No se editó el manifiesto aprobado ni se invocó ningún `up()`.

[host-review-v2.json](lab-w15-p2/host-review-v2.json) sella el paquete seleccionado, SHA-256 `17e46d4985cff8f72174d990bac19f35e3632003d060bdebdcf6b26e2f59006a`. **Ese paquete no llegó a transferirse al huésped.** Se conservaron las compilaciones offline anteriores, sin borrar ni reemplazar archivos o marcadores de instalación.

## 2. Resolución técnica de versión, sin habilitación empresarial

Se preparó [W15P2StructuralTarget.php](../tests/LabWindows/W15P2StructuralTarget.php), contrato exclusivo de instalación que fija **8.4.13**, UUID, esquema, puerto, socket, datadir, motor, SQL mode y cuentas. Su autoridad procede de los hashes aprobados y del alcance estructural, no de parámetros del cliente o de un rango de versiones.

No implementa `CashRefundAuthorization`, no se registra en Laravel y no habilita F1b/F1c. El `TargetProfile` empresarial que exige 8.4.3 permanece intacto. El perfil observado original tampoco se transformó en un perfil comercial SEALED.

La revisión documental de [ALTER TABLE](https://dev.mysql.com/doc/refman/8.4/en/alter-table.html), [FK](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html) y [notas 8.4.13](https://dev.mysql.com/doc/relnotes/mysql/8.4/en/news-8-4-13.html) respalda el contrato de instalación previsto. **El contraste fresco de esa identidad y compatibilidad con la instancia no se alcanzó.** No se atribuyen las pruebas Windows 8.4.3 ni los dobles offline al MySQL de esta ejecución.

## 3. Operaciones realmente realizadas

| Etapa | Resultado acreditado |
| --- | --- |
| Verificación local | Perfil, manifiesto, fuentes, matriz y estados virtuales coincidentes; sin SQL |
| Primer lanzamiento | Windows bloqueó el archivo por ExecutionPolicy antes de ejecutar el arnés. Se utilizó después `powershell.exe -NoProfile -ExecutionPolicy Bypass -File …`, limitado al proceso, sin cambiar la política persistente |
| Arranque | VM propia iniciada headless, sin habilitar NIC/NAT ni montar ISO |
| Canal de mantenimiento | PID/parentesco del servidor de named pipe verificado contra la VM; autenticación OS por consola privada, sin contraseña en argumentos, evidencias o transcript |
| Preparación de directorio | Se envió `sudo -n test ! -e /opt/w15/p2-0001 && sudo -n mkdir -m 0700 /opt/w15/p2-0001`, seguido de un marcador de resultado. El acuse no fue reconocido |
| Transferencia / SQL | No se inició la transferencia del paquete. No se ejecutó el entrypoint PHP, no se abrió PDO del instalador y no se emitió DDL, concesión o desbloqueo SQL |
| Cierre | ACPI ordenado, espera de `poweroff`, UART desactivado/desconectado y comprobación final de aislamiento |

El marcador host de inicio es [execution-started.json](lab-w15-p2/execution-started.json), `2026-12-06T05:32:03.6762432Z`. La parada se registró a `05:33:56.8342383Z` en [host-error.json](lab-w15-p2/host-error.json). El estado apagado final tiene cambio UTC `05:34:05.764`.

La creación del directorio pudo completarse; **su existencia no está confirmada**. No se retuvo el buffer privado de consola, no hubo exportación del huésped y no se arrancó de nuevo para inspeccionarlo. Esta incertidumbre afecta a un directorio de mantenimiento, no constituye un prefijo SQL instalado. No se borrará para reintentar.

## 4. Incidencia confirmada y corrección offline

El launcher construía sus expresiones regulares dentro de strings PowerShell con comillas simples usando ``\r?`n``. Allí el backtick seguido de `n` permanece literal, por lo que no reconoce un fin de línea real. El patrón del acuse DIRECTORY agotó 60 segundos aunque una respuesta válida hubiera llegado.

Se conservó el launcher ejecutado en [failed-launcher.ps1](lab-w15-p2/failed-launcher.ps1), SHA-256 `ce2a568141ea7f84a212cdc041cf30609365f1ef728395116f5b1b45533f3dae`. Un reproducer offline demuestra que el patrón anterior rechaza `P2|DIRECTORY|0` con CRLF y que `\r?\n` lo reconoce.

Se corrigieron únicamente los patrones de acuse/completado/exportación de [w15-p2-run.ps1](../tests/LabWindows/w15-p2-run.ps1). [w15-p2-regex-selftest.ps1](../tests/LabWindows/w15-p2-regex-selftest.ps1) aprobó **36 aserciones**, incluyendo CRLF/LF, códigos de salida, rechazo de ecos y marcador incorrecto: [regex-selftest.json](lab-w15-p2/regex-selftest.json).

**El launcher corregido no se ejecutó.** La causa demostrada es el fallo del reconocedor. No hay evidencia suficiente para afirmar cuál fue el resultado real del comando `mkdir`, ni para atribuir la parada a MySQL, permisos SQL, tipos o constraints.

Se respetó la instrucción de P2: «Ante cualquier fallo […] No reanudar sin autorización nueva». No se eliminaron marcadores, repitieron comandos de instalación o hicieron nuevos intentos de arranque.

## 5. Arnés preparado y pruebas aisladas

Los archivos nuevos quedan disponibles para revisión, sin habilitación operativa:

| Archivo | Responsabilidad / límite |
| --- | --- |
| `W15P2StructuralTarget.php` | Identidad exacta y comparación de grants por usuario/host/objeto/privilegio; solo instalación |
| `W15P2Expression.php` | AST restringido para CHECK y GENERATED; literales, charset y representación de metadata; no ejecuta expresiones |
| `W15P2Inspector.php` | Comparación de columnas/orden/tipos/defaults, índices, FK/acciones, CHECK ENFORCED y expresiones |
| `w15-p2-install.php` | DDL exclusivamente con provisionador, verificación de prefijo completo, journal de intención/retorno/confirmación y revocación por sentencia |
| `w15-p2-cleanup.php`, `w15-p2-guest.sh` | Limpieza independiente y cierre de cuenta, únicamente después de un preflight acreditado; no se ejecutaron |
| `w15-p2-environment.php` | Namespace, proceso MySQL, usuarios y ejecutores; no se ejecutó |
| `w15-p2-prepare.py` | Paquete de fuentes/DDL cerrado, hashes, recibo y revisiones offline separadas |
| `w15-p2-selftest.php` | **910 aserciones** y **471.459 comprobaciones de metadata sobre fixtures simulados**, para los 178 prefijos |
| `w15-p2-run.ps1` | Arranque/canal privado/transferencia/cierre; versión fallida preservada y versión corregida sin ejecutar |
| `w15-p2-collect.py` | Verificación futura de exportación/journal/preservación; no se ejecutó por ausencia de exportación |

[offline-selftest.json](lab-w15-p2/offline-selftest.json) distingue explícitamente los dobles de metadata y el fixture de expresión histórico 8.4.3. Se utilizó PHP host con `-n`, **cero drivers PDO** y sin bootstrap empresarial. Estos resultados no prueban constraints ni durabilidad MySQL. No se ejecutó suite general.

## 6. DDL, constraints y privilegios: estado real

| Elemento | Resultado P2 |
| --- | --- |
| 178 sentencias | **Cero enviadas y cero confirmadas** |
| 35 tablas / 72 FK / 13 CHECK / 79 UNIQUE incluidas PK | Continúan siendo el contrato esperado; **no instalados ni verificados por P2** |
| CHECK ENFORCED, GENERATED y FK circulares | Acreditación SQL pendiente |
| Identidad, grants, roles y estado de conexiones SQL frescos | No alcanzados |
| Prueba temporal de permisos sin DDL | Preparada, no ejecutada |
| GRANT/REVOKE / ACCOUNT UNLOCK / ACCOUNT LOCK | Ninguna sentencia emitida; no hubo permisos temporales que revocar |
| Writer / observador | No intervenidos; no se afirma lectura nueva de sus grants |
| Provisionador | Bloqueado según última evidencia P0; no se envió desbloqueo. Su bloqueo no se releyó en P2 |
| Negativos SQL | No autorizados expresamente como DML; no ejecutados |

El último estado SQL acreditado sigue siendo P0: únicamente `w15_technical_probe` con `(1,42)`. No se releyó esa fila en P2. La intervención no envió ningún comando que pudiera alterarla. Tampoco se inventaron entradas de `migrations`, objetos restaurados o un rollback DDL.

## 7. Aislamiento, cierre y preservación

[maintenance-channel.json](lab-w15-p2/maintenance-channel.json) acredita el canal con VBoxHeadless PID **3788**, parentesco **11960 → 9072 → VBoxSVC 9504**, vinculado al UUID propio. No se terminaron procesos ajenos ni se inició otra VM.

[vm-before.txt](lab-w15-p2/vm-before.txt) y [vm-after.txt](lab-w15-p2/vm-after.txt) acreditan identidad, VDI propio, ocho NIC `none`, ambos slots ISO `none`, sin compartidos ni puertos publicados. El estado final es **poweroff**, todos los UART desactivados, sin VRDE/USB/portapapeles. Una consulta VirtualBox adicional de solo lectura confirmó el cierre.

[verification.json](lab-w15-p2/verification.json): **938 archivos previos sin cambios**, comparados por SHA-256, incluyendo fuentes financieras, configuración, migraciones, políticas y evidencias W01–P1 dentro del conjunto sellado. No se accedió a bases protegidas, `salon_lab_core`, datadirs o secretos de laboratorios anteriores.

Las 742 filas históricas y W11 con diferencia C$37,50 no se releyeron; sus evidencias permanecen intactas. No se afirma que el disco de la VM no haya recibido escrituras normales de arranque/apagado del sistema operativo. Las únicas modificaciones de VM previstas fueron el UART temporal propio y su cierre; no se alteraron red, configuración MySQL, Guest Additions o paquetes.

No quedó una sesión SQL del instalador ni un named lock suyo: el entrypoint nunca se transfirió ni ejecutó. La sesión OS de mantenimiento fue terminada por el apagado ordenado. No se realizó Git ni se modificaron reglas económicas o autorizadores empresariales.

## 8. Condiciones de recuperación y entrada a P3

**P2 no satisface su criterio de aceptación y P3 permanece bloqueado.** La recuperación necesita autorización nueva, como exige la sección 6 de P2, para:

1. Arrancar únicamente esta VM sin red e inspeccionar el posible directorio `/opt/w15/p2-0001`, conservándolo junto al marcador original.
2. Utilizar una nueva corrida/evidencia de recuperación, sin borrar marcadores, con el reconocedor corregido y probado antes de arrancar.
3. Rehacer identidad y preflight SQL completos con conexiones nuevas. Si aparece cualquier objeto ERP o prefijo inesperado, detenerse; no ejecutar desde posición 1 por suposición.
4. Mantener exactamente los hashes y 178 DDL aprobados, así como la matriz temporal. Cualquier cambio de contrato requiere revisión explícita.
5. Instalar y comparar metadata real sentencia por sentencia, restaurar grants, verificar ACCOUNT LOCK y apagar la VM.

Solo una instalación íntegra y comprobada permitiría plantear P3. Siguen pendientes para etapas funcionales el código ERP transferido, autoload, `ext-gd`, launcher Laravel, contratos SQL/modelos y autoridades reales. No se habilitó F1c ni se inició P3/P4/P5, H03 o H06.
