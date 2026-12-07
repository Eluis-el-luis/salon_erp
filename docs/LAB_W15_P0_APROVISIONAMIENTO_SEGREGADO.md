# LAB-W15-P0 — Aprovisionamiento segregado F1c

Fecha local: **2026-12-05**. Cierre de infraestructura: **2026-12-06T03:12:23Z**. Autoridad: LAB-W15-P0 y aprobación expresa de NAT temporal exclusivamente para la VM nueva.

**VM e infraestructura técnica aprovisionadas y verificadas: 53 comprobaciones finales satisfactorias, cero fallidas. VM apagada, ocho ranuras NIC sin adaptador, ISO retiradas y UART desconectado. F1c continúa NO AUTORIZADO.** No se instaló esquema ERP/durable ni se ejecutó comercio. El perfil real nuevo queda pendiente de aprobación de hash y de las acreditaciones posteriores descritas abajo.

## Recursos e identidad de infraestructura

- Raíz exclusiva: `E:\salon-lab-w15`, fuera de Laragon y de los laboratorios anteriores. DACL protegida: propietario, Administradores y SYSTEM; material privado separado de la evidencia publicable.
- VM nueva `salon-demo-w15-p0`, UUID generado `54302c6b-b278-4411-aa44-07b6283e9a90`, VirtualBox **7.2.6r172322**. Configuración y disco propios bajo `E:\salon-lab-w15\vm\salon-demo-w15-p0`.
- Configuración: 3072 MiB, 2 vCPU, VDI dinámico de 20 GiB. Host i3-7100U, 2 núcleos/4 hilos, 16 GiB; preflight con 6,3 GiB libres de RAM y 51,5 GiB libres en E:. Sin autostart, carpetas compartidas, portapapeles, arrastre, USB, audio ni VRDE.
- Las cuatro VMs preexistentes se enumeraron para evitar colisiones. Ninguna estaba ejecutándose. Solo se emitieron comandos de arranque/parada/configuración para el UUID nuevo.
- La prueba inicial sin disco ni NIC arrancó mediante NEM/Hyper-V. No se cambió BIOS, Hyper-V ni configuración de Windows. El dato WMI `VirtualizationFirmwareEnabled=false` no se interpretó como imposibilidad sin ensayar el hipervisor real.

## Sistema y procedencia

