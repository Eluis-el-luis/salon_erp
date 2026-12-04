# SGA-ERP-F1A — Contención segura de restitución heredada H04

Fecha: **2026-12-03**. Resultado: **F1a implementada y verificada mediante pruebas aisladas: 26 casos, 188 aserciones aprobadas, cero fallidas.** No se ejecutó SQL ni se abrió una conexión al laboratorio o a bases históricas. No se implementaron F1b/F1c ni se habilitaron H03/H04-B/H06.

Autoridad: solicitud SGA-ERP-F1A y decisiones internas DEC-03/DEC-04 de [SGA-ERP-DEC-01 v1.0](DECISIONES_PROVISIONALES_PROTOTIPO.md). No se atribuye aprobación al contador ni al propietario.

**El defecto monetario W11 no está corregido.** Esta entrega impide nuevas restituciones por el mecanismo heredado inseguro. La restitución prospectiva exacta queda para F1b.

## 1. Reconocimiento acotado y entrada intervenida

Se revisaron `VentaController::anular`, `InventarioService::revertirPorVenta` y sus auxiliares de producto/volumen/lote, `AnulacionVentaService`, `InventarioFraccionableService`, autorización PIN, comisión pagada, bloqueos de agenda/venta y detección de efectos originales. Referencias: [H04-R](H04_R_DISENO_CORRECCION_VALORACION.md), [H04-A](H04_A_ANULACIONES_SIN_EFECTOS.md), [H04-B §13](H04_B_REVERSIBILIDAD.md#13-implementación-h04-b-tras-aprobar-la-constatación-retrospectiva), [W10](LAB_W10_ANULACIONES_REVERSAS.md) y [W11](LAB_W11_VALORACION_REVERSION_H04.md).

La búsqueda de referencias en `app` y `routes` encontró una sola invocación de negocio a `revertirPorVenta`: `VentaController::anular`, línea 811. La entrada del servicio es pública; por ello la contención se implementó allí, para que una llamada directa tampoco pueda evitarla. Los auxiliares `revertirProductoFisico`, `revertirVolumen` y `devolverUnidadesALoteReciente` son protegidos; no se encontraron otras entradas públicas que los invoquen. No se afirma cobertura de código externo o de una subclase futura que expusiera deliberadamente esos auxiliares.

El legado compara cantidades, pero no registra la asignación histórica por lote ni un contrato suficiente de recepción. No existe una excepción segura basada en lote único o costo constante. Se bloquea temporalmente la entrada completa; no se decide elegibilidad a partir del saldo o la receta actuales.

## 2. Código funcional modificado

Único archivo funcional cambiado: [app/Services/InventarioService.php](../app/Services/InventarioService.php).

`revertirPorVenta`, desde línea 524, conserva la adquisición de bloqueos y sustituye el antiguo recorrido de restitución por una excepción incondicional de dominio:

```php
public function revertirPorVenta($venta): void
{
    $this->bloquearEfectosVenta($venta);

    // F1a / DEC-03: el legado no conserva asignaciones históricas de lotes
    // ni evidencia de recepción. Cantidades o costos coincidentes no bastan.
    // V2 restituye por su servicio y contrato propios; no hay fallback aquí.
    throw new ContabilidadException(
        'La restitución de inventario de esta venta está bloqueada: el mecanismo heredado no acredita '
        .'los lotes consumidos ni la recepción física. Requiere conciliación y una restitución documentada.'
    );
}
```

Se actualizaron únicamente los comentarios del bloqueo para no presentarlo como acreditación de una devolución exacta. Los métodos protegidos heredados permanecen sin cambios, pero ya no son alcanzados por esta entrada pública. No se modificaron FIFO, promedio móvil, costos, asientos, pagos o selección de lotes.

`bloquearEfectosVenta` conserva el requisito de transacción activa mediante sus bloqueos de usuarios/artículos. En el controlador, agenda y venta ya se bloquean antes de clasificar estado y efectos. Al rechazar, la excepción llega al catch de dominio existente, que hace rollback y devuelve el mensaje al usuario. El servicio no agrega transacción ni commit y no se apropia del rollback de un llamador directo.

No se cambió `VentaController`, `ContabilidadService::reversarVenta`, PIN, reglas de comisión pagada, agenda, `AnulacionVentaService`, `CapturaConsumoService`, `InventarioFraccionableService`, `PrestacionCompartidaService` o configuración de puertas.

## 3. Caminos permitidos y rechazados

| Camino | Comportamiento tras F1a |
| --- | --- |
| Borrador o retenida sin pagos, comisiones, kárdex o asientos | Anulación documental existente permitida; no llama a restitución ni crea efectos ficticios. |
| Borrador/retenida con efectos contradictorios | Rechazo original de conciliación conservado. |
| Venta aplicada heredada, pagada o emitida | Restitución bloqueada antes de cualquier mutación de negocio, incluso con salida documentada de igual cantidad. |
| Costo constante o lote único | No constituyen excepción. |
| Aplicada sin fuentes o sin líneas físicas | También bloqueada en esta ruta conservadora; ausencia de movimiento no se convierte en permiso de anulación aplicada heredada. |
| Venta ya anulada | Rechazo original «ya está anulada», anterior a la nueva contención. |
| Comisión ya pagada | Rechazo original de nómina, anterior a la nueva contención. |
| PIN ausente, mal formado, incorrecto o propio de cajera | Rechazo del trait real antes de abrir transacción. |
| V2 con restitución validada por su contrato | Mantiene el encaminamiento a `InventarioFraccionableService`; no visita `revertirPorVenta`. No se habilita aquí. |
| V2 sin restitución | Mantiene el encaminamiento que omite restitución y conserva COGS al solicitar reversión; no se modifica el contrato. |
| Error del preparador o restituidor V2 | Se propaga al manejo existente de validación/dominio; no hay fallback hacia el legado. |
| Llamada directa al servicio heredado | Rechazo; sin transacción activa falla primero el requisito existente. |

Las restricciones de agenda y H06 permanecen en sus posiciones existentes. No se habilita anulación de servicio prestado, devolución parcial, nueva modalidad sin restitución o recepción de fraccionables por esta guarda.

El log de autorización PIN sigue ocurriendo antes de la transacción conforme a su contrato existente. No es prueba de recepción ni de commit; el rechazo conserva ese comportamiento. «Sin mutaciones al rechazar» se refiere a documentos, inventario, pagos, comisiones y contabilidad, no a eliminar ese registro de seguridad.

## 4. Arnés aislado y garantías de ejecución

Archivos nuevos de pruebas:

- [tests/Support/h04-f1a-bootstrap.php](../tests/Support/h04-f1a-bootstrap.php): solo autoload Composer; rechaza SAPI distinto de CLI, `php.ini` cargado o cualquier driver PDO disponible.
- [tests/Support/H04ContainmentMemory.php](../tests/Support/H04ContainmentMemory.php): doble explícito de conexión, filas y transacciones en arrays. Interpreta las consultas generadas permitidas; nunca envía SQL. PDO está prohibido y operaciones no previstas fallan.
- [tests/Support/H04ContainmentTestCase.php](../tests/Support/H04ContainmentTestCase.php): aplicación mínima, actores sintéticos, PIN/validador/bcrypt/rate limiter reales sobre memoria, sesión/caché aisladas y controlador real.
- [tests/Isolated/H04F1a/H04LegacyContainmentTest.php](../tests/Isolated/H04F1a/H04LegacyContainmentTest.php).
- [tests/Isolated/H04F1a/H04V2RoutingContainmentTest.php](../tests/Isolated/H04F1a/H04V2RoutingContainmentTest.php).

Las pruebas están fuera de los directorios Unit/Feature descubiertos por el `phpunit.xml` histórico y se seleccionan por archivo. Cada archivo corre en su propio proceso PHP. No se usa `tests/bootstrap.php`, `tests/TestCase.php`, `.env`, Artisan ni un launcher histórico. PHP `-n` carga únicamente `mbstring` adicional; no se cargan drivers MySQL/SQLite. No hay una identidad SQL o configuración empresarial simulada para superar una puerta.

El doble registra **intentos** de UPDATE/INSERT/DELETE sin borrarlos cuando simula rollback. Los rechazos exigen lista vacía de intentos y snapshot completo idéntico: no se acepta escribir y luego ocultarlo con un rollback simulado. El nivel final del doble es cero. Los registros de `FOR UPDATE` prueban el recorrido/generación de consultas bajo transacción simulada, **no adquisición de locks InnoDB**.

## 5. Pruebas ejecutadas y resultados

PHP CLI **8.3.30** de Laragon, PHPUnit del repositorio, sin configuración PHPUnit histórica. Comandos reproducibles, ejecutados separadamente:

```powershell
& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -n -d extension_dir=E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/ext -d extension=mbstring vendor/phpunit/phpunit/phpunit --no-configuration --do-not-cache-result --colors=never --bootstrap tests/Support/h04-f1a-bootstrap.php tests/Isolated/H04F1a/H04LegacyContainmentTest.php

& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -n -d extension_dir=E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/ext -d extension=mbstring vendor/phpunit/phpunit/phpunit --no-configuration --do-not-cache-result --colors=never --bootstrap tests/Support/h04-f1a-bootstrap.php tests/Isolated/H04F1a/H04V2RoutingContainmentTest.php
```

| Selección final | Casos | Aserciones | Resultado |
| --- | ---: | ---: | --- |
| Flujo heredado/controlador/PIN/servicio público | 22 | 158 | Aprobado, cero fallos |
| Encaminamiento V2 y rechazo sin fallback | 4 | 30 | Aprobado, cero fallos |
| Total de casos distintos | **26** | **188** | **Cero fallos** |

Los mismos casos también pasaron durante preparación, antes de ubicarlos fuera del descubrimiento histórico; no se suman otra vez. No hubo errores de ejecución en las pruebas focalizadas. Se verificó sintaxis con PHP `-n -l` en los seis PHP nuevos/modificado: sin errores. No se ejecutó suite general ni formatter con escritura.

Correspondencia con la aceptación solicitada:

- **A:** borrador y retenida limpios confirman solo su cambio documental, conservando tablas físicas/financieras.
- **B/C:** pagada/emitida, costo constante y posterior distinto, con o sin fuentes, rechazan explícitamente; cero intentos de escritura, filas intactas y rollback simulado.
- **D:** documento ya anulado conserva su mensaje original.
- **E:** PIN real del supervisor permite avanzar; PIN ausente/formato incorrecto/propio de cajera/incorrecto rechazan antes de transacción. Comisión pagada conserva rechazo. La delegación de restricciones de agenda también se comprueba con un rechazo centinela de agenda.
- **F:** ramas V2 física y sin restitución conservan selección y argumento de conservar costos. Preparador V2 real rechaza intención ausente; restituidor V2 real rechaza evidencia inválida sin caer al legado. La puerta real se comprueba cerrada en el archivo heredado sin identidad histórica, incluso con bandera aislada encendida.
- **G:** invocación pública directa a `revertirPorVenta` también rechaza; no hace commit/rollback propio. Los auxiliares siguen protegidos; búsqueda acotada de todas sus referencias en `app/routes` sin otra entrada pública.

### Límite explícito de las pruebas V2

El archivo V2 sustituye **solo en su proceso de pruebas** la capacidad estática H03 por un doble explícito y la contabilidad por un registrador de llamadas. En los dos positivos también sustituye preparación y restitución para observar la coordinación del controlador. Esto no altera los archivos o puertas reales, no concede capacidad de ejecución y no utiliza nombres falsos de bases/usuarios. Los negativos ejercitan por separado el preparador y el restituidor reales con evidencia inválida.

Estos ensayos demuestran encaminamiento exclusivo y ausencia de fallback, **no legitimidad física de un retorno V2, cálculo de su costo, guardas satisfechas en un servidor, asiento real o persistencia V2**. El positivo no se presenta como una integración V2. Tampoco se ejercitaron kernel HTTP, middleware/RBAC completo, CSRF, agenda concurrente, scheduler o locks/rollback MySQL.

## 6. Preservación e impacto histórico

Se compararon hashes antes/después de **104 archivos preservados; 104 idénticos**: informes/artefactos W01–W11, evidencia AC-04/AC-05, documentos canónicos de decisiones y H04, y los nueve archivos de controlador/servicios/trait/configuración protegidos en esta intervención. El único archivo funcional cambiado queda fuera de esa lista intencionalmente.

No se consultaron filas de ninguna base. La preservación de datos se sustenta aquí en **ausencia de conexiones/SQL**, no en un cotejo nuevo de tablas. No se alteraron Laragon, servicios MySQL, credenciales, migraciones, esquemas, evidencias anteriores ni Git.

W10 sigue acreditando el comportamiento histórico de su ensayo a costo constante; no se edita su resultado. Una repetición nueva de su venta aplicada bajo el camino heredado ahora debe rechazarse: es el cambio conservador deliberado. Sus expectativas antiguas de restitución positiva no son la expectativa de F1a. La anulación documental limpia sí continúa permitida.

W11 conserva sus **88 comprobaciones aprobadas y un invariante fallido**, kárdex C$387,50, mayor atribuible C$350 y diferencia C$37,50. No se reabrió venta, reasignó lote, modificó promedio o creó ajuste para repararlo. Las ventas históricas aplicadas sin asignaciones ya no se restituyen mediante esta ruta, aunque antes se permitiera.

## 7. Riesgos residuales y regresión pendiente

La contención es deliberadamente amplia: también bloquea ventas aplicadas sin inventario físico en el recorrido heredado y casos aparentemente simples que carecen del contrato completo. No se introduce una modalidad alternativa para poder anularlos. La revisión de historia requiere un alcance autorizado propio; una excepción futura no puede basarse solo en cantidad/costo coincidentes.

Los auxiliares protegidos antiguos conservan su código, pero no tienen un llamador público de restitución activo en el árbol inspeccionado. Cualquier nueva entrada o subclase de negocio deberá mantener la contención hasta disponer de F1b y pruebas. La búsqueda estática no garantiza el comportamiento de integraciones externas desconocidas.

Pendiente, bajo autorización independiente y exclusivamente en el laboratorio verificado:

1. Rechazo SQL de aplicada heredada con snapshot previo/posterior y observador, incluyendo caso equivalente W11 nuevo y costo constante.
2. Anulación SQL de borrador/retenida limpios y rechazo de efectos contradictorios.
3. Carreras aprobación/anulación y compra/anulación, confirmando que no aparece una ventana de restitución por esta ruta.
4. Validación V2 real solo después de resolver su capacidad de laboratorio sin eludir guardas; incluir física/sin restitución, comisiones y agenda correspondientes.
5. Adaptar expectativas de futuras pruebas seleccionadas al bloqueo F1a, preservando informes y fixtures originales; F1b añadirá casos prospectivos de inversión exacta, no una reescritura de W11.

**Estado técnico final:** F1a completa en el alcance autorizado de contención y regresión aislada. Seguridad SQL integrada pendiente de comprobación independiente; corrección monetaria y trazabilidad prospectiva pendientes de F1b. No se inicia F1b ni F1c.
