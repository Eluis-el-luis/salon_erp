# Requisitos pendientes para LAB-03

Fecha: 2 de diciembre de 2026. Lista de preparación; no autoriza ejecución ni aprovisionamiento.

1. **Registro global:** sigue apareciendo sharexd en la consulta Windows de LAB-02B. Retirar únicamente ese registro mediante acción manual autorizada y comprobar después su ausencia. No investigar contenido, historial o uso. No cambiar otras configuraciones de VMs.
2. **Entrega del diagnóstico:** aprobar un medio para colocar exclusivamente los artefactos de lectura en Debian. No habilitar SSH, NAT, host-only, clipboard, Guest Additions o carpetas compartidas por conveniencia. Un medio offline de solo lectura también requiere aprobación antes de crearlo/adjuntarlo.
3. **Ejecución manual:** propietario revisa fuentes/hashes y ejecuta una vez como labrunner; recibe estados pendientes sin reparación automática. Una ejecución administrativa opcional solo con sesión local ya autorizada, sin credenciales dentro del script.
4. **Evidencia del invitado:** Debian/arquitectura, PHP/extensiones, Composer, Node/npm (incluido /opt), MySQL instalado o pendiente, espacio, cuentas/grupos/capacidades, rutas, listeners, montajes y nftables. No declarar estas comprobaciones ejecutadas sin las salidas reales.
5. **Permisos:** acreditar ausencia de sudo, ACL/capacidades/grupos de elevación del runner y protección de manifiestos. El script solo prueba lo observable en su contexto; la revisión administrativa restante será independiente, sin entregar secretos a Codex.
6. **Aislamiento completo:** revalidar NIC/canales VBox y reglas/rutas/listeners del invitado. Eliminar discrepancias solo con autorización nueva; no hacer probes a servidores Windows ni usar APP_ENV como barrera principal.
7. **Capacidad:** evaluar espacio libre real sobre el disco lógico de 26 GiB observado en LAB-02A. Aprobar, si hace falta, expansión o recursos nuevos antes de instalaciones/builds; no limpiar ni redimensionar automáticamente.
8. **Dependencias:** registrar versiones y procedencia; resolver únicamente faltantes demostrados con plan específico. El error de LAB_NODE_VERSION o una ruta sin sufijo linux-x64 no demuestra que Node falte. No reinstalar ni cambiar PATH sin evidencia.
9. **Transferencia de ERP:** revisar de nuevo la lista positiva LAB-01 y sus exclusiones/hashes; no transferir bases, credenciales, evidencia AC-04/AC-05 o datos históricos. La copia candidata no es una distribución operativa completa.
10. **Bootstrap exclusivo:** diseñar y autorizar launcher Linux independiente de tests/bootstrap.php, tests/TestCase.php, XML y workers históricos; una identidad nueva y un esquema permitido por run. Bloquear nombres protegidos, destinos alternativos y credenciales de provisión.
11. **Provisión SQL:** autorización expresa para inicialización/DDL/cuentas/grants/fixtures sintéticos, con perfil/versiones/hashes concretos. Runtime sin DDL ni administración. Identidad SQL se comprobará solo en esa fase contra MySQL local nuevo.
12. **Puertas:** diseño experimental H03/H06 separado de certificación de resultados; R01 permanece cerrado. Sin fallback legacy ni cambios de políticas AC-05, nómina o valoración.
13. **Plan de pruebas B:** selección exacta de escenarios, conexiones dobles cuando corresponda, barreras reales de concurrencia y pruebas de rollback sin transacción PHPUnit exterior que oculte commits. Nada de suites generales, RefreshDatabase o seeders históricos.
14. **Mantenimiento A:** cualquier adquisición futura con Internet será una ventana distinta de los ensayos SQL offline. Scripts de instalación no están incluidos ni autorizados por el script diagnóstico de lectura.

LAB-02B se detiene con los artefactos preparados. No inicia LAB-03, una VM, un servidor SQL o un canal remoto.
