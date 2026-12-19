# DEMO-07 — Registro consolidado de intervenciones FIX01, FIX02 y FIX03

**Proyecto:** Salon ERP  
**Fecha del registro:** 8 de diciembre de 2026  
**Ámbito de intervención:** copia de demostración `E:\laragon\www\salon-demo-202612`  
**Proyecto principal (destino de este documento):** `E:\laragon\www\salon-erp`  
**Base de datos de la demostración:** `salon_demo_202612`  
**Herramienta de intervención:** OpenCode, utilizando NVIDIA Nemotron 3 Ultra 550B A55B  
**Naturaleza:** mantenimiento correctivo puntual y ajuste de interfaz; **sin traslado automático de código al proyecto principal**.

## 1. Resumen ejecutivo

Durante la preparación y evaluación manual del prototipo Salon ERP se identificaron dos defectos observables y una inconsistencia visual. OpenCode realizó tres intervenciones acotadas en la copia de demostración:

| Identificador | Área | Resultado | Estado |
|---|---|---|---|
| DEMO-07-FIX01 | Clientes / Perfil 360 | Corrección del tratamiento de fecha de las citas | Aplicado; comprobado manualmente |
| DEMO-07-FIX02 | Contabilidad / Balance General | Unificación de estilos y jerarquía visual | Aplicado; comprobado visualmente |
| DEMO-07-FIX03 | Autenticación / Cerrar sesión | Visualización global de advertencia por Caja abierta | Aplicado; comprobado manualmente |

Las modificaciones se realizaron **en la copia `salon-demo-202612`**. Su incorporación a `salon-erp` no está acreditada y deberá realizarse más adelante mediante revisión del código y pruebas específicas. No se informaron migraciones, seeders, cambios de esquema ni modificaciones de registros financieros como parte de estas tres intervenciones.

## 2. DEMO-07-FIX01 — Error HTTP 500 en Clientes 360

### 2.1 Hallazgo

Desde el listado de clientes, al seleccionar la acción **«Ver 360»**, la pantalla del perfil devolvía **HTTP 500 / Server Error**. El listado de clientes continuaba operativo.

OpenCode identificó en `resources/views/clients/show.blade.php`, aproximadamente en la línea 220, la expresión:

```blade
{{ $cita->appointment_date->format('d/m/Y H:i') }}
```

El mensaje diagnosticado fue:

```text
Call to a member function format() on string
```

### 2.2 Causa raíz informada

El atributo `appointment_date` del modelo `Cita` llegaba a la vista como una cadena, pero la plantilla lo trataba como un objeto de fecha con método `format()`. Que la columna SQL esté declarada como `DATETIME` no garantiza, por sí mismo, que Eloquent entregue un objeto Carbon.

### 2.3 Cambio aplicado

**Archivo:** `app/Models/Cita.php`.

Se agregó el *cast* `appointment_date => datetime` a la definición del modelo, para que Laravel convierta el atributo al tipo fecha apropiado. La forma mínima reportada fue:

```php
protected $casts = [
    'appointment_date' => 'datetime',
];
```

**Nota de integración:** al trasladar este cambio al proyecto principal, comprobar si ya existen otros casts o un método `casts()`; agregar el atributo sin sobrescribir definiciones vigentes. No se dispone en este registro del diff literal final de la copia demo.

### 2.4 Verificación y resultado

- El usuario volvió a abrir **Clientes → Ver 360**.
- El perfil cargó correctamente y dejó de presentar el error HTTP 500.
- **Estado:** corrección aplicada y verificada manualmente en la demo.

### 2.5 Riesgo residual

El cast podría afectar otros puntos que consuman `appointment_date`; no consta en la evidencia suministrada una regresión automatizada integral. Antes de integrarlo al proyecto principal conviene comprobar agenda, consultas relacionadas y pruebas específicas del modelo.

## 3. DEMO-07-FIX02 — Homogeneización visual del Balance General

### 3.1 Hallazgo

La pantalla **Contabilidad → Balance General** usaba bloques y textos de colores azul, rojo y morado intensos que contrastaban con las convenciones visuales del Dashboard, Libro Diario y Libro Mayor. No se había identificado un error de cálculo asociado a esta solicitud; el objetivo fue exclusivamente estético.

