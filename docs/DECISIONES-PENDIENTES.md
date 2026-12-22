# Decisiones pendientes (tomadas por defecto el 2026-12-22, sin el propietario)

Cada punto se resolvió con la opción más conservadora para no detener el trabajo. El propietario puede revertir cualquiera; ninguna cambia datos de `salon_erp`.

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 1 | Causa del -550 | Se atribuye al **doble envío del POS** con evidencia de `salon_erp` (dos ventas #6 y #7 idénticas a 1 s, dos `ING-`, dos `venta.crear`). No se anulan: anularlas o no es decisión del propietario (con PIN y motivo, por `/ventas/{id}/anular`) | Anular la #7 y dejar el -550 explicado en el motivo del cierre |
| 2 | Clave de envío obligatoria o no | **Opcional en el servidor** (`nullable|uuid`): clientes y pruebas antiguos siguen funcionando; el POS siempre la manda | Hacerla obligatoria en `POST /sales` cuando no haya otros clientes |
| 3 | Clave repetida de otro cajero | **409**, no devuelve la venta ajena | — |
| 4 | Cuándo mostrar el desglose | **Solo cuando el turno quedó cerrado.** Un primer conteo con diferencia y sin motivo congela el conteo pero no muestra el desglose (el cajero podría ajustar el motivo viendo el esperado) | Mostrarlo en cuanto el conteo queda congelado |
| 5 | «Ventas» frente a «cobros» en el desglose | Cobro de crédito = pago de una venta con fila `venta.cobrar` en la bitácora (inmutable, misma transacción) | Columna nueva en `pagos` (`origen`) |
| 6 | Desglose USD | El esperado sigue siendo el saldo físico (`saldos_moneda`); la línea «ajustes y otros» cuadra las líneas contra ese saldo en lugar de inventar un segundo cálculo | Un cálculo USD por documentos que reemplace al saldo físico |
| 7 | Cierres anteriores sin desglose guardado | Quedan con `desglose_cierre = NULL`; su desglose NIO sigue en la fila `caja.cerrar` de la bitácora. No se recalcula hacia atrás | Comando de relleno de solo lectura para mostrarlo |
| 8 | Esperado en el panel | Solo `alvaro`, solo cajas abiertas, se excluyen las de fondo prospectivo; es dato operativo, no del mayor (la regla del panel «solo Libro Mayor» aplica a KPIs financieros) | Mostrarlo también al contador |
| 9 | Fase 2 (bancos) y fase 3 (commits 11-17) | **No se empezaron** por límite de turnos: cambian las cuentas de cobro de BAC/Lafise que fija la caracterización (C2) y necesitan varios ciclos rojo→verde. Empezarlas a medias dejaba código financiero sin cubrir | Retomarlas en la siguiente conversación con el plan de `PLAN-ACTIVO.md` |
| 10 | Pruebas del aborto de las migraciones 000002/000003 con duplicados | No se hicieron (dependen de la fase 3) | — |
| 11 | Saldos iniciales | Asiento único `APE-00001` contra `3.1.1`, USD a la tasa oficial del corte, caja por «cierre de apertura» | Contrapartida `3.1.3`; caja abierta en 0 + transferencia banco → caja |
| 12 | `--env=testing` para migrar | No se usa: resuelve otra conexión. Las migraciones de prueba se aplicaron con un script que toma las variables de `phpunit.xml` y **aborta si la base no es `salon_erp_test`** | — |
