# Pendientes: cambios de la demo que faltan en el principal

Demo: `E:\laragon\www\salon-demo-202612`
Principal: `E:\laragon\www\salon-erp`

## Cambios hechos solo en la demo

1. Rediseño visual del balance general.
2. Mensaje de confirmación al cerrar sesión: no se puede cerrar sesión si la caja no está cerrada. Es una regla de negocio, no solo un mensaje.

## Cómo pasarlos al principal

- Trabajar en la rama `auditoria` del principal.
- No copiar carpetas completas: la demo puede haber divergido en otras cosas. Portar por funcionalidad.
- Ver las diferencias reales entre ambas carpetas con `git diff --no-index <carpeta-principal> <carpeta-demo>` (excluir `vendor`, `node_modules` y `storage`).
- Cada cambio entra con su prueba. La regla de caja abierta/cerrada al cerrar sesión necesita un test en el principal.
- Al terminar, marcar aquí cada punto como hecho y anotar el commit.

## Estado

- [x] Rediseño del balance general (2026-12-23, fase B paso 7; commit en `PLAN-BLOQUE-B.md` §6). Solo la vista `resources/views/accounting/balance.blade.php`, igual a la de la demo: tarjetas de resumen con borde por grupo, tablas neutras y el `<h3>` de la verificación bien cerrado. Sin cambiar cálculos ni datos (mismas variables; `ClasificacionPorTipoTest` fija los totales que muestra).
- [ ] Bloqueo de cierre de sesión con caja abierta