Base limpia [oficial Debian 12 generic amd64](https://cloud.debian.org/images/cloud/bookworm/latest/), kernel observado **6.1.0-57-amd64 / Debian 6.1.192-3**. No es un clon de otro laboratorio. Tarball de 273.314.896 bytes; disco raw de 3.221.225.472 bytes convertido a VDI independiente y ampliado. El disco VDI tiene UUID **`a0b32a29-412d-4054-ab7f-725b0b3de13b`**, padre **base**, capacidad 20480 MiB y ocupación final observada 2304 MiB.

SHA-512 del tarball, contrastado con `SHA512SUMS` oficial descargado por HTTPS:

`f057d02ca3e388ed6f7e2dccb1d177487dc66fe331266ad0c67cd7f44b42ea3f2df2b72bfd29b50b6e87e4360092ba1bbe1dba5636cdae8e525f06aaa98959b9`

Esta comprobación acredita igualdad con el checksum obtenido del sitio oficial; no se presenta como verificación independiente de firma PGP de la imagen.

Guest Additions procede de la ISO instalada con VirtualBox, copiada y comparada por SHA-256: `740e9a729c944180a165188fd426f9a2e1a2581d654402a1b856f9755a1ffc97`. Se pretende exclusivamente mantenimiento local; no se habilitan X, portapapeles o carpetas compartidas.

## Red de aprovisionamiento

La autorización expresa del solicitante permite una NIC NAT temporal sin puertos publicados. Se exigió un marcador del invitado antes de conectar el cable. La primera guarda cubría rangos privados y servicios NAT; la inspección posterior del host identificó además su VPN en `26.0.0.0/8`, incorporada a la guarda antes de las conexiones de recuperación. **No se afirma que la primera guarda ya excluyera esa dirección VPN.** El bootstrap solo intentó los repositorios públicos; no se ejerció acceso a esa ruta ni se conectaron bases históricas. Las recuperaciones bloquearon host/LAN/VPN y desactivaron IPv6. La excepción del DNS interno de VirtualBox no equivale a autorizar acceso directo a un servidor del host/LAN.

La acreditación final exige retirar todas las NIC y medios de aprovisionamiento, verificar interfaces/rutas/listeners reales y mantener el mantenimiento administrativo fuera de cualquier intervalo armado. Una fotografía de procesos o NAT por sí sola no demuestra exclusión continua.

## Código y dependencias

Paquete allowlist `w15-sources.tar.gz`: **7238 archivos, 86 paquetes runtime** identificados por `composer.lock`, contratos y fuentes durables seleccionadas. Excluye `.env`, `.git`, tests/ejemplos de paquetes, respaldos, logs, caches, bases, claves y archivos temporales. No se invocaron Composer scripts, artisan ni bootstrap empresarial.

- SHA-256 del paquete: `e4b175af87a0098c14802ef7e349878d5807446ecf64184e0aa2a8b1cb02db81`.
- SHA-256 del manifiesto de archivos: `7308ad8e01452833aa269cde8629d0cba0b2ba6cbecbd848497deca1d929a309`.
- Transferencia preparada mediante ISO local propia, sin directorio compartido. El autoload/despliegue de aplicación permanece pendiente; este paquete no acredita por sí solo que el flujo comercial pueda ejecutarse.

## Incidencias comprobadas

1. El primer preparador registró la VM y luego falló por `return$r`. Se corrigió a `return $r` y se recuperó explícitamente solo la VM vacía registrada, sin recrearla.
2. Una construcción incorrecta de reglas ACL dejó temporalmente inaccesible el directorio W15 recién creado. Se reparó exclusivamente su DACL con `icacls`, antes de generar secretos. No se cambiaron políticas de privilegios del host ni recursos anteriores.
3. Lectura concurrente del archivo serie: se corrigió el arnés para abrirlo con `FileShare.ReadWrite`. Solo se publican marcadores/diagnósticos sanitizados.
4. APT no resolvió los repositorios mediante DNS público ni mediante la primera configuración del proxy NAT. Los intentos se detuvieron antes de instalar MySQL o inicializar datos. No se desactivaron firmas, TLS o autenticación.
5. La extracción offline inicial de Guest Additions falló por una dependencia de descompresión todavía no instalada. Se extrajo en el host el componente oficial; no se atribuyó el fallo a rechazo del kernel.
6. VBoxService arrancó, pero Guest Control terminó las sesiones con `VERR_FILE_NOT_FOUND`. Corregir ruta/PAM y renovar la fecha de la contraseña nueva no demostró resolverlo. No se atribuye el fallo a contraseña incorrecta. El instalador userspace completo canceló al detectar los componentes anteriores y esperar confirmación; se conserva su diagnóstico. **Ese backend quedó inactivo, deshabilitado y con condición de mantenimiento no satisfecha.** No se acredita como adaptador operativo.
7. El conjunto de resolvedor del host de VirtualBox y endpoints públicos temporales permitió descargar índices y paquetes firmados. No se aisló cuál cambio DNS fue decisivo. La verificación final no depende de NAT, DNS ni conectividad externa: solo tiene loopback.
8. La inicialización MySQL y su primer arranque fueron lentos. La consola autenticada confirmó progreso real de I/O; no se borró/reinicializó el datadir. `--initialize` terminó y se arrancó la misma instancia. No se atribuye causalidad universal a NEM ni se cambió el hipervisor del host.
9. El bootstrap PHP intentó usar la constante inexistente `PDO::MYSQL_ATTR_CAN_HANDLE_EXPIRED_PASSWORDS`. Se acreditó `defined(...)=false`; no se había creado el esquema técnico. La recuperación `w15-guest-admin-r2.php` utilizó el **cliente MySQL oficial con `--connect-expired-password`**, opción privada root-only y SQL por stdin; después conectó PDO normalmente. Se conservó el script anterior. Sin `--initialize-insecure`, `skip-grant-tables`, contraseña en argv o credenciales administrativas en el runner.
10. Un cliente propio de diagnóstico quedó esperando al cambiar su backend serie antes de cerrar el pipe. Solo se terminó ese cliente identificado por PID/padre/comando; VM y mysqld no se terminaron. Se corrigió cerrar primero el cliente. Otros helpers fueron cerrados únicamente en espera de consola, sin afectar servicios SQL.
11. La verificación offline encontró el nombre `w15-offline-maintenance.sh` ocupado por el instalador inicial de Guest Additions. La guarda impidió sobrescribirlo. Se usó `w15-offline-verification.sh`, conservando el anterior. Otro lector confundía el literal del comando con el marcador de resultado; se corrigió anclar el marcador completo de salida.
12. Durante la continuación la VM estaba **saved**. Se verificaron binario, disco y ausencia de NIC y se reanudó su mismo estado; no se descartó el estado ni se restauró una base. El cierre definitivo fue ordenado, no guardado.
13. El sellado intentó retirar de nuevo un DVD ya ausente. Se corrigió verificar el slot antes de actuar. El verificador inicial esperaba una propiedad UART que VirtualBox omite cuando está deshabilitado: [52/1](lab-w15-p0/verification-initial-check.json). Se corrigió exigir los cuatro UART `off` y ausencia de modos activos. La configuración ya estaba cerrada; no se cambió una expectativa de negocio para aprobarla.
14. La primera relectura del manifiesto comparó JSON UTF-8/CRLF con una serialización LF y rechazó sus bytes. Se verificó igualdad estructural sin escribir el archivo existente; su SHA-256 original se conservó. El verificador vuelve a ejecutarse con éxito y rechaza cualquier diferencia real del manifiesto.

## MySQL, PHP y privilegios efectivos

Identidad obtenida por PDO administrador, writer y observador, conservada en [evidencia SQL final](lab-w15-p0/guest-final/final-identity.json):

| Campo | Valor real |
|---|---|
| MySQL / paquete Oracle | **8.4.13** / `8.4.13.1-1debian12` |
| UUID MySQL | **`cc899a60-f0a3-11f1-9888-73d7ddcd6aad`** |
| Datadir / ejecutable | `/var/lib/w15-mysql/` / `/usr/sbin/mysqld` |
| TCP | `127.0.0.1:3317`, exclusivamente en el namespace privado de `w15-mysql.service` |
| Socket administrativo | `/run/w15-mysql/mysql.sock`; directorio privado `0700` |
| Esquema nuevo | `salon_demo_f1c`, con **una sola tabla técnica** `w15_technical_probe` |
| Motor / roles | InnoDB / `NONE` |
| PHP CLI | **8.3.37**, sin FPM/HTTP de aplicación |
| SHA-256 mysqld | `a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2` |
| SHA-256 configuración MySQL | `f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc` |

SQL mode exacto: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.

Se usaron el [repositorio Oracle MySQL](https://dev.mysql.com/doc/mysql-apt-repo-quick-guide/en/) y el [repositorio PHP Surý](https://packages.sury.org/php/), con `signed-by` exclusivo y verificación APT sin excepciones. Huellas registradas de sus claves obtenidas por HTTPS: Oracle **`BCA43417C3B485DD128EC6D4B7B3B788A8D3785C`**; Surý **`15058500A0235D97F5D10063B188E2B695BD4743`**. Versiones, candidatos, claves y dependencias están en la evidencia; no se presenta como auditoría independiente de cadena de suministro.

| Principal | Permisos de esta etapa |
|---|---|
| Administrador OS `w15prov` / SQL `root@localhost` | Aprovisionamiento privado. Secretos nuevos; fuera del runner y del futuro intervalo armado. |
| `w15_structural@127.0.0.1` | **Cuenta bloqueada**. CREATE del esquema; ALTER/INDEX/REFERENCES únicamente de la tabla técnica existente. Sin concesión global adicional. |
| `w15_writer@127.0.0.1` | SELECT/INSERT/UPDATE exclusivamente sobre `salon_demo_f1c.w15_technical_probe`; USAGE global. Sin DELETE, DDL, FILE ni GRANT OPTION. |
| `w15_observer@127.0.0.1` | Solo SELECT de esa tabla y USAGE. Sin DML ni DDL. |

Las únicas otras cuentas son los tres principales internos bloqueados de MySQL. No existen cuentas anteriores importadas. **No se intentaron contraseñas históricas:** su exclusión se comprobó mediante el catálogo nuevo/grants y aislamiento; no se leyeron secretos previos.

La tabla técnica conserva una fila `(1,42)`. El writer ejecutó INSERT/UPDATE y rollback sobre su fila de sondeo; no quedaron residuos. Se verificaron rechazos efectivos de DDL/GRANT y de DML del observador, **SQLSTATE 42000 / error 1142**. No representa esquema, fixtures o integración del ERP.

## Perímetro demostrado y sus límites

Se separaron `mysql-w15`, `w15-writer` (UID **994**) y `w15-observer` (UID **993**), estos dos sin shell de login. Las unidades PHP fijas usan `PrivateNetwork` + `JoinsNamespaceOf`, código root-owned, `NoNewPrivileges`, capacidades vacías, sistema de archivos protegido y denegación de fork/exec desde PHP. El UID dedicado por sí solo no se considera una barrera suficiente.

Resultados reales de la última ejecución:

- Writer y observador tuvieron PDO/CID diferentes, roles `NONE`, cero transacciones al terminar y namespace de red igual al del mysqld, distinto del namespace principal del invitado.
- **El mismo UID writer fuera de esa unidad**, con su propia credencial legible, no pudo conectar por TCP ni por socket administrativo: **SQLSTATE HY000 / error 2002**. Tampoco pudo entrar al namespace mediante `nsenter`: permiso denegado. [Sondeo externo](lab-w15-p0/guest-final/infrastructure/outside-writer-probe.json).
- Writer/observador no pudieron leer el secreto administrativo o estructural; el observador tampoco pudo leer la credencial writer. El código fue legible y no modificable por el writer.
- Se verificaron los **7238 hashes** transferidos y el SHA-256 de su manifiesto. [Integridad](lab-w15-p0/guest-final/infrastructure/source-integrity.json).
- El invitado final mostró únicamente `lo`, **cero rutas**, cero listeners en su namespace principal y un solo listener MySQL `127.0.0.1:3317` en el namespace privado. Se deshabilitó el resolver innecesario para este ensayo sin red. [Interfaces](lab-w15-p0/guest-final/infrastructure/addresses.json), [rutas](lab-w15-p0/guest-final/infrastructure/routes.json), [listeners](lab-w15-p0/guest-final/infrastructure/mysql-namespace-listeners.txt).
- No se encontraron servidores HTTP/FPM, workers o schedulers del ERP. Se inventariaron servicios del OS, incluyendo red/tiempo y el daemon de shutdown de unattended-upgrades. Los timers APT y cron/atd quedaron deshabilitados o enmascarados; no se afirma que todos los procesos root sean incapaces de modificar el sistema.

La administración final utilizó **consola serie privada**, vinculada al PID/parentesco de la VM propia antes de introducir la credencial nueva por el pipe. No se publicaron contraseña, argv con secretos ni transcript bruto. Se cerró la sesión antes del apagado. El UART quedó deshabilitado y desconectado en la configuración definitiva. Los paquetes/evidencias se transfirieron por medios propios o consola, sin carpetas compartidas.

Estos controles excluyen accesos accidentales/no cooperantes desde procesos sin acceso al namespace y credenciales apropiadas. **No impiden SQL directo dentro del propio proceso writer acreditado**, ni resisten un administrador del host/invitado hostil. El cierre del contrato Laravel/SQL y de los launchers comerciales sigue pendiente. No se acredita separación física de efectivo empresarial.

## Estado final, preservación y perfil

[Acreditación host](lab-w15-p0/host-final.json): VM **poweroff**, cuatro VMs anteriores conservadas en el registro, ninguna otra VM iniciada/configurada, disco VDI independiente, DACL protegida de tres principales y ausencia de rutas reparse bajo la raíz nueva. Las ocho NIC están `none`; no hay ISO, carpeta compartida, puerto publicado, UART activo o VRDE. [Configuración final](lab-w15-p0/final-vm.txt).

[Preservación](lab-w15-p0/preservation-final.json): **951 archivos previos sin cambios**, dentro del alcance sellado de fuentes/configuración/migraciones/documentación/evidencia. No se accedió a las cuatro bases protegidas ni al datadir Windows anterior. No se releyeron sus 742 filas: esa cifra y W11 C$37,50 siguen sustentadas por evidencia previa conservada, no por una consulta SQL nueva.

Comprobación reproducible de la evidencia retenida, sin conexión SQL: `python tests/LabWindows/w15-verify-infrastructure.py`. Resultado final: **53 aprobadas / 0 fallidas**; [detalle](lab-w15-p0/verification-final.json). Son comprobaciones de infraestructura y sondeos técnicos reales, no casos PHPUnit comerciales ni regresión H04/F1c.

Manifiesto nuevo: [f1c-segregated-target.w15-p0.observed.json](../tests/LabWindows/f1c-segregated-target.w15-p0.observed.json).

**SHA-256 sujeto a aprobación: `7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91`.** Estado `PENDING_OWNER_HASH_APPROVAL`; no contiene secretos ni se registra como proveedor. El archivo PENDING original conserva SHA-256 `7b76154be815d54e56d87fe434fbf995a1c90d80efeedf46b9f5749365be251b`.

Archivos añadidos: este informe; evidencia pública bajo `docs/lab-w15-p0/`; scripts exclusivos `tests/LabWindows/w15-*`; manifiesto observado. [Inventario de entrega y hashes](lab-w15-p0/delivery-files.json). Se conservan los scripts de intentos fallidos con sus diagnósticos: **no deben ejecutarse todos ni repetirse inicializaciones a ciegas**. No se modificó código funcional, migraciones, políticas o configuración empresarial. Sin Git de escritura, suites generales, restauraciones o backfill.

## Condiciones para la etapa siguiente — todavía no autorizada

1. Revisar/aprobar el hash del manifiesto real. `TargetProfile` vigente exige **8.4.3** y el servidor real es **8.4.13**: requiere revisión explícita de compatibilidad, sin falsear versión o UUID ni modificar esa guarda en P0.
2. Autorizar por separado la revisión e instalación mínima ERP/F1b/F1c y durable v2. Hoy **no existen** esas tablas ni datos. Validar entonces FK/CHECK/UNIQUE y una matriz de privilegios por objetos reales; la cuenta estructural sigue bloqueada.
3. Preparar autoload/bootstrap aislado, launchers y contratos cerrados SQL/modelos. Los permisos de la tabla técnica no autorizan operaciones empresariales.
4. Acreditar autoridades reales ligadas al PDO, estado durable, fuentes, procesos y coordinación. Drenar mantenimiento administrativo, inmovilizar actualizadores/tareas pertinentes y rechazar cualquier escritor o deriva no acreditados antes de armar.
5. Solo con autorización comercial independiente ejecutar fondos, ventas, pagos, devoluciones, rollback y concurrencia. No hay aprobación contable/empresarial, certificación F1c ni autorización productiva derivadas de P0.

**Se detiene LAB-W15-P0 con infraestructura verificada y capacidad de negocio cerrada.** No se inicia esquema durable, integración comercial, H03 o H06.

## Límites obligatorios

No se han instalado migraciones ERP o durables, ni creado fondos, ventas, pagos, compras o reembolsos. No se han utilizado bases, datadirs, cuentas o secretos anteriores. No se ha modificado el perfil `PENDING_PROVISIONING` original ni ninguna puerta empresarial. La revisión de archivos previos utiliza hashes; no se releyeron filas históricas ni se declara una comprobación SQL nueva de W11.

La cuenta administrativa del hipervisor y root son principales de mantenimiento de confianza. La propuesta no protege frente a un administrador hostil o compromiso del host. Credencial writer compartida o ejecución arbitraria bajo su UID invalidarían el perímetro; UID dedicado o GET_LOCK no bastan.

La instalación futura requiere autorización independiente, manifiesto real nuevo sujeto a aprobación de SHA-256, compatibilidad con TargetProfile, esquema mínimo revisado, control durable y contratos SQL acreditados. No se inicia la fase siguiente.
