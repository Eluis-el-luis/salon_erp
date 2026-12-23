<?php

/*
|--------------------------------------------------------------------------
| BITÁCORA: catálogo de acciones sensibles (fase D)
|--------------------------------------------------------------------------
| clave => etiqueta legible, ámbito y política de motivo.
|
| ambito: 'contable' (lo ve el contador en el panel) u 'operativo' (solo Álvaro).
| motivo: 'si'          obligatorio (BitacoraService lo exige, mínimo 5 caracteres);
|         'condicional' lo exige el llamador según el caso (p. ej. cierre con diferencia);
|         'opcional'    se guarda si viene.
|
| El PIN y los autorizadores por acción (D2) se agregan sobre estas mismas claves.
*/
return [
    'motivo_minimo' => 5,

    'acciones' => [
        'venta.anular' => ['etiqueta' => 'Anulación de venta', 'ambito' => 'contable', 'motivo' => 'si'],
        'producto.eliminar' => ['etiqueta' => 'Eliminación de producto', 'ambito' => 'operativo', 'motivo' => 'si'],
        'descuento.manual' => ['etiqueta' => 'Descuento manual', 'ambito' => 'operativo', 'motivo' => 'si'],
        'caja.abrir' => ['etiqueta' => 'Apertura de caja', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        'caja.cerrar' => ['etiqueta' => 'Cierre de caja', 'ambito' => 'contable', 'motivo' => 'condicional'],
        'caja.reconteo' => ['etiqueta' => 'Reconteo del arqueo', 'ambito' => 'contable', 'motivo' => 'si'],
        'caja_chica.gasto' => ['etiqueta' => 'Gasto de caja chica', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'aprobacion.venta' => ['etiqueta' => 'Aprobación o rechazo de venta', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'aprobacion.compra' => ['etiqueta' => 'Aprobación o rechazo de compra', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'asiento.manual' => ['etiqueta' => 'Asiento manual', 'ambito' => 'contable', 'motivo' => 'si'],
        'asiento.reversar' => ['etiqueta' => 'Reversión de asiento manual', 'ambito' => 'contable', 'motivo' => 'si'],
        'inventario.merma' => ['etiqueta' => 'Merma de inventario', 'ambito' => 'operativo', 'motivo' => 'si'],
        'inventario.apertura' => ['etiqueta' => 'Apertura de kárdex', 'ambito' => 'operativo', 'motivo' => 'si'],
        'periodo.cierre' => ['etiqueta' => 'Cierre de período contable', 'ambito' => 'contable', 'motivo' => 'si'],
        // Precios (el costo de inventario no se edita: lo dicta el ledger y cambia solo por compras, mermas y apertura).
        // 'condicional': el alta se registra sin motivo; un CAMBIO de precio lo exige el controlador (mín. 5).
        'inventario.precio' => ['etiqueta' => 'Precio de artículo (alta o cambio)', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'servicio.precio' => ['etiqueta' => 'Precio de servicio o variante (alta o cambio)', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'servicio.eliminar' => ['etiqueta' => 'Baja de servicio', 'ambito' => 'operativo', 'motivo' => 'si'],
        'servicio.formula' => ['etiqueta' => 'Cambio de fórmula (consumo estándar) de un servicio', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        // Usuarios, roles y PIN: nunca se guarda el PIN ni la contraseña, solo que cambiaron.
        'usuario.crear' => ['etiqueta' => 'Alta de usuario', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        'usuario.editar' => ['etiqueta' => 'Cambio de usuario, rol, contraseña o PIN', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'usuario.baja' => ['etiqueta' => 'Baja de usuario', 'ambito' => 'operativo', 'motivo' => 'si'],
        'cita.estado' => ['etiqueta' => 'Cambio de estado de cita', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        'autorizadores.editar' => ['etiqueta' => 'Cambio de autorizadores', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        // Cierre de huecos de la bitácora (2026-12-22). Anular o revertir exige motivo.
        'nomina.anular' => ['etiqueta' => 'Anulación de corrida de nómina', 'ambito' => 'contable', 'motivo' => 'si'],
        'adelanto.revertir' => ['etiqueta' => 'Reversión de movimiento de adelanto o crédito', 'ambito' => 'contable', 'motivo' => 'si'],
        // Las observaciones de la conciliación, si las hay, se guardan como motivo (opcional).
        'banco.conciliacion' => ['etiqueta' => 'Conciliación bancaria cerrada', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Alta y edición (incluye las condiciones de crédito): motivo opcional. La baja lo exige (422 sin él).
        'proveedor.cambio' => ['etiqueta' => 'Cambio en proveedores', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'tasa.oficial' => ['etiqueta' => 'Tasa de cambio oficial del día', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Alta e importación: motivo opcional. Editar y eliminar una cuenta lo exigen (el controlador responde 422 sin motivo).
        'catalogo.cuenta' => ['etiqueta' => 'Cambio en el catálogo de cuentas', 'ambito' => 'contable', 'motivo' => 'condicional'],
        // Regla del 2026-12-22: toda operación que mueve dinero o inventario deja una fila (monto, moneda, tasa si
        // aplica y enlace al documento), aunque el documento guarde su usuario. Motivo solo al anular, revertir o ajustar.
        'cambio.operar' => ['etiqueta' => 'Operación de la mesa de cambio', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Depósito, transferencia, cargo y abono bancario. En los tres últimos el concepto (obligatorio) queda como motivo.
        // Venta creada (pagada, a crédito o retenida; la cotización no mueve nada y no deja fila) y cobro de una venta a crédito.
        'venta.crear' => ['etiqueta' => 'Venta registrada (pagada, a crédito o retenida)', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'venta.cobrar' => ['etiqueta' => 'Cobro de una venta a crédito', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'banco.movimiento' => ['etiqueta' => 'Depósito, transferencia, cargo o abono bancario', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Compras: la factura entra a inventario, kárdex, lotes, CxP y asiento (o queda retenida); anularla exige motivo.
        'compra.registrar' => ['etiqueta' => 'Compra de inventario registrada (o retenida para aprobación)', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'compra.anular' => ['etiqueta' => 'Anulación de compra de inventario', 'ambito' => 'contable', 'motivo' => 'si'],
        // Pago a proveedores: cada abono a una cuenta por pagar (efectivo o banco).
        'cxp.abono' => ['etiqueta' => 'Abono a cuenta por pagar de proveedor', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Salidas de fondos sin documento propio de compra: retiro del propietario (contra patrimonio 3.3) y gasto contable.
        'retiro.registrar' => ['etiqueta' => 'Retiro del propietario', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'gasto.registrar' => ['etiqueta' => 'Gasto contable (efectivo o banco)', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Adelantos y créditos (CxC de empleados y clientes): cada movimiento. Revertirlo es adelanto.revertir (motivo obligatorio).
        'adelanto.crear' => ['etiqueta' => 'Adelanto, crédito o abono de CxC (empleado o cliente)', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Nómina: procesar una corrida (colillas y asientos NOM-*) y registrar propinas en custodia (1.1.1.3 / 2.1.6).
        'nomina.procesar' => ['etiqueta' => 'Corrida de nómina procesada y contabilizada', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'propina.registrar' => ['etiqueta' => 'Propinas registradas en custodia', 'ambito' => 'contable', 'motivo' => 'opcional'],
        // Fase 2a (2026-12-23): a qué cuenta bancaria entra cada método de pago no efectivo por moneda (solo Álvaro).
        'banco.metodo_pago' => ['etiqueta' => 'Cuenta bancaria por método de pago', 'ambito' => 'contable', 'motivo' => 'opcional'],
    ],

    /*
    |--------------------------------------------------------------------------
    | POLÍTICA DE PIN POR ACCIÓN (D7, D8, D10)
    |--------------------------------------------------------------------------
    | Solo las acciones que llevan PIN. Las demás (asiento manual, mermas, cierre de período,
    | citas...) no aparecen: se registran en la bitácora sin PIN.
    |
    | propio:        permite el PIN propio del solicitante además del de un autorizador.
    | exento_alvaro: si quien actúa es Álvaro, no teclea PIN (descuentos, D7).
    |
    | Autorizadores de cada acción: Álvaro siempre, más los delegados de la tabla
    | accion_autorizadores (los edita solo Álvaro).
    */
    'pin' => [
        'venta.anular' => ['propio' => false, 'exento_alvaro' => false],
        'producto.eliminar' => ['propio' => false, 'exento_alvaro' => false],
        'servicio.eliminar' => ['propio' => false, 'exento_alvaro' => false],   // igual que eliminar un producto (también Álvaro teclea el suyo)
        'descuento.manual' => ['propio' => false, 'exento_alvaro' => true],
        'caja.abrir' => ['propio' => false, 'exento_alvaro' => false],   // también Álvaro teclea el suyo (D7)
        'caja.cerrar' => ['propio' => true, 'exento_alvaro' => false],
        // Reconteo de un arqueo congelado (error de tecleo): PIN de un autorizador DISTINTO de quien cierra (salvo
        // Álvaro), en su propio campo porque viaja junto al PIN del cierre.
        'caja.reconteo' => ['propio' => false, 'exento_alvaro' => false, 'distinto' => true, 'campo' => 'pin_reconteo'],
        'caja_chica.gasto' => ['propio' => false, 'exento_alvaro' => false], // D10
        'aprobacion.venta' => ['propio' => false, 'exento_alvaro' => false],
        'aprobacion.compra' => ['propio' => false, 'exento_alvaro' => false],
    ],
];