### 3.2 Cambio aplicado

**Archivo:** `resources/views/accounting/balance.blade.php`.

Según el informe de OpenCode, se modificaron únicamente clases de presentación:

| Elemento | Situación previa | Ajuste aplicado |
|---|---|---|
| Tarjetas KPI de Activo, Pasivo y Patrimonio | Bordes y cifras con colores saturados | Bordes discretos esmeralda, ámbar y azul; cifras principales en gris oscuro |
| Encabezados de tablas | Fondos azul, rojo y morado con texto blanco | Fondos `gray-50`, bordes sutiles y texto `gray-800` |
| Filas de detalle | Valores con color según grupo | Valores en `gray-900` para mayor legibilidad |
| Filas de totales | Fondos de color y tipografía saturada | Fondo neutro; acento discreto solo en el importe total |
| Verificación de cuadre | Gradiente azul/morado y bloques de color intenso | Contenedor verde suave y tarjetas internas blancas |

Se conservaron, según el informe, las variables Blade `totalActivo`, `totalPasivo`, `totalPatrimonio`, los conjuntos de cuentas, la fecha de corte, la estructura de iteración y el filtro de fecha.

### 3.3 Comprobaciones informadas

OpenCode reportó:

- Ejecución satisfactoria de `php artisan view:clear` y `php artisan view:cache`.
- Revisión del diff con un único archivo modificado: `resources/views/accounting/balance.blade.php`.
- Conservación de formularios, importes, variables y estructuras Blade.
- Intento de pruebas PHPUnit no completado por una incidencia reportada con la extensión PHP `mbstring`; este punto quedó sin diagnóstico adicional en la intervención.

### 3.4 Verificación visual del usuario

Se revisaron capturas del Balance General modificado. La pantalla presentó encabezados neutros, tarjetas consistentes con el resto del sistema y la verificación de cuadre visible. En las capturas comparadas se mantenían los valores **Activo C$ 2,850; Pasivo C$ 0; Patrimonio C$ 2,850**, por lo que los totales observables no cambiaron respecto de la referencia anterior.

**Estado:** ajuste visual aplicado y comprobado en navegador; **no equivale a una certificación de los cálculos contables**.

### 3.5 Riesgo residual

No se dispone de pruebas automatizadas de regresión para esta intervención. Deben validarse filtros, responsividad, impresión y variaciones de datos al integrar el cambio en el proyecto principal.

## 4. DEMO-07-FIX03 — Advertencia de logout con turno de Caja abierto

### 4.1 Hallazgo

Con sesión iniciada como propietario (`rol alvaro`) y un turno de Caja abierto, al pulsar **«Salir»** desde Dashboard, Clientes u otras páginas, el navegador recargaba la pantalla y el usuario permanecía autenticado **sin mostrar una explicación visible**. La interfaz de Caja y Arqueo sí informaba de la existencia de un turno abierto.

La restricción que impide cerrar sesión con una Caja abierta es una regla de seguridad y control de operaciones que **debía mantenerse**.

### 4.2 Causa raíz informada

En `app/Http/Controllers/AutenticacionController.php`, método `logout()`, se utilizaba `withErrors(['error' => '...'])`. Esa API coloca el mensaje en la bolsa de errores de validación de Laravel (`$errors`).

Sin embargo, el layout principal (líneas aproximadas 311–324 según el diagnóstico) invocaba las notificaciones globales *toast* a partir de `session('info')`, `session('success')` y `session('error')`, no a partir de la bolsa `$errors`.

El controlador bloqueaba correctamente el cierre de sesión, pero la notificación no se presentaba en las páginas ordinarias.

### 4.3 Cambio aplicado

**Archivo:** `app/Http/Controllers/AutenticacionController.php`, aproximadamente línea 75.

Se sustituyó la respuesta con `withErrors(...)` por `with('error', '...')`, utilizando un mensaje flash compatible con el mecanismo de notificaciones globales existente.

**Equivalencia conceptual:**

```php
// Anterior: mensaje en la bolsa de validaciones.
return back()->withErrors(['error' => '...']);

// Nuevo: mensaje flash interpretado por el layout.
return back()->with('error', '...');
```

Los textos `...` son ilustrativos; no representan el diff literal del mensaje.

### 4.4 Verificación y resultado

- OpenCode informó que la validación de Caja abierta y el bloqueo de logout permanecieron intactos.
- El usuario pulsó **«Salir»** con un turno abierto y confirmó que ahora aparece el mensaje de advertencia.
- La sesión permaneció autenticada, como corresponde a la regla vigente.
- **Estado:** corrección aplicada y verificada manualmente para el bloqueo con Caja abierta.

### 4.5 Prueba aún pendiente

La prueba complementaria **«Caja cerrada → logout normal hacia login»** no está documentada como ejecutada después de FIX03. No conviene cerrar un turno con transacciones solo para completar esta prueba; puede realizarse en un escenario sintético separado.

## 5. Inventario consolidado de archivos modificados

| Intervención | Archivo de la demo | Naturaleza |
|---|---|---|
| FIX01 | `app/Models/Cita.php` | Cast de fecha `appointment_date` |
| FIX02 | `resources/views/accounting/balance.blade.php` | Clases y marcado visual del Balance |
| FIX03 | `app/Http/Controllers/AutenticacionController.php` | Tipo de mensaje de rechazo al cerrar sesión |

**Importante:** esta tabla registra los cambios informados, no reemplaza la revisión del diff real. Ninguna de estas modificaciones debe aplicarse ciegamente al proyecto principal si su implementación ha evolucionado.

## 6. Controles, limitaciones y decisiones de seguridad

1. Las tres intervenciones se realizaron en el entorno aislado de demostración, con datos sintéticos.
2. No se autorizó alterar la regla de Caja abierta, el RBAC ni procesos de ventas y contabilidad.
3. No se informó ejecución de migraciones, seeders o escrituras SQL asociadas a estas correcciones.
4. La validación de FIX01 y FIX03 fue manual desde el navegador; FIX02 se verificó visualmente y con compilación de vistas reportada.
5. No consta una suite de regresión completa posterior a los tres cambios.
6. El prototipo permanece distinto del ERP principal y **no debe considerarse listo para producción** por estas correcciones.

## 7. Recomendaciones para integrar al proyecto principal

Se propone registrar este documento en:

`E:\laragon\www\salon-erp\docs\DEMO_07_FIX01_FIX02_FIX03_REGISTRO_INTERVENCIONES.md`

La ubicación del informe **no significa que las modificaciones estén incorporadas al código de `salon-erp`**. Cuando se retome el desarrollo principal:

1. Comparar cada uno de los tres archivos entre `salon-demo-202612` y `salon-erp`, sin incluir `.env`, secretos ni datos de la demo.
2. Verificar si el defecto persiste en el proyecto principal antes de aplicar el cambio.
3. Integrar los cambios individualmente y revisar sus efectos sobre el código vigente.
4. Ejecutar las pruebas de regresión pertinentes; incluir el escenario de Caja abierta y el de Caja cerrada para FIX03.
5. Registrar commits separados por corrección e indicar explícitamente si quedó integrada, adaptada o descartada.
6. Mantener en un seguimiento independiente los pendientes de estabilización del ERP principal (incluyendo reversibilidad, inventario, agenda y pruebas contables), sin deducir de este informe que estén resueltos.

## 8. Cierre

Las intervenciones **DEMO-07-FIX01, FIX02 y FIX03** resolvieron, respectivamente, un error de ejecución del Perfil de Clientes 360, una inconsistencia visual en el Balance General y una falta de información al usuario durante el intento de cerrar sesión con Caja abierta.

El resultado mejora la estabilidad observable y la usabilidad de la copia de demostración. Queda pendiente la integración controlada al ERP principal y la validación de regresión correspondiente.

**Estado documental:** consolidado a partir de los reportes de OpenCode y las comprobaciones manuales del usuario. No constituye una auditoría independiente del repositorio ni del historial de Git.
